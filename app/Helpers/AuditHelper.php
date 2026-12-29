<?php

namespace App\Helpers;

use App\Models\AuditLog;
use Illuminate\Support\Carbon;

class AuditHelper
{
    public static function log(
        string $module,
        string $action,
        ?string $recordType = null,
        ?int $recordId = null,
        ?string $description = null,
        $oldValues = null,
        $newValues = null
    ) {

        AuditLog::create([

            'user_id' => auth()->id(),

            'module' => $module,

            'action' => $action,

            'record_type' => $recordType,

            'record_id' => $recordId,

            'description' => $description,

            'ip_address' => request()->ip(),

            'user_agent' => request()->userAgent(),

            'old_values' => self::localTimes($oldValues),

            'new_values' => self::localTimes($newValues),

        ]);
    }

    /**
     * Model toArray() writes dates in UTC, which would record 29 Dec as
     * 28 Dec 18:30. Record them in the application's time instead.
     */
    private static function localTimes(mixed $values): mixed
    {
        if (is_array($values)) {
            return array_map(self::localTimes(...), $values);
        }

        if (is_string($values)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $values)) {
            return Carbon::parse($values)
                ->setTimezone(config('app.timezone'))
                ->toIso8601String();
        }

        return $values;
    }
}
