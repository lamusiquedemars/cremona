<?php

namespace App\Services;

use LogicException;

class SuperPdpInvoiceEventReader
{
    public function __construct(
        private readonly SuperPdpClient $client,
        private readonly ElectronicReportingEventHistory $history,
    ) {}

    /** @return list<array<string, mixed>> */
    public function read(string $clientId, string $clientSecret, string $invoiceId): array
    {
        $cursor = null;
        $events = [];

        for ($pageNumber = 0; $pageNumber < 100; $pageNumber++) {
            $page = $this->client->invoiceEvents($clientId, $clientSecret, $invoiceId, $cursor);
            $data = $page['data'] ?? null;
            $hasAfter = $page['has_after'] ?? null;
            if (! is_array($data) || ! array_is_list($data) || ! is_bool($hasAfter)) {
                throw new LogicException('Historique Super PDP incomplet : pagination invalide.');
            }

            $lastId = $cursor;
            foreach ($data as $event) {
                $id = is_array($event) ? ($event['id'] ?? null) : null;
                if (! is_int($id) || $id <= 0 || ($lastId !== null && $id <= $lastId)
                    || (string) ($event['invoice_id'] ?? '') !== $invoiceId) {
                    throw new LogicException('Historique Super PDP incomplet : événement ou ordre invalide.');
                }
                $lastId = $id;
            }
            $events = $this->history->merge($events, $data);
            if (! $hasAfter) {
                return $events;
            }
            if ($data === [] || $lastId === $cursor) {
                throw new LogicException('Historique Super PDP incomplet : pagination sans progression.');
            }
            $cursor = $lastId;
        }

        throw new LogicException('Historique Super PDP incomplet : limite de pages atteinte.');
    }
}
