<?php

namespace App\Services;

use LogicException;

class SuperPdpOutgoingInvoiceFinder
{
    public function __construct(private readonly SuperPdpClient $client) {}

    /** @return array<string, mixed>|null */
    public function find(string $clientId, string $clientSecret, string $externalId): ?array
    {
        $cursor = null;
        $match = null;

        for ($pageNumber = 0; $pageNumber < 10; $pageNumber++) {
            $page = $this->client->outgoingInvoices($clientId, $clientSecret, $cursor);
            $invoices = $page['data'] ?? null;
            $hasBefore = $page['has_before'] ?? null;
            if (! is_array($invoices) || ! array_is_list($invoices) || ! is_bool($hasBefore)) {
                throw new LogicException('Recherche Super PDP incomplète : réponse de pagination invalide.');
            }

            $lastId = $cursor;
            foreach ($invoices as $invoice) {
                $id = is_array($invoice) ? ($invoice['id'] ?? null) : null;
                if (! is_int($id) || $id <= 0 || ($lastId !== null && $id >= $lastId)) {
                    throw new LogicException('Recherche Super PDP incomplète : ordre ou identifiant de facture invalide.');
                }
                $lastId = $id;
                if (($invoice['external_id'] ?? null) === $externalId) {
                    if ($match !== null) {
                        throw new LogicException('Plusieurs factures Super PDP portent cet identifiant ; vérification manuelle nécessaire.');
                    }
                    $match = $invoice;
                }
            }

            if (! $hasBefore) {
                return $match;
            }
            if ($invoices === [] || $lastId === $cursor) {
                throw new LogicException('Recherche Super PDP incomplète : pagination sans progression.');
            }
            $cursor = $lastId;
        }

        throw new LogicException('Recherche Super PDP incomplète : limite de pages atteinte ; vérification manuelle nécessaire.');
    }
}
