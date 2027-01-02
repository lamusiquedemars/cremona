<?php

namespace App\Services;

class ElectronicReportingPaymentReview
{
    /** @return list<string> */
    public function missingRequirements(?int $invoiceEventId): array
    {
        // A paid invoice alone does not establish that payment reporting applies.
        // Do not infer this from a platform event or a zero VAT rate.
        $missing = ['qualification fiscale de l’opération et de l’exigibilité du paiement'];

        if ($invoiceEventId === null) {
            $missing[] = 'événement Super PDP de la facture (exigence du brouillon à confirmer)';
        }

        return $missing;
    }
}
