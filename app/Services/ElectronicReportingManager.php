<?php

namespace App\Services;

use App\Models\ElectronicReport;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\OrganizationIntegration;
use Illuminate\Support\Facades\DB;
use LogicException;

class ElectronicReportingManager
{
    public function queueInvoice(Invoice $invoice): ?ElectronicReport
    {
        $scope = $this->scope($invoice);
        if ($scope === null) {
            return null;
        }

        $missing = $scope === 'b2b_international' ? app(B2BInternationalReportingValidator::class)->missing($invoice) : [];

        return $this->storeDraft(
            ['source_type' => Invoice::class, 'source_id' => $invoice->id, 'kind' => 'transaction'],
            [
                'invoice_id' => $invoice->id,
                'scope' => $scope,
                'status' => $missing === [] ? 'pending_review' : 'needs_completion',
                'occurred_on' => $invoice->issued_on,
                'amount' => $invoice->total_amount,
                'currency' => $invoice->currency,
                'payload' => array_merge($this->invoicePayload($invoice, $scope), array_filter([
                    'missing_requirements' => $missing,
                    'b2bint_draft' => $scope === 'b2b_international'
                        ? app(B2BInternationalReportingDraftFactory::class)->make($invoice)
                        : null,
                ], fn (mixed $value): bool => $value !== null)),
                'remote_id' => null,
                'submitted_at' => null,
                'acknowledged_at' => null,
                'last_error' => null,
            ],
        );
    }

    public function queuePayment(InvoicePayment $payment): ?ElectronicReport
    {
        $invoice = $payment->invoice()->firstOrFail();
        $scope = $this->scope($invoice);
        if ($scope === null) {
            return null;
        }

        $draft = app(ElectronicReportingPaymentDraftFactory::class)->make($payment, $invoice);
        $missing = app(ElectronicReportingPaymentReview::class)->missingRequirements($draft['invoice_event_id']);

        return $this->storeDraft(
            ['source_type' => InvoicePayment::class, 'source_id' => $payment->id, 'kind' => 'payment'],
            [
                'invoice_id' => $invoice->id,
                'scope' => $scope,
                'status' => $missing === [] ? 'pending_review' : 'needs_completion',
                'occurred_on' => $payment->paid_on,
                'amount' => $payment->amount,
                'currency' => $invoice->currency,
                'payload' => [
                    'invoice_reference' => $invoice->reference,
                    'invoice_public_id' => $invoice->public_id,
                    'payment_method' => $payment->method,
                    'payment_reference' => $payment->reference,
                    'recipient' => $invoice->recipient_snapshot,
                    'payment_draft' => $draft,
                    'missing_requirements' => $missing,
                    'submission_strategy' => $scope === 'b2c'
                        ? 'requires_super_pdp_invoice_event'
                        : 'manual_b2bint_after_contract_review',
                ],
                'remote_id' => null,
                'submitted_at' => null,
                'acknowledged_at' => null,
                'last_error' => null,
            ],
        );
    }

    /**
     * Recalculations may update an untouched draft, never evidence or a state
     * that has entered a remote workflow. An existing row is locked so two
     * recalculations cannot concurrently overwrite one another.
     *
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $values
     */
    private function storeDraft(array $identity, array $values): ElectronicReport
    {
        return DB::transaction(function () use ($identity, $values): ElectronicReport {
            $report = ElectronicReport::query()->where($identity)->lockForUpdate()->first();

            if ($report === null) {
                return ElectronicReport::query()->create(array_merge($identity, $values));
            }

            $hasEvidence = $report->remote_id !== null
                || $report->submitted_at !== null
                || $report->acknowledged_at !== null
                || $report->last_error !== null
                || data_get($report->payload, 'super_pdp_preview') !== null
                || data_get($report->payload, 'previewed_at') !== null;

            if ($hasEvidence || ! in_array($report->status, ['pending_review', 'needs_completion'], true)) {
                return $report;
            }

            $report->update($values);

            return $report;
        }, 3);
    }

    /** @return array<string, mixed> */
    public function preview(ElectronicReport $report): array
    {
        $report = ElectronicReport::query()->findOrFail($report->getKey());
        if (! in_array($report->status, ['pending_review', 'previewed'], true)
            || $report->remote_id !== null || $report->submitted_at !== null || $report->acknowledged_at !== null || $report->last_error !== null) {
            throw new LogicException('Cette opération ne peut plus être prévisualisée dans son état actuel.');
        }
        $integration = OrganizationIntegration::withoutGlobalScopes()
            ->where('organization_id', $report->organization_id)
            ->where('provider', 'super_pdp')->where('name', 'production')->where('status', 'active')->first();
        $credentials = $integration?->credentials ?? [];
        if (! is_string($credentials['client_id'] ?? null) || ! is_string($credentials['client_secret'] ?? null)) {
            throw new LogicException('Connectez Super PDP en production avant de prévisualiser l’e-reporting.');
        }

        $snapshot = $this->previewInput($report);
        $preview = app(SuperPdpClient::class)->ereportingPreview(
            $credentials['client_id'],
            $credentials['client_secret'],
            $report->occurred_on->toDateString(),
            $report->kind,
        );
        DB::transaction(function () use ($report, $preview, $snapshot): void {
            $current = ElectronicReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($current->status, ['pending_review', 'previewed'], true)
                || $current->remote_id !== null || $current->submitted_at !== null || $current->acknowledged_at !== null
                || $current->last_error !== null || $this->previewInput($current) !== $snapshot) {
                throw new LogicException('Les données ou l’état ont changé pendant la consultation ; l’aperçu n’a pas été enregistré.');
            }

            $payload = $current->payload ?? [];
            $history = $payload['preview_history'] ?? [];
            if (! is_array($history) || ! array_is_list($history)) {
                throw new LogicException('Historique des aperçus invalide : vérification nécessaire avant une nouvelle consultation.');
            }
            if (array_key_exists('super_pdp_preview', $payload)) {
                $previous = ['previewed_at' => $payload['previewed_at'] ?? null, 'preview' => $payload['super_pdp_preview']];
                if ($history === [] || end($history) !== $previous) {
                    $history[] = $previous;
                }
            }
            $at = now()->toIso8601String();
            $history[] = ['previewed_at' => $at, 'preview' => $preview];
            $current->update(['status' => 'previewed', 'payload' => array_merge($payload, [
                'super_pdp_preview' => $preview, 'previewed_at' => $at, 'preview_history' => $history,
            ])]);
        }, 3);

        return $preview;
    }

    /** @return array<string, mixed> */
    private function previewInput(ElectronicReport $report): array
    {
        $payload = $report->payload ?? [];
        unset($payload['super_pdp_preview'], $payload['previewed_at'], $payload['preview_history']);

        return [
            'source_type' => $report->source_type, 'source_id' => $report->source_id,
            'invoice_id' => $report->invoice_id, 'kind' => $report->kind, 'scope' => $report->scope,
            'occurred_on' => $report->occurred_on?->toDateString(), 'amount' => $report->amount,
            'currency' => $report->currency, 'payload' => $payload,
        ];
    }

    private function scope(Invoice $invoice): ?string
    {
        if ($invoice->company_id === null) {
            return 'b2c';
        }

        return strtoupper((string) data_get($invoice->recipient_snapshot, 'country_code')) === 'FR'
            ? null
            : 'b2b_international';
    }

    /** @return array<string, mixed> */
    private function invoicePayload(Invoice $invoice, string $scope): array
    {
        return [
            'invoice_reference' => $invoice->reference,
            'invoice_public_id' => $invoice->public_id,
            'scope' => $scope,
            'kind' => $invoice->kind,
            'issued_on' => $invoice->issued_on?->toDateString(),
            'supply_on' => $invoice->supply_on?->toDateString(),
            'subtotal_amount' => $invoice->subtotal_amount,
            'tax_amount' => $invoice->tax_amount,
            'total_amount' => $invoice->total_amount,
            'issuer' => $invoice->issuer_snapshot,
            'recipient' => $invoice->recipient_snapshot,
            'submission_strategy' => $scope === 'b2c'
                ? 'automatic_from_super_pdp_invoice'
                : 'manual_b2bint_after_contract_review',
        ];
    }
}
