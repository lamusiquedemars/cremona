<?php

namespace Tests\Unit;

use App\Services\SuperPdpClient;
use App\Services\SuperPdpIncomingInvoiceReader;
use LogicException;
use Mockery;
use Tests\TestCase;

class SuperPdpIncomingInvoiceReaderTest extends TestCase
{
    public function test_it_revisits_every_invoice_and_follows_all_pages(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('incomingInvoices')->once()->with('id', 'secret', null)->andReturn(['data' => [['id' => 3], ['id' => 7]], 'has_after' => true]);
        $client->shouldReceive('incomingInvoices')->once()->with('id', 'secret', 7)->andReturn(['data' => [['id' => 9]], 'has_after' => false]);
        $received = [];
        (new SuperPdpIncomingInvoiceReader($client))->each('id', 'secret', function (array $invoice) use (&$received): void {
            $received[] = $invoice['id'];
        });
        $this->assertSame([3, 7, 9], $received);
    }

    public function test_a_failed_consumer_stops_and_a_new_run_starts_at_the_beginning(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('incomingInvoices')->twice()->with('id', 'secret', null)->andReturn(['data' => [['id' => 3]], 'has_after' => false]);
        $reader = new SuperPdpIncomingInvoiceReader($client);
        try {
            $reader->each('id', 'secret', fn () => throw new LogicException('original unavailable'));
            $this->fail('The failed original must stop synchronization.');
        } catch (LogicException $exception) {
            $this->assertSame('original unavailable', $exception->getMessage());
        }
        $received = [];
        $reader->each('id', 'secret', function (array $invoice) use (&$received): void {
            $received[] = $invoice['id'];
        });
        $this->assertSame([3], $received);
    }

    public function test_it_rejects_an_invalid_page_before_processing_any_invoice(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('incomingInvoices')->once()->andReturn(['data' => [['id' => 3], ['id' => 2]], 'has_after' => false]);
        $received = [];
        try {
            (new SuperPdpIncomingInvoiceReader($client))->each('id', 'secret', function (array $invoice) use (&$received): void {
                $received[] = $invoice['id'];
            });
            $this->fail('Out-of-order invoices must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('ordre invalide', $exception->getMessage());
        }
        $this->assertSame([], $received);
    }

    public function test_it_rejects_missing_pagination_and_empty_nonfinal_pages(): void
    {
        foreach ([['data' => []], ['data' => [], 'has_after' => true]] as $page) {
            $client = Mockery::mock(SuperPdpClient::class);
            $client->shouldReceive('incomingInvoices')->once()->andReturn($page);
            try {
                (new SuperPdpIncomingInvoiceReader($client))->each('id', 'secret', fn () => null);
                $this->fail('Incomplete pagination must fail.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('pagination', $exception->getMessage());
            }
        }
    }

    public function test_it_reports_an_incomplete_scan_when_page_limit_is_reached(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('incomingInvoices')->times(100)->andReturnUsing(
            fn (string $id, string $secret, ?int $cursor): array => ['data' => [['id' => ($cursor ?? 0) + 1]], 'has_after' => true],
        );
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('synchronisation incomplète');
        (new SuperPdpIncomingInvoiceReader($client))->each('id', 'secret', fn () => null);
    }
}
