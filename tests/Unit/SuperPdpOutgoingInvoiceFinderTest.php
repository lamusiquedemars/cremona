<?php

namespace Tests\Unit;

use App\Services\SuperPdpClient;
use App\Services\SuperPdpOutgoingInvoiceFinder;
use LogicException;
use Mockery;
use Tests\TestCase;

class SuperPdpOutgoingInvoiceFinderTest extends TestCase
{
    public function test_it_searches_older_pages_before_reconciling(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('outgoingInvoices')->once()->with('fake-id', 'fake-secret', null)
            ->andReturn(['data' => [['id' => 10, 'external_id' => 'other']], 'has_before' => true]);
        $client->shouldReceive('outgoingInvoices')->once()->with('fake-id', 'fake-secret', 10)
            ->andReturn(['data' => [['id' => 9, 'external_id' => 'target']], 'has_before' => false]);

        $result = (new SuperPdpOutgoingInvoiceFinder($client))->find('fake-id', 'fake-secret', 'target');

        $this->assertSame(9, $result['id']);
    }

    public function test_it_refuses_an_ambiguous_match_across_pages(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('outgoingInvoices')->once()->with('fake-id', 'fake-secret', null)
            ->andReturn(['data' => [['id' => 10, 'external_id' => 'target']], 'has_before' => true]);
        $client->shouldReceive('outgoingInvoices')->once()->with('fake-id', 'fake-secret', 10)
            ->andReturn(['data' => [['id' => 9, 'external_id' => 'target']], 'has_before' => false]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Plusieurs factures');
        (new SuperPdpOutgoingInvoiceFinder($client))->find('fake-id', 'fake-secret', 'target');
    }

    public function test_it_fails_closed_if_the_pagination_flag_is_missing(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('outgoingInvoices')->once()->andReturn(['data' => [['id' => 10, 'external_id' => 'target']]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('pagination invalide');
        (new SuperPdpOutgoingInvoiceFinder($client))->find('fake-id', 'fake-secret', 'target');
    }

    public function test_it_does_not_treat_an_empty_page_with_more_results_as_complete(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('outgoingInvoices')->once()->andReturn(['data' => [], 'has_before' => true]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('sans progression');
        (new SuperPdpOutgoingInvoiceFinder($client))->find('fake-id', 'fake-secret', 'target');
    }

    public function test_it_does_not_resolve_when_the_search_reaches_its_limit(): void
    {
        $client = Mockery::mock(SuperPdpClient::class);
        $client->shouldReceive('outgoingInvoices')->times(10)->andReturnUsing(
            fn (string $id, string $secret, ?int $cursor): array => [
                'data' => [['id' => $cursor === null ? 20 : $cursor - 1, 'external_id' => $cursor === null ? 'target' : 'other']],
                'has_before' => true,
            ],
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('limite de pages');
        (new SuperPdpOutgoingInvoiceFinder($client))->find('fake-id', 'fake-secret', 'target');
    }
}
