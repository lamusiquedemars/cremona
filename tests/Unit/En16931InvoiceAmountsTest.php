<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\En16931InvoiceFactory;
use Illuminate\Support\Collection;
use LogicException;
use Tests\TestCase;

class En16931InvoiceAmountsTest extends TestCase
{
    public function test_unpaid_invoice_keeps_consistent_total_and_amount_due(): void
    {
        $payload = app(En16931InvoiceFactory::class)->make($this->invoice('120.00'));

        $this->assertSame('120.00', $payload['totals']['total_with_vat']);
        $this->assertSame('120.00', $payload['totals']['amount_due_for_payment']);
    }

    public function test_it_refuses_to_generate_a_partially_or_fully_paid_invoice_without_issue_time_evidence(): void
    {
        foreach (['60.00', '0.00'] as $balance) {
            try {
                app(En16931InvoiceFactory::class)->make($this->invoice($balance));
                $this->fail('A changed balance must not be used as the amount due.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('solde a changé', $exception->getMessage());
            }
        }
    }

    private function invoice(string $balance): Invoice
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'reference' => 'FAC-TEST', 'issued_on' => '2027-01-02', 'issued_at' => '2027-01-02 10:00:00', 'currency' => 'EUR',
            'subtotal_amount' => 100, 'tax_amount' => 20, 'total_amount' => 120, 'balance_amount' => $balance,
            'issuer_snapshot' => ['legal_name' => 'Atelier fictif', 'email' => 'test@example.test', 'address_line_1' => '1 rue', 'postal_code' => '75001', 'city' => 'Paris', 'country_code' => 'FR'],
            'recipient_snapshot' => ['name' => 'Client fictif', 'address_line_1' => '2 rue', 'postal_code' => '75001', 'city' => 'Paris', 'country_code' => 'FR'],
        ]);
        $line = new InvoiceLine;
        $line->forceFill(['position' => 1, 'description' => 'Test', 'quantity' => 1, 'unit_amount' => 100, 'net_amount' => 100, 'tax_amount' => 20, 'tax_rate' => 20, 'tax_category' => 'standard']);
        $invoice->setRelation('lines', new Collection([$line]));
        $invoice->setRelation('creditNoteFor', null);

        return $invoice;
    }
}
