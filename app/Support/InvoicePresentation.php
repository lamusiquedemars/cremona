<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Person;

class InvoicePresentation
{
    public static function isIvoIncidit(Organization $organization): bool
    {
        return $organization->slug === 'atelier-ivo-incidit';
    }

    public static function reference(string $prefix, string $year, int $number, Organization $organization): string
    {
        return $prefix.'-'.$year.'-'.str_pad((string) $number, self::isIvoIncidit($organization) ? 3 : 5, '0', STR_PAD_LEFT);
    }

    public static function quantityLabel(mixed $value, ?string $unit): string
    {
        $unit = trim((string) $unit);

        return self::quantity($value).($unit !== '' && $unit !== '1' ? ' '.$unit : '');
    }

    public static function personName(Person $person): string
    {
        $name = trim(trim((string) $person->first_name).' '.trim((string) $person->last_name));
        $display = trim((string) $person->display_name);

        return $name !== '' && ($display === '' || filter_var($display, FILTER_VALIDATE_EMAIL)) ? $name : ($display ?: $name);
    }

    public static function recipientName(Invoice $invoice): ?string
    {
        $snapshot = data_get($invoice->recipient_snapshot, 'name');
        if ($invoice->issued_at !== null) {
            return $snapshot;
        }

        if ($invoice->company_id !== null) {
            return $invoice->company?->legal_name ?: $invoice->company?->name;
        }

        return $invoice->person !== null ? self::personName($invoice->person) : $snapshot;
    }

    public static function quantity(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ',');
    }

    public static function quantityInput(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }
}
