<?php

namespace App\Services;

use App\Models\ElectronicReport;
use App\Models\ElectronicReportingQualification;
use App\Models\User;
use App\Tenancy\OrganizationContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ElectronicReportingQualificationRecorder
{
    public const NATURES = ['goods' => 'Biens', 'services' => 'Services', 'mixed' => 'Biens et services', 'unknown' => 'À déterminer'];

    public const RECIPIENTS = ['taxable' => 'Assujetti à la TVA', 'non_taxable' => 'Non assujetti à la TVA', 'unknown' => 'À déterminer'];

    public const EXIGIBILITY = ['receipt' => 'À l’encaissement', 'debit' => 'Aux débits', 'mixed' => 'Mixte ou à détailler', 'unknown' => 'À déterminer'];

    /** @param array<string, mixed> $data */
    public function record(ElectronicReport $report, User $actor, array $data): ElectronicReportingQualification
    {
        $organization = app(OrganizationContext::class)->require();
        if ($report->organization_id !== $organization->getKey()
            || ! app(OrganizationModuleAccess::class)->manageableBy($actor, 'invoicing', $organization)) {
            throw new AuthorizationException;
        }

        $validated = Validator::make($data, [
            'operation_nature' => ['required', Rule::in(array_keys(self::NATURES))],
            'recipient_tax_status' => ['required', Rule::in(array_keys(self::RECIPIENTS))],
            'vat_exigibility' => ['required', Rule::in(array_keys(self::EXIGIBILITY))],
        ])->validate();

        return DB::transaction(function () use ($report, $actor, $validated): ElectronicReportingQualification {
            $current = ElectronicReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            return ElectronicReportingQualification::query()->create(array_merge($validated, [
                'electronic_report_id' => $current->getKey(), 'recorded_by_user_id' => $actor->getKey(),
            ]));
        });
    }
}
