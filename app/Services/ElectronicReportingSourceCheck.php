<?php

namespace App\Services;

use App\Models\ElectronicReport;
use App\Models\Invoice;
use App\Models\InvoicePayment;

class ElectronicReportingSourceCheck
{
    public function message(ElectronicReport $report): string
    {
        $source = $report->source;
        $payload = $report->payload ?? [];

        if ($source instanceof InvoicePayment && $report->kind === 'payment') {
            if (! array_key_exists('payment_method', $payload) || ! array_key_exists('payment_reference', $payload)
                || ! array_key_exists('invoice_reference', $payload) || $source->invoice === null) {
                return 'Vérification incomplète : instantané du règlement indisponible.';
            }
            $changed = $report->amount !== $source->amount
                || $report->occurred_on?->toDateString() !== $source->paid_on?->toDateString()
                || $report->currency !== $source->invoice->currency
                || $payload['invoice_reference'] !== $source->invoice->reference
                || $payload['payment_method'] !== $source->method
                || $payload['payment_reference'] !== $source->reference;
        } elseif ($source instanceof Invoice && $report->kind === 'transaction') {
            if (! array_key_exists('invoice_reference', $payload) || ! array_key_exists('recipient', $payload)
                || ! array_key_exists('issuer', $payload) || ! array_key_exists('tax_amount', $payload)
                || ! array_key_exists('subtotal_amount', $payload) || ! array_key_exists('supply_on', $payload)) {
                return 'Vérification incomplète : instantané de la facture indisponible.';
            }
            $changed = $report->amount !== $source->total_amount
                || $report->currency !== $source->currency
                || $report->occurred_on?->toDateString() !== $source->issued_on?->toDateString()
                || $payload['invoice_reference'] !== $source->reference
                || $payload['recipient'] != $source->recipient_snapshot
                || $payload['issuer'] != $source->issuer_snapshot
                || (string) $payload['tax_amount'] !== (string) $source->tax_amount
                || (string) $payload['subtotal_amount'] !== (string) $source->subtotal_amount
                || $payload['supply_on'] !== $source->supply_on?->toDateString();
        } else {
            return 'Vérification impossible : document source indisponible ou non reconnu.';
        }

        return $changed
            ? 'Les données source ont changé : contrôlez cet instantané conservé avant toute suite.'
            : 'Aucun changement détecté sur les champs contrôlés ; vérification fiscale et réglementaire toujours nécessaire.';
    }
}
