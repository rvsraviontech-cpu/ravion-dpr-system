<?php

namespace App\Models\Concerns;

/**
 * Received Time and Consumed Time are filled in when the entry is saved, and
 * kept in a TIME column that has no time zone. Entries made while the system
 * ran on UTC hold the UTC clock, 5½ hours behind. Those are recognised by
 * matching the UTC time of created_at, and shown in Indian time.
 */
trait HasEntryClockTime
{
    protected function entryClockTime(?string $value): ?string
    {
        if (! $value || ! $this->created_at) {
            return $value;
        }

        $savedInUtc = $this->created_at->copy()->utc()->setTimeFromTimeString($value);

        return abs($savedInUtc->getTimestamp() - $this->created_at->getTimestamp()) <= 60
            ? $savedInUtc->setTimezone(config('app.timezone'))->format('H:i:s')
            : $value;
    }
}
