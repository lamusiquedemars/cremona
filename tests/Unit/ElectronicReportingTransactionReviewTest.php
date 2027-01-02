<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\ElectronicReportingTransactionReview;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ElectronicReportingTransactionReviewTest extends TestCase
{
    public function test_b2c_transaction_is_not_qualified_from_the_recipient_record_alone(): void
    {
        $invoice = new Invoice;
        $invoice->forceFill(['company_id' => null]);

        $this->assertSame(['qualification fiscale de l’opération et du destinataire'], app(ElectronicReportingTransactionReview::class)->missingRequirements($invoice, 'b2c'));
    }

    public function test_international_identifiers_do_not_replace_fiscal_qualification(): void
    {
        $invoice = new Invoice;
        $invoice->forceFill(['company_id' => 1, 'reference' => 'TEST-1', 'issued_on' => '2027-01-02', 'recipient_snapshot' => ['country_code' => 'BE', 'vat_number' => 'BE0123456789']]);
        $invoice->setRelation('lines', new Collection([new InvoiceLine]));

        $this->assertSame(['qualification fiscale de l’opération et du destinataire'], app(ElectronicReportingTransactionReview::class)->missingRequirements($invoice, 'b2b_international'));
    }

    public function test_international_missing_fields_remain_visible(): void
    {
        $invoice = new Invoice;
        $invoice->forceFill(['company_id' => 1, 'reference' => 'TEST-1', 'issued_on' => '2027-01-02', 'recipient_snapshot' => ['country_code' => 'BE']]);
        $invoice->setRelation('lines', new Collection([new InvoiceLine]));

        $this->assertSame([
            'qualification fiscale de l’opération et du destinataire',
            'identifiant fiscal ou d’immatriculation du client',
        ], app(ElectronicReportingTransactionReview::class)->missingRequirements($invoice, 'b2b_international'));
    }
}
