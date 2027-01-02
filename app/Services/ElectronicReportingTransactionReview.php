<?php

namespace App\Services;

use App\Models\Invoice;

class ElectronicReportingTransactionReview
{
    /** @return list<string> */
    public function missingRequirements(Invoice $invoice, string $scope): array
    {
        // The current invoice does not establish the operation's fiscal scope,
        // nature, or the recipient's taxable status from company_id alone.
        $missing = ['qualification fiscale de l’opération et du destinataire'];

        if ($scope === 'b2b_international') {
            $missing = array_merge($missing, app(B2BInternationalReportingValidator::class)->missing($invoice));
        }

        return $missing;
    }
}
