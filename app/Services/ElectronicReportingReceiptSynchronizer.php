<?php

namespace App\Services;

use App\Models\ElectronicReportingBatch;
use App\Models\Organization;
use App\Models\OrganizationIntegration;
use App\Tenancy\OrganizationContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class ElectronicReportingReceiptSynchronizer
{
    public function synchronize(Organization $organization): int
    {
        return app(OrganizationContext::class)->run($organization, function () use ($organization): int {
            $integration = OrganizationIntegration::withoutGlobalScopes()->where('organization_id', $organization->id)
                ->where('provider', 'super_pdp')->where('name', 'production')->where('status', 'active')->first();
            $credentials = $integration?->credentials ?? [];
            if (! is_string($credentials['client_id'] ?? null) || ! is_string($credentials['client_secret'] ?? null)) {
                throw new LogicException('Connectez Super PDP en production avant d’actualiser les accusés e-reporting.');
            }

            $cursor = null;
            $count = 0;
            do {
                $page = app(SuperPdpClient::class)->ereportings($credentials['client_id'], $credentials['client_secret'], $cursor);
                $data = data_get($page, 'data');
                if (! is_array($data) || ! array_is_list($data) || ! is_bool(data_get($page, 'has_more'))) {
                    throw new LogicException('Réponse e-reporting incomplète : synchronisation à vérifier.');
                }
                foreach ($data as $batch) {
                    if (! is_array($batch) || ! is_numeric(data_get($batch, 'id')) || (int) $batch['id'] <= 0) {
                        throw new LogicException('Lot e-reporting invalide : synchronisation à vérifier.');
                    }
                }
                $batches = collect($data);
                foreach ($batches as $batch) {
                    $this->storeBatch($batch);
                    $count++;
                }
                $lastId = $batches->pluck('id')->filter(fn (mixed $id): bool => is_numeric($id))->last();
                $nextCursor = is_numeric($lastId) ? (int) $lastId : null;
                if (data_get($page, 'has_more') !== true) {
                    break;
                }
                if ($nextCursor === null || ($cursor !== null && $nextCursor <= $cursor)) {
                    throw new LogicException('Pagination e-reporting incohérente : synchronisation incomplète.');
                }
                $cursor = $nextCursor;
            } while (true);

            return $count;
        });
    }

    /** @param array<string, mixed> $batch */
    private function storeBatch(array $batch): void
    {
        $kind = data_get($batch, 'kind');
        $role = data_get($batch, 'role_code');
        $start = $this->date(data_get($batch, 'start_period'));
        $end = $this->date(data_get($batch, 'end_period'));
        if (! in_array($kind, ['transaction', 'payment'], true) || ! in_array($role, ['SE', 'BY'], true)
            || $start === null || $end === null || $start > $end) {
            throw new LogicException('Lot e-reporting incomplet : les données déjà conservées ne sont pas modifiées.');
        }

        DB::transaction(function () use ($batch, $kind, $role, $start, $end): void {
            $record = ElectronicReportingBatch::query()->where('remote_id', (int) $batch['id'])->lockForUpdate()->first();
            if ($record !== null && ($record->kind !== $kind || $record->role_code !== $role
                || ($record->start_period !== null && $record->start_period->toDateString() !== $start)
                || ($record->end_period !== null && $record->end_period->toDateString() !== $end))) {
                throw new LogicException('Le lot Super PDP diffère des données conservées : vérification nécessaire.');
            }

            $events = app(ElectronicReportingEventHistory::class)->merge($record?->events, data_get($batch, 'events'));
            $values = ['kind' => $kind, 'role_code' => $role, 'start_period' => $start, 'end_period' => $end, 'events' => $events, 'synchronized_at' => now()];
            if ($record === null) {
                ElectronicReportingBatch::query()->create(array_merge(['remote_id' => (int) $batch['id']], $values));
            } else {
                $record->update($values);
            }
        }, 3);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);

            return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }
}
