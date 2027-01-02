<?php

namespace App\Services;

class SuperPdpInvoiceStatus
{
    /** @param list<array<string, mixed>> $events */
    public function resolve(array $events, string $previous): string
    {
        $codes = array_column($events, 'status_code');
        $status = in_array('api:rejected', $codes, true) || in_array('fr:213', $codes, true) ? 'rejected'
            : (in_array('fr:210', $codes, true) ? 'refused'
                : (in_array('api:invalid', $codes, true) || in_array('fr:501', $codes, true) ? 'invalid'
                    : (in_array('api:sent', $codes, true) || in_array('fr:201', $codes, true) ? 'sent' : 'submitted')));

        // Old records may lack their original events. An incomplete history
        // cannot turn a refusal or a previously sent document into a success.
        if ((in_array($previous, ['rejected', 'refused', 'invalid'], true) && in_array($status, ['submitted', 'sent'], true))
            || ($previous === 'sent' && $status === 'submitted')) {
            return $previous;
        }

        return $status;
    }
}
