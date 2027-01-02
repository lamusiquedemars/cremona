<?php

namespace Tests\Feature;

use App\Services\SuperPdpInvoiceEventReader;
use App\Services\SuperPdpOutgoingInvoiceFinder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SuperPdpPaginationContractTest extends TestCase
{
    public function test_reconciliation_requests_the_older_page_using_the_published_contract(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://api.superpdp.test/oauth2/token') {
                return Http::response(['access_token' => 'fake-token']);
            }
            if (str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoices?')) {
                $secondPage = str_contains($request->url(), 'ending_before_id=10');

                return Http::response($secondPage
                    ? ['data' => [['id' => 9, 'external_id' => 'target']], 'has_before' => false, 'has_after' => true, 'count' => 2]
                    : ['data' => [['id' => 10, 'external_id' => 'other']], 'has_before' => true, 'has_after' => false, 'count' => 2]);
            }

            throw new \RuntimeException('Unexpected request in test');
        });

        $result = app(SuperPdpOutgoingInvoiceFinder::class)->find('fake-id', 'fake-secret', 'target');

        $this->assertSame(9, $result['id']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'ending_before_id=10')
            && str_contains($request->url(), 'order=desc'));
        Http::assertSentCount(4);
    }

    public function test_invoice_event_reader_requests_the_next_page_and_checks_its_invoice(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://api.superpdp.test/oauth2/token') {
                return Http::response(['access_token' => 'fake-token']);
            }
            if (str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoice_events?')) {
                $secondPage = str_contains($request->url(), 'starting_after_id=10');

                return Http::response($secondPage
                    ? ['data' => [['id' => 11, 'invoice_id' => 7, 'status_code' => 'api:sent', 'created_at' => '2027-01-02T10:01:00Z']], 'has_after' => false]
                    : ['data' => [['id' => 10, 'invoice_id' => 7, 'status_code' => 'api:received', 'created_at' => '2027-01-02T10:00:00Z']], 'has_after' => true]);
            }

            throw new \RuntimeException('Unexpected request in test');
        });

        $events = app(SuperPdpInvoiceEventReader::class)->read('fake-id', 'fake-secret', '7');

        $this->assertSame([10, 11], array_column($events, 'id'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'starting_after_id=10')
            && str_contains($request->url(), 'invoice_id=7'));
        Http::assertSentCount(4);
    }
}
