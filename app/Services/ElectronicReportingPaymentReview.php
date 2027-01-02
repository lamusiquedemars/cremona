<?php

namespace App\Services;

class ElectronicReportingPaymentReview
{
    /** @return list<string> */
    public function missingRequirements(): array
    {
        // A paid invoice alone does not establish that payment reporting applies.
        // Do not infer this from a platform event or a zero VAT rate.
        return [
            'qualification fiscale de l’opération et de l’exigibilité du paiement',
            'ventilation du règlement par taux de TVA à valider',
        ];
    }
}
