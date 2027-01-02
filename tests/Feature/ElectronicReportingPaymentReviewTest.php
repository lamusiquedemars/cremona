<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Organization;
use App\Services\ElectronicReportingManager;
use App\Tenancy\OrganizationContext;
use Illuminate\Database\Schema\Blueprint;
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
            $this->assertSame(123, $report->payload['payment_draft']['invoice_event_id']);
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
            $invoice = Invoice::query()->findOrFail(1);
            $invoice->issued_on = '2027-01-02';
            $transaction = app(ElectronicReportingManager::class)->queueInvoice($invoice);
            $transaction->forceFill(['status' => 'acknowledged', 'remote_id' => 'transaction-test', 'acknowledged_at' => '2027-01-02 12:00:00'])->save();
            $before = $transaction->fresh()->getAttributes();
            app(ElectronicReportingManager::class)->queueInvoice($invoice);
            $this->assertSame($before, $transaction->fresh()->getAttributes());
            $this->assertSame(2, DB::table('electronic_reports')->count());
        });
    }
}
