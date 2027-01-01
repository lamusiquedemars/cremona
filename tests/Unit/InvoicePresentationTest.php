<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Person;
use App\Support\InvoicePresentation;
use PHPUnit\Framework\TestCase;

class InvoicePresentationTest extends TestCase
{
    public function test_person_name_falls_back_to_first_and_last_name_when_display_name_is_an_email(): void
    {
        $person = new Person(['first_name' => 'Camille', 'last_name' => 'Martin', 'display_name' => 'camille@example.test']);
        self::assertSame('Camille Martin', InvoicePresentation::personName($person));
        $person->display_name = 'Camille M.';
        self::assertSame('Camille M.', InvoicePresentation::personName($person));
    }

    public function test_draft_displays_its_client_and_issued_invoice_keeps_its_snapshot(): void
    {
        $person = new Person(['first_name' => 'Camille', 'last_name' => 'Martin', 'display_name' => 'camille@example.test']);
        $invoice = new Invoice(['person_id' => 1]);
        $invoice->setDateFormat('Y-m-d H:i:s');
        $invoice->setRelation('person', $person);
        self::assertSame('Camille Martin', InvoicePresentation::recipientName($invoice));
        $invoice->forceFill(['issued_at' => '2027-01-01 10:00:00', 'recipient_snapshot' => ['name' => 'Ancien nom']]);
        self::assertSame('Ancien nom', InvoicePresentation::recipientName($invoice));
    }

    public function test_company_takes_precedence_for_a_draft(): void
    {
        $invoice = new Invoice(['person_id' => 1, 'company_id' => 2]);
        $invoice->setRelation('company', new Company(['name' => 'Atelier', 'legal_name' => 'Atelier SARL']));
        self::assertSame('Atelier SARL', InvoicePresentation::recipientName($invoice));
    }

    public function test_quantity_uses_clear_french_formatting(): void
    {
        self::assertSame('1', InvoicePresentation::quantity('1.000'));
        self::assertSame('1,25', InvoicePresentation::quantity('1.250'));
        self::assertSame('1 000', InvoicePresentation::quantity('1000.000'));
        self::assertSame('0,001', InvoicePresentation::quantity('0.001'));
        self::assertSame('1', InvoicePresentation::quantityInput('1.000'));
        self::assertSame('1.25', InvoicePresentation::quantityInput('1.250'));
    }
}
