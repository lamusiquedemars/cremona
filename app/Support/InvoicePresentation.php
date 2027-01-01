<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Person;

class InvoicePresentation
{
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
