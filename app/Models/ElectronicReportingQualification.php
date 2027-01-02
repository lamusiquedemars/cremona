<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

#[Fillable(['electronic_report_id', 'recorded_by_user_id', 'operation_nature', 'recipient_tax_status', 'vat_exigibility'])]
class ElectronicReportingQualification extends Model
{
    use BelongsToOrganization;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Une qualification enregistrée ne peut pas être modifiée.'));
        static::deleting(fn () => throw new LogicException('Une qualification enregistrée ne peut pas être supprimée.'));
    }
}
