<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Organization;
use App\Services\ElectronicReportingManager;
use App\Services\ElectronicReportingSourceCheck;
use App\Services\SuperPdpClient;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ElectronicReportingPaymentReviewTest extends TestCase
{
    public function test_a_b2c_payment_with_an_event_still_requires_fiscal_qualification(): void
    {
        // A private in-memory database; never use the application's configured database.
        config(['database.default' => 'ticket26_memory', 'database.connections.ticket26_memory' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        DB::purge('ticket26_memory');

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('reference');
            $table->string('public_id');
            $table->decimal('total_amount');
            $table->decimal('subtotal_amount');
            $table->decimal('tax_amount');
            $table->string('currency');
            $table->json('recipient_snapshot')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('supply_on')->nullable();
            $table->string('kind')->nullable();
            $table->json('issuer_snapshot')->nullable();
        });
        Schema::create('invoice_transmissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('invoice_id');
            $table->string('provider');
            $table->json('metadata');
        });
        Schema::create('invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('invoice_id');
            $table->date('paid_on');
            $table->decimal('amount');
            $table->string('method');
            $table->string('reference')->nullable();
        });
        Schema::create('organization_integrations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('provider');
            $table->string('name');
            $table->string('status');
            $table->text('credentials');
        });
        (require database_path('migrations/2026_10_31_180000_create_electronic_reports_table.php'))->up();

        DB::table('invoices')->insert(['id' => 1, 'organization_id' => 1, 'company_id' => null, 'reference' => 'TEST-1', 'public_id' => 'test-1', 'total_amount' => 120, 'subtotal_amount' => 100, 'tax_amount' => 20, 'currency' => 'EUR']);
        DB::table('invoice_transmissions')->insert(['organization_id' => 1, 'invoice_id' => 1, 'provider' => 'super_pdp', 'metadata' => json_encode(['events' => [['id' => 123]]])]);
        DB::table('invoice_payments')->insert(['id' => 1, 'organization_id' => 1, 'invoice_id' => 1, 'paid_on' => '2027-01-02', 'amount' => 120, 'method' => 'cash']);

        $organization = new Organization;
        $organization->forceFill(['id' => 1]);
        app(OrganizationContext::class)->run($organization, function (): void {
            $payment = InvoicePayment::query()->findOrFail(1);
            $report = app(ElectronicReportingManager::class)->queuePayment($payment);

            $this->assertSame('needs_completion', $report->status);
            $this->assertSame([], $report->payload['payment_draft']['subtotals']);
            $this->assertArrayNotHasKey('invoice_event_id', $report->payload['payment_draft']);
            $this->assertStringContainsString('qualification fiscale', $report->payload['missing_requirements'][0]);
            $this->assertNull($report->submitted_at);

            // An untouched draft can be refreshed without creating a duplicate.
            DB::table('invoice_payments')->where('id', 1)->update(['amount' => 60]);
            $refreshed = app(ElectronicReportingManager::class)->queuePayment($payment->fresh());
            $this->assertSame($report->id, $refreshed->id);
            $this->assertSame('60.00', $refreshed->amount);

            // Each piece of evidence independently prevents destructive refresh.
            foreach ([
                ['status' => 'previewed', 'payload' => ['super_pdp_preview' => ['batch' => 'test']]],
                ['status' => 'pending_review', 'remote_id' => 'remote-test'],
                ['status' => 'pending_review', 'submitted_at' => '2027-01-02 12:00:00'],
                ['status' => 'pending_review', 'acknowledged_at' => '2027-01-02 12:00:00'],
                ['status' => 'pending_review', 'last_error' => 'Résultat inconnu'],
                ['status' => 'submission_unknown'],
            ] as $evidence) {
                $base = ['status' => 'needs_completion', 'payload' => ['marker' => 'preserve'], 'remote_id' => null, 'submitted_at' => null, 'acknowledged_at' => null, 'last_error' => null];
                $report->forceFill(array_merge($base, $evidence))->save();
                $before = $report->fresh()->getAttributes();
                app(ElectronicReportingManager::class)->queuePayment($payment->fresh());
                $this->assertSame($before, $report->fresh()->getAttributes());
            }

            // The same preservation rule applies to transaction reports.
            DB::table('invoices')->where('id', 1)->update(['issued_on' => '2027-01-02']);
            $invoice = Invoice::query()->findOrFail(1);
            $transaction = app(ElectronicReportingManager::class)->queueInvoice($invoice);
            $this->assertSame('needs_completion', $transaction->status);
            $this->assertStringContainsString('qualification fiscale', $transaction->payload['missing_requirements'][0]);
            $transaction->forceFill(['status' => 'acknowledged', 'remote_id' => 'transaction-test', 'acknowledged_at' => '2027-01-02 12:00:00'])->save();
            $before = $transaction->fresh()->getAttributes();
            app(ElectronicReportingManager::class)->queueInvoice($invoice);
            $this->assertSame($before, $transaction->fresh()->getAttributes());
            $this->assertSame(2, DB::table('electronic_reports')->count());
            $this->assertStringContainsString('Aucun changement', app(ElectronicReportingSourceCheck::class)->message($transaction->fresh()));
            DB::table('invoices')->where('id', 1)->update(['tax_amount' => 19]);
            $this->assertStringContainsString('ont changé', app(ElectronicReportingSourceCheck::class)->message($transaction->fresh()));

            // A changed source is visible, without changing the saved evidence.
            $check = app(ElectronicReportingSourceCheck::class);
            $report->forceFill(['status' => 'needs_completion', 'payload' => $refreshed->payload, 'amount' => 60])->save();
            $this->assertStringContainsString('Aucun changement', $check->message($report->fresh()));
            DB::table('invoice_payments')->where('id', 1)->update(['amount' => 30]);
            $this->assertStringContainsString('ont changé', $check->message($report->fresh()));
            DB::table('invoice_payments')->where('id', 1)->delete();
            $this->assertStringContainsString('impossible', $check->message($report->fresh()));

            DB::table('organization_integrations')->insert(['organization_id' => 1, 'provider' => 'super_pdp', 'name' => 'production', 'status' => 'active', 'credentials' => Crypt::encryptString(json_encode(['client_id' => 'fake', 'client_secret' => 'fake']))]);
            $transaction->forceFill(['status' => 'previewed', 'remote_id' => null, 'acknowledged_at' => null, 'payload' => ['super_pdp_preview' => ['sequence' => 1], 'previewed_at' => '2027-01-02T10:00:00+00:00']])->save();
            $client = \Mockery::mock(SuperPdpClient::class);
            $client->shouldReceive('ereportingPreview')->once()->andReturn(['sequence' => 2]);
            app()->instance(SuperPdpClient::class, $client);
            app(ElectronicReportingManager::class)->preview($transaction);
            $payload = $transaction->fresh()->payload;
            $this->assertSame([1, 2], array_column(array_column($payload['preview_history'], 'preview'), 'sequence'));
            $this->assertSame(2, $payload['super_pdp_preview']['sequence']);

            $client = \Mockery::mock(SuperPdpClient::class);
            $client->shouldReceive('ereportingPreview')->once()->andReturnUsing(function () use ($transaction): array {
                $transaction->fresh()->forceFill(['amount' => 80])->save();

                return ['sequence' => 3];
            });
            app()->instance(SuperPdpClient::class, $client);
            try {
                app(ElectronicReportingManager::class)->preview($transaction);
                $this->fail('A changed report must reject the stale preview.');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('ont changé', $exception->getMessage());
            }
            $this->assertSame($payload, $transaction->fresh()->payload);

            // A status change during the remote read must never be overwritten.
            $client = \Mockery::mock(SuperPdpClient::class);
            $client->shouldReceive('ereportingPreview')->once()->andReturnUsing(function () use ($transaction): array {
                $transaction->fresh()->forceFill(['status' => 'acknowledged', 'remote_id' => 'remote-preserved'])->save();

                return ['sequence' => 3];
            });
            app()->instance(SuperPdpClient::class, $client);
            try {
                app(ElectronicReportingManager::class)->preview($transaction);
                $this->fail('A changed remote status must be preserved.');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('ont changé', $exception->getMessage());
            }
            $this->assertSame('remote-preserved', $transaction->fresh()->remote_id);
            $this->assertSame($payload, $transaction->fresh()->payload);
        });
    }
}
