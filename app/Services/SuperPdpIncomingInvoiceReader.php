<?php

namespace App\Services;

use LogicException;

class SuperPdpIncomingInvoiceReader
{
    public function __construct(private readonly SuperPdpClient $client) {}

    /** @param callable(array<string, mixed>): void $consume */
    public function each(string $clientId, string $clientSecret, callable $consume): void
    {
        // Revisit every invoice: a saved row does not prove that its original or
        // events were saved, and existing invoices can acquire new events.
        $cursor = null;
        for ($pageNumber = 0; $pageNumber < 100; $pageNumber++) {
            $page = $this->client->incomingInvoices($clientId, $clientSecret, $cursor);
            $data = $page['data'] ?? null;
            $hasAfter = $page['has_after'] ?? null;
            if (! is_array($data) || ! array_is_list($data) || ! is_bool($hasAfter)) {
                throw new LogicException('Factures reçues Super PDP : pagination invalide.');
            }

            $lastId = $cursor;
            foreach ($data as $invoice) {
                $id = is_array($invoice) ? ($invoice['id'] ?? null) : null;
                if (! is_int($id) || $id <= 0 || ($lastId !== null && $id <= $lastId)) {
                    throw new LogicException('Factures reçues Super PDP : identifiant ou ordre invalide.');
                }
                $lastId = $id;
            }
            if ($hasAfter && $data === []) {
                throw new LogicException('Factures reçues Super PDP : pagination sans progression.');
            }

            foreach ($data as $invoice) {
                $consume($invoice);
            }
            if (! $hasAfter) {
                return;
            }
            $cursor = $lastId;
        }

        throw new LogicException('Factures reçues Super PDP : limite de pages atteinte, synchronisation incomplète.');
    }
}
