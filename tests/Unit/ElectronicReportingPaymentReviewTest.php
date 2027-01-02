<?php

namespace Tests\Unit;

use App\Services\ElectronicReportingPaymentReview;
use PHPUnit\Framework\TestCase;

class ElectronicReportingPaymentReviewTest extends TestCase
{
    public function test_a_platform_event_does_not_establish_that_a_payment_is_reportable(): void
    {
        $missing = (new ElectronicReportingPaymentReview)->missingRequirements(123);

        $this->assertSame(['qualification fiscale de l’opération et de l’exigibilité du paiement'], $missing);
    }

    public function test_a_missing_event_and_fiscal_qualification_are_separately_identified(): void
    {
        $missing = (new ElectronicReportingPaymentReview)->missingRequirements(null);

        $this->assertCount(2, $missing);
        $this->assertStringContainsString('qualification fiscale', $missing[0]);
        $this->assertStringContainsString('à confirmer', $missing[1]);
    }
}
