<?php

namespace Tests\Feature;

use App\Helpers\AuditHelper;
use App\Models\AuditLog;
use App\Models\MaterialReceived;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The system shows and uses Indian time. None of these need the database.
 */
class IndianTimeTest extends TestCase
{
    public function test_database_connections_use_the_same_offset_as_the_application(): void
    {
        $offset = now()->format('P');

        $this->assertSame('+05:30', $offset);
        $this->assertSame($offset, config('database.connections.mysql.timezone'));
        $this->assertSame($offset, config('database.connections.mariadb.timezone'));
    }

    public function test_today_changes_at_midnight_in_india(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29T19:30:00Z'));

        $this->assertSame('2026-12-30', today()->toDateString());
        $this->assertTrue(validator(['date' => '2026-12-30'], ['date' => 'before_or_equal:today'])->passes());
    }

    public function test_received_time_is_right_for_entries_before_and_after_the_change(): void
    {
        // Both were saved at 2:23 PM in India.
        $this->assertSame('14:23:20', $this->receivedAt('08:53:20')->received_time);
        $this->assertSame('14:23:20', $this->receivedAt('14:23:20')->received_time);

        // Not the time of entry, so it is left alone.
        $this->assertSame('10:00:00', $this->receivedAt('10:00:00')->received_time);
    }

    public function test_audit_log_keeps_the_calendar_date(): void
    {
        $saved = null;
        AuditLog::creating(function (AuditLog $log) use (&$saved): bool {
            $saved = $log->new_values;

            return false;
        });

        $project = (new Project())->forceFill(['project_name' => 'Tower', 'start_date' => '2026-12-29']);
        AuditHelper::log('Projects', 'Updated', newValues: $project->toArray());

        $this->assertSame('2026-12-29T00:00:00+05:30', $saved['start_date']);
        $this->assertSame('Tower', $saved['project_name']);
    }

    private function receivedAt(string $time): MaterialReceived
    {
        return (new MaterialReceived())->setRawAttributes([
            'received_time' => $time,
            'created_at' => '2026-12-29 14:23:21',
        ]);
    }
}
