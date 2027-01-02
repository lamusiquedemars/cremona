<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoicePayment;

class ElectronicReportingPaymentDraftFactory
{
    /** @return array<string, mixed> */
    public function make(InvoicePayment $payment, Invoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->reference,
            'payment_date' => $payment->paid_on?->toDateString(),
            'payment_amount' => $payment->amount,
            'currency_code' => $invoice->currency,
            // A weighted average is not an actual VAT rate; allocation of a
            // partial payment across rates requires an explicitly validated rule.
            'subtotals' => [],
            'allocation_note' => 'Ventilation du règlement par taux de TVA à établir et à valider.',
            'draft_only' => true,
        ];
    }
}
