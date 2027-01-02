<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Services\ElectronicReportingScope;
use PHPUnit\Framework\TestCase;

class ElectronicReportingScopeTest extends TestCase
{
    public function test_b2b_france_payment_is_kept_for_qualification_without_a_transaction_report(): void
    {
        $invoice = new Invoice;
        $invoice->forceFill(['company_id' => 1, 'recipient_snapshot' => ['country_code' => 'FR']]);
        $scope = new ElectronicReportingScope;

        $this->assertNull($scope->transaction($invoice));
        $this->assertSame('b2b_france', $scope->payment($invoice));
    }

    public function test_international_and_b2c_remain_provisional_candidates(): void
    {
        $invoice = new Invoice;
        $invoice->forceFill(['company_id' => 1, 'recipient_snapshot' => ['country_code' => 'BE']]);
        $scope = new ElectronicReportingScope;
        $this->assertSame('b2b_international', $scope->payment($invoice));
        $this->assertSame('b2b_international', $scope->transaction($invoice));
        $invoice->company_id = null;
        $this->assertSame('b2c', $scope->payment($invoice));
        $this->assertSame('b2c', $scope->transaction($invoice));
    }
}
