<?php

namespace Tests\Unit;

use App\Services\SuperPdpInvoiceStatus;
use PHPUnit\Framework\TestCase;

class SuperPdpInvoiceStatusTest extends TestCase
{
    public function test_it_distinguishes_rejection_refusal_invalidity_and_sending(): void
    {
        $status = new SuperPdpInvoiceStatus;
        $this->assertSame('rejected', $status->resolve([['status_code' => 'api:sent'], ['status_code' => 'fr:213']], 'submitted'));
        $this->assertSame('refused', $status->resolve([['status_code' => 'fr:210']], 'submitted'));
        $this->assertSame('invalid', $status->resolve([['status_code' => 'api:invalid']], 'submitted'));
        $this->assertSame('sent', $status->resolve([['status_code' => 'api:sent']], 'submitted'));
        $this->assertSame('submitted', $status->resolve([], 'submitted'));
    }

    public function test_it_does_not_replace_a_legacy_refusal_or_sent_state_with_a_less_informative_one(): void
    {
        $status = new SuperPdpInvoiceStatus;
        $this->assertSame('refused', $status->resolve([['status_code' => 'api:sent']], 'refused'));
        $this->assertSame('rejected', $status->resolve([], 'rejected'));
        $this->assertSame('sent', $status->resolve([], 'sent'));
        $this->assertSame('rejected', $status->resolve([['status_code' => 'fr:213']], 'sent'));
    }
}
