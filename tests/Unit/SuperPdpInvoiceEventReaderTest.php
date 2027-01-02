<?php

namespace Tests\Unit;

use App\Services\ElectronicReportingEventHistory;
use App\Services\SuperPdpClient;
use App\Services\SuperPdpInvoiceEventReader;
use LogicException;
use Mockery;
use Tests\TestCase;

class SuperPdpInvoiceEventReaderTest extends TestCase
{
    public function test_it_reads_all_event_pages_for_the_same_invoice(): void
    {
        $first = ['id' => 10, 'invoice_id' => 7, 'status_code' => 'api:received', 'created_at' => '2027-01-02T10:00:00Z'];
        $second = ['id' => 11, 'invoice_id' => 7, 'status_code' => 'api:sent', 'created_at' => '2027-01-02T10:01:00Z'];
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('invoiceEvents')->once()->with('fake-id', 'fake-secret', '7', null)->andReturn(['data' => [$first], 'has_after' => true]);
        $client->shouldReceive('invoiceEvents')->once()->with('fake-id', 'fake-secret', '7', 10)->andReturn(['data' => [$second], 'has_after' => false]);

        $this->assertSame([$first, $second], (new SuperPdpInvoiceEventReader($client, new ElectronicReportingEventHistory))->read('fake-id', 'fake-secret', '7'));
    }

    public function test_it_rejects_an_event_from_another_invoice(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('invoiceEvents')->once()->andReturn(['data' => [['id' => 10, 'invoice_id' => 8, 'status_code' => 'api:sent', 'created_at' => '2027-01-02T10:00:00Z']], 'has_after' => false]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('événement ou ordre invalide');
        (new SuperPdpInvoiceEventReader($client, new ElectronicReportingEventHistory))->read('fake-id', 'fake-secret', '7');
    }

    public function test_it_does_not_accept_an_incomplete_page_as_a_full_history(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('invoiceEvents')->once()->andReturn(['data' => [], 'has_after' => true]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('sans progression');
        (new SuperPdpInvoiceEventReader($client, new ElectronicReportingEventHistory))->read('fake-id', 'fake-secret', '7');
    }

    public function test_it_rejects_a_page_without_pagination_information(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('invoiceEvents')->once()->andReturn(['data' => []]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('pagination invalide');
        (new SuperPdpInvoiceEventReader($client, new ElectronicReportingEventHistory))->read('fake-id', 'fake-secret', '7');
    }
}
