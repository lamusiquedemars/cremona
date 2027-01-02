<?php

namespace Tests\Feature;

use App\Services\SuperPdpClient;
use App\Services\SuperPdpSandboxClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SuperPdpSandboxClientTest extends TestCase
{
    public function test_it_checks_the_server_side_sandbox_connection_without_an_oauth_redirect(): void
    {
        config()->set('services.super_pdp.sandbox_client_id', 'client-id');
        config()->set('services.super_pdp.sandbox_client_secret', 'client-secret');
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/companies/me' => Http::response(['id' => 123, 'env' => 'sandbox'], 200),
            'https://api.superpdp.test/v1.beta/oauth2_sessions/me' => Http::response([
                'company_verification_status' => 'pending',
            ], 200),
        ]);

        $state = app(SuperPdpSandboxClient::class)->checkConnection();

        $this->assertSame('123', $state['company_id']);
        $this->assertSame('pending', $state['verification_status']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.superpdp.test/oauth2/token'
            && $request['grant_type'] === 'client_credentials');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.superpdp.test/v1.beta/oauth2_sessions/me'
            && $request->hasHeader('Authorization', 'Bearer server-token'));
    }

    public function test_sandbox_submission_is_blocked_if_the_provider_reports_a_production_company(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        config()->set('services.super_pdp.sandbox_client_id', 'fake-id');
        config()->set('services.super_pdp.sandbox_client_secret', 'fake-secret');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token']),
            'https://api.superpdp.test/v1.beta/companies/me' => Http::response(['id' => 1, 'env' => 'production']),
        ]);

        try {
            app(SuperPdpSandboxClient::class)->validateAndSubmitTestInvoice();
            $this->fail('A production company must never be used for sandbox submission.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('pas confirmé comme sandbox', $exception->getMessage());
        }
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/invoices') || str_contains($request->url(), '/validation_reports'));
    }

    public function test_sandbox_vat_change_is_blocked_when_the_environment_is_missing(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        config()->set('services.super_pdp.sandbox_client_id', 'fake-id');
        config()->set('services.super_pdp.sandbox_client_secret', 'fake-secret');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token']),
            'https://api.superpdp.test/v1.beta/companies/me' => Http::response(['id' => 1]),
        ]);

        try {
            app(SuperPdpSandboxClient::class)->setMonthlyVatRegime();
            $this->fail('A company without a confirmed sandbox environment must be blocked.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('pas confirmé comme sandbox', $exception->getMessage());
        }
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    public function test_fictitious_invoice_submission_uses_only_a_verified_sandbox_in_the_simulated_client(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        config()->set('services.super_pdp.sandbox_client_id', 'fake-id');
        config()->set('services.super_pdp.sandbox_client_secret', 'fake-secret');
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://api.superpdp.test/oauth2/token') {
                return Http::response(['access_token' => 'fake-token']);
            }
            if ($request->url() === 'https://api.superpdp.test/v1.beta/companies/me') {
                return Http::response(['id' => 123, 'env' => 'sandbox']);
            }
            if (str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoices/generate_test_invoice?')) {
                return Http::response('<Invoice>fake</Invoice>', 200, ['Content-Type' => 'application/xml']);
            }
            if ($request->url() === 'https://api.superpdp.test/v1.beta/validation_reports') {
                return Http::response(['data' => [['is_valid' => true]]]);
            }
            if (str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoices?') && $request->method() === 'POST') {
                return Http::response(['id' => 321]);
            }

            throw new \RuntimeException('Unexpected request in test');
        });

        $result = app(SuperPdpSandboxClient::class)->validateAndSubmitTestInvoice(true);

        $this->assertSame(321, $result['id']);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), 'processing_rule=B2C') && $request->body() === '<Invoice>fake</Invoice>');
    }

    public function test_it_submits_a_cii_document_with_an_idempotency_identifier_and_reads_events(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/invoices*' => Http::response(['id' => 123], 200),
            'https://api.superpdp.test/v1.beta/invoice_events*' => Http::response(['data' => [['status_code' => 'api:sent']]], 200),
        ]);

        $client = app(SuperPdpClient::class);
        $submitted = $client->submitCii('client-id', 'client-secret', '<Invoice />', 'crm-01ABC', 'B2C');
        $events = $client->invoiceEvents('client-id', 'client-secret', '123');

        $this->assertSame(123, $submitted['id']);
        $this->assertSame('api:sent', $events['data'][0]['status_code']);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoices?')
            && str_contains($request->url(), 'external_id=crm-01ABC')
            && str_contains($request->url(), 'processing_rule=B2C')
            && $request->hasHeader('Authorization', 'Bearer server-token')
            && $request->body() === '<Invoice />');
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoice_events?')
            && str_contains($request->url(), 'invoice_id=123'));
    }

    public function test_it_can_request_events_after_a_cursor(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/invoice_events*' => Http::response(['data' => [], 'has_after' => false], 200),
        ]);

        app(SuperPdpClient::class)->invoiceEvents('client-id', 'client-secret', '123', 456);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoice_events?')
            && str_contains($request->url(), 'invoice_id=123')
            && str_contains($request->url(), 'starting_after_id=456')
            && str_contains($request->url(), 'limit=1000'));
    }

    public function test_it_lists_recent_outgoing_invoices_for_reconciliation(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/invoices*' => Http::response(['data' => [], 'has_more' => false], 200),
        ]);

        app(SuperPdpClient::class)->outgoingInvoices('client-id', 'client-secret', 456);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoices?')
            && str_contains($request->url(), 'direction=out')
            && str_contains($request->url(), 'order=desc')
            && str_contains($request->url(), 'ending_before_id=456')
            && str_contains($request->url(), 'limit=1000'));
    }

    public function test_it_lists_incoming_invoices_after_a_cursor(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/invoices*' => Http::response(['data' => [], 'has_after' => false], 200),
        ]);

        app(SuperPdpClient::class)->incomingInvoices('client-id', 'client-secret', 456);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/invoices?')
            && str_contains($request->url(), 'direction=in')
            && str_contains($request->url(), 'order=asc')
            && str_contains($request->url(), 'starting_after_id=456')
            && str_contains($request->url(), 'limit=1000'));
    }

    public function test_it_downloads_an_original_incoming_invoice(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/invoices/123?format=original' => Http::response('<Invoice />', 200, ['Content-Type' => 'application/xml; charset=utf-8']),
        ]);

        $original = app(SuperPdpClient::class)->originalInvoice('client-id', 'client-secret', '123');

        $this->assertSame('<Invoice />', $original['content']);
        $this->assertSame('application/xml', $original['mime_type']);
    }

    public function test_it_requests_an_e_reporting_preview_without_creating_a_declaration(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/ereportings/preview*' => Http::response('<report>fiction</report>', 200, ['Content-Type' => 'application/xml; charset=utf-8']),
        ]);

        $preview = app(SuperPdpClient::class)->ereportingPreview('client-id', 'client-secret', '2026-10-31', 'transaction');

        $this->assertSame(['status' => 'available', 'mime_type' => 'application/xml', 'content' => '<report>fiction</report>'], $preview);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/ereportings/preview?')
            && str_contains($request->url(), 'date=2026-10-31')
            && str_contains($request->url(), 'kind=transaction')
            && str_contains($request->url(), 'role_code=SE')
            && $request->hasHeader('Accept', 'application/xml'));
    }

    public function test_it_distinguishes_an_empty_preview_from_a_document(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token'], 200),
            'https://api.superpdp.test/v1.beta/ereportings/preview*' => Http::response('', 204),
        ]);

        $this->assertSame(['status' => 'empty', 'mime_type' => null, 'content' => null], app(SuperPdpClient::class)->ereportingPreview('fake', 'fake', '2027-01-02', 'payment'));
    }

    public function test_it_refuses_an_unexpected_preview_format(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token'], 200),
            'https://api.superpdp.test/v1.beta/ereportings/preview*' => Http::response(['unexpected' => true], 200, ['Content-Type' => 'application/json']),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('format inattendu');
        app(SuperPdpClient::class)->ereportingPreview('fake', 'fake', '2027-01-02', 'transaction');
    }

    public function test_it_accepts_well_formed_xml_when_sandbox_returns_text_plain(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token']),
            'https://api.superpdp.test/v1.beta/ereportings/preview*' => Http::response('<report>fiction</report>', 200, ['Content-Type' => 'text/plain; charset=utf-8']),
        ]);

        $preview = app(SuperPdpClient::class)->ereportingPreview('fake', 'fake', '2027-01-02', 'transaction');

        $this->assertSame('available', $preview['status']);
        $this->assertSame('text/plain', $preview['mime_type']);
        $this->assertSame('<report>fiction</report>', $preview['content']);
    }

    public function test_it_rejects_plain_text_that_is_not_xml(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token']),
            'https://api.superpdp.test/v1.beta/ereportings/preview*' => Http::response('not XML', 200, ['Content-Type' => 'text/plain']),
        ]);

        $this->expectException(\LogicException::class);
        app(SuperPdpClient::class)->ereportingPreview('fake', 'fake', '2027-01-02', 'transaction');
    }

    public function test_it_rejects_a_preview_with_a_document_type_declaration(): void
    {
        Http::preventStrayRequests();
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'fake-token']),
            'https://api.superpdp.test/v1.beta/ereportings/preview*' => Http::response('<!DOCTYPE report><report/>', 200, ['Content-Type' => 'application/xml']),
        ]);

        $this->expectException(\LogicException::class);
        app(SuperPdpClient::class)->ereportingPreview('fake', 'fake', '2027-01-02', 'transaction');
    }

    public function test_it_lists_seller_e_reporting_receipts_after_a_cursor(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/ereportings*' => Http::response(['data' => [], 'has_more' => false], 200),
        ]);

        app(SuperPdpClient::class)->ereportings('client-id', 'client-secret', 456);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.superpdp.test/v1.beta/ereportings?')
            && str_contains($request->url(), 'role_code=SE')
            && str_contains($request->url(), 'starting_after_id=456')
            && str_contains($request->url(), 'limit=1000'));
    }

    public function test_it_generates_a_non_submitted_b2c_sandbox_invoice(): void
    {
        config()->set('services.super_pdp.api_url', 'https://api.superpdp.test');
        Http::fake([
            'https://api.superpdp.test/oauth2/token' => Http::response(['access_token' => 'server-token'], 200),
            'https://api.superpdp.test/v1.beta/invoices/generate_test_invoice*' => Http::response('<Invoice />', 200),
        ]);

        $content = app(SuperPdpClient::class)->generateSandboxInvoice('client-id', 'client-secret', true);

        $this->assertSame('<Invoice />', $content);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), 'format=cii')
            && str_contains($request->url(), 'b2c=1'));
    }
}
