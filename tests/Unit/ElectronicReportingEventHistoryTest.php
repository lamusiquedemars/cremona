<?php

namespace Tests\Unit;

use App\Services\ElectronicReportingEventHistory;
use LogicException;
use PHPUnit\Framework\TestCase;

class ElectronicReportingEventHistoryTest extends TestCase
{
    public function test_it_keeps_previous_events_and_deduplicates_repeated_responses(): void
    {
        $sent = ['id' => 1, 'status_code' => 'ppf:ereporting', 'created_at' => '2027-01-02T10:00:00Z'];
        $ack = ['id' => 2, 'status_code' => 'ppf:ereporting-ack', 'created_at' => '2027-01-02T10:05:00Z'];
        $history = new ElectronicReportingEventHistory;

        $this->assertSame([$sent, $ack], $history->merge([$sent], [$ack, $sent, $ack]));
        $this->assertSame([$sent], $history->merge([$sent], []));
    }

    public function test_it_preserves_distinct_versions_of_the_same_event(): void
    {
        $first = ['id' => 1, 'status_code' => 'ppf:ereporting', 'created_at' => '2027-01-02T10:00:00Z'];
        $changed = array_merge($first, ['status_code' => 'ppf:ereporting-rejected']);

        $this->assertSame([$first, $changed], (new ElectronicReportingEventHistory)->merge([$first], [$changed]));
    }

    public function test_it_refuses_incomplete_response_events(): void
    {
        $this->expectException(LogicException::class);
        (new ElectronicReportingEventHistory)->merge([['id' => 1]], [['id' => 2]]);
    }

    public function test_it_refuses_to_replace_an_invalid_stored_history(): void
    {
        $this->expectException(LogicException::class);
        (new ElectronicReportingEventHistory)->merge(['unexpected' => 'data'], []);
    }
}
