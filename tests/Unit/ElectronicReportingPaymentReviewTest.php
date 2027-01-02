<?php

namespace Tests\Unit;

use App\Services\ElectronicReportingPaymentReview;
use PHPUnit\Framework\TestCase;

class ElectronicReportingPaymentReviewTest extends TestCase
{
    public function test_a_platform_event_does_not_establish_that_a_payment_is_reportable(): void
    {
        $missing = (new ElectronicReportingPaymentReview)->missingRequirements();

        $this->assertSame([
            'qualification fiscale de l’opération et de l’exigibilité du paiement',
            'ventilation du règlement par taux de TVA à valider',
        ], $missing);
    }

    public function test_the_review_does_not_require_an_invoice_event_for_every_payment(): void
    {
        $missing = (new ElectronicReportingPaymentReview)->missingRequirements();

        $this->assertCount(2, $missing);
        $this->assertStringContainsString('qualification fiscale', $missing[0]);
        $this->assertStringContainsString('ventilation', $missing[1]);
    }
}
