<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceTransmission;
use App\Models\OrganizationIntegration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

class SuperPdpTransmissionManager
{
    public function submit(Invoice $invoice): InvoiceTransmission
    {
        if ($invoice->company_id !== null && blank(data_get($invoice->recipient_snapshot, 'registration_number'))) {
            throw new LogicException('Renseignez le SIREN ou SIRET du client professionnel avant la transmission.');
        }

        $transmission = DB::transaction(function () use ($invoice): InvoiceTransmission {
            $transmission = InvoiceTransmission::query()->where('invoice_id', $invoice->id)->where('provider', 'super_pdp')
                ->lockForUpdate()->latest()->firstOrFail();
            if ($transmission->status !== 'validated' || $transmission->electronic_private_document_id === null) {
                throw new LogicException('Validez d’abord le document électronique avant sa transmission.');
            }
            $externalId = $transmission->external_id ?: 'crm-'.$invoice->public_id;
            $transmission->update(['status' => 'submitting', 'external_id' => $externalId, 'last_error' => null]);

            return $transmission;
        });

        try {
            $document = $transmission->electronicPrivateDocument()->firstOrFail();
            $content = Storage::disk($document->disk)->get($document->path);
            $credentials = $this->credentials($invoice);
            $remote = app(SuperPdpClient::class)->submitCii($credentials['client_id'], $credentials['client_secret'], $content, $transmission->external_id, $this->processingRule($invoice));
            if (! is_numeric(data_get($remote, 'id'))) {
                throw new LogicException('La réponse Super PDP ne contient pas d’identifiant de facture.');
            }
        } catch (\Throwable $exception) {
            $transmission->update(['status' => 'submission_unknown', 'last_error' => 'Résultat de transmission inconnu. Vérifiez Super PDP avant toute nouvelle tentative.']);
            throw $exception;
        }

        return DB::transaction(function () use ($invoice, $transmission, $remote): InvoiceTransmission {
            $transmission->update([
                'status' => 'submitted', 'submitted_at' => now(),
                'metadata' => array_merge($transmission->metadata ?? [], ['message' => 'Facture remise à Super PDP. Les statuts de traitement restent à suivre.', 'super_pdp_invoice_id' => data_get($remote, 'id')]),
            ]);
            $invoice->forceFill(['sent_at' => now()])->saveQuietly();

            return $transmission->fresh();
        });
    }

    public function synchronize(Invoice $invoice): InvoiceTransmission
    {
        $transmission = InvoiceTransmission::query()->where('invoice_id', $invoice->id)->where('provider', 'super_pdp')->latest()->firstOrFail();
        $remoteId = data_get($transmission->metadata, 'super_pdp_invoice_id');
        if (! is_numeric($remoteId)) {
            throw new LogicException('La facture n’a pas encore été remise à Super PDP.');
        }
        $credentials = $this->credentials($invoice);
        $events = app(SuperPdpInvoiceEventReader::class)->read($credentials['client_id'], $credentials['client_secret'], (string) $remoteId);

        return DB::transaction(function () use ($transmission, $remoteId, $events): InvoiceTransmission {
            $current = InvoiceTransmission::query()->whereKey($transmission->getKey())->lockForUpdate()->firstOrFail();
            $metadata = $current->metadata ?? [];
            if ((string) data_get($metadata, 'super_pdp_invoice_id') !== (string) $remoteId
                || ! in_array($current->status, ['submitted', 'sent', 'rejected', 'refused', 'invalid'], true)) {
                throw new LogicException('La transmission a changé pendant la synchronisation ; vérifiez avant de poursuivre.');
            }
            $events = app(ElectronicReportingEventHistory::class)->merge(data_get($metadata, 'events', []), $events);
            $status = app(SuperPdpInvoiceStatus::class)->resolve($events, $current->status);
            $current->update([
                'status' => $status,
                'completed_at' => in_array($status, ['sent', 'rejected', 'refused', 'invalid'], true) ? ($current->completed_at ?? now()) : null,
                'last_error' => match ($status) {
                    'rejected' => 'Super PDP a signalé un rejet. Consultez le journal des événements.',
                    'refused' => 'Le destinataire a refusé la facture. Consultez le journal des événements.',
                    'invalid' => 'Super PDP a signalé un document invalide ou inadmissible. Consultez le journal des événements.',
                    default => null,
                },
                'metadata' => array_merge($metadata, ['message' => $status === 'rejected' ? 'Facture rejetée par le réseau de facturation.' : 'Statuts Super PDP synchronisés.', 'events' => $events]),
            ]);

            return $current->fresh();
        }, 3);
    }

    public function reconcileUnknownSubmission(Invoice $invoice): InvoiceTransmission
    {
        $transmission = InvoiceTransmission::query()->where('invoice_id', $invoice->id)->where('provider', 'super_pdp')->latest()->firstOrFail();
        if ($transmission->status !== 'submission_unknown' || blank($transmission->external_id)) {
            throw new LogicException('Cette transmission ne nécessite pas de réconciliation.');
        }

        $credentials = $this->credentials($invoice);
        $remote = app(SuperPdpOutgoingInvoiceFinder::class)->find($credentials['client_id'], $credentials['client_secret'], $transmission->external_id);
        if ($remote === null || ! is_numeric(data_get($remote, 'id'))) {
            throw new LogicException('Aucune facture correspondante n’a été trouvée dans Super PDP. Ne retransmettez pas sans vérification manuelle.');
        }

        return DB::transaction(function () use ($transmission, $remote): InvoiceTransmission {
            $current = InvoiceTransmission::query()->whereKey($transmission->getKey())->lockForUpdate()->firstOrFail();
            if ($current->status !== 'submission_unknown' || $current->external_id !== $transmission->external_id) {
                throw new LogicException('La transmission a changé pendant la recherche ; vérifiez son état avant de poursuivre.');
            }
            $current->update([
                'status' => 'submitted',
                'submitted_at' => $current->submitted_at ?? now(),
                'last_error' => null,
                'metadata' => array_merge($current->metadata ?? [], [
                    'message' => 'Transmission réconciliée à partir de Super PDP. Actualisez les statuts de traitement.',
                    'super_pdp_invoice_id' => data_get($remote, 'id'),
                ]),
            ]);

            return $current->fresh();
        }, 3);
    }

    /** @return array{client_id: string, client_secret: string} */
    private function credentials(Invoice $invoice): array
    {
        $integration = OrganizationIntegration::withoutGlobalScopes()->where('organization_id', $invoice->organization_id)
            ->where('provider', 'super_pdp')->where('name', 'production')->where('status', 'active')->first();
        $credentials = $integration?->credentials ?? [];
        if (! is_string($credentials['client_id'] ?? null) || ! is_string($credentials['client_secret'] ?? null)) {
            throw new LogicException('Connectez Super PDP en production avant toute transmission.');
        }

        return $credentials;
    }

    private function processingRule(Invoice $invoice): string
    {
        if ($invoice->company_id === null) {
            return 'B2C';
        }

        return strtoupper((string) data_get($invoice->recipient_snapshot, 'country_code')) === 'FR' ? 'B2B' : 'B2BInt';
    }
}
