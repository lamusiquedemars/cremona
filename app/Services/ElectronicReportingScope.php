<?php

namespace App\Services;

use App\Models\Invoice;

class ElectronicReportingScope
{
    public function transaction(Invoice $invoice): ?string
    {
        if ($invoice->company_id === null) {
            return 'b2c';
        }

        return strtoupper((string) data_get($invoice->recipient_snapshot, 'country_code')) === 'FR'
            ? null
            : 'b2b_international';
    }

    public function payment(Invoice $invoice): string
    {
        // A B2B France invoice may still have payment reporting obligations.
        // This is a draft classification, not a decision to report payment.
        return $this->transaction($invoice) ?? 'b2b_france';
    }
}
