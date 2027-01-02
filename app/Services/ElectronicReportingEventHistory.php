<?php

namespace App\Services;

use LogicException;

class ElectronicReportingEventHistory
{
    /**
     * Preserve every distinct version, including changes to an event with the
     * same remote id. Repeated identical responses do not duplicate evidence.
     *
     * @return list<array<string, mixed>>
     */
    public function merge(mixed $stored, mixed $incoming): array
    {
        $stored ??= [];
        if (! is_array($stored) || ! array_is_list($stored) || ! is_array($incoming) || ! array_is_list($incoming)) {
            throw new LogicException('Historique e-reporting invalide : les événements existants ont été conservés.');
        }

        foreach (array_merge($stored, $incoming) as $event) {
            if (! is_array($event)) {
                throw new LogicException('Événement e-reporting invalide : les événements existants ont été conservés.');
            }
        }

        foreach ($incoming as $event) {
            if (! is_numeric($event['id'] ?? null) || (int) $event['id'] <= 0
                || ! is_string($event['status_code'] ?? null) || $event['status_code'] === ''
                || ! is_string($event['created_at'] ?? null) || $event['created_at'] === '') {
                throw new LogicException('Événement Super PDP incomplet : les événements existants ont été conservés.');
            }

            $alreadyStored = false;
            foreach ($stored as $existing) {
                if ($this->canonical($existing) === $this->canonical($event)) {
                    $alreadyStored = true;
                    break;
                }
            }
            if (! $alreadyStored) {
                $stored[] = $event;
            }
        }

        return $stored;
    }

    /** @param array<mixed> $value @return array<mixed> */
    private function canonical(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonical($item);
            }
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
