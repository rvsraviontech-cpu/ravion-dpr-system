<?php

namespace App\Models\Concerns;

use App\Helpers\AuditHelper;
use Illuminate\Support\Str;
use LogicException;

/**
 * Accounts records: every change goes to the Audit Trail by itself, and nothing can be deleted.
 * The law asks company accounts for a log of changes that cannot be switched off.
 */
trait KeepsEveryChange
{
    public static function bootKeepsEveryChange(): void
    {
        static::created(fn (self $record) => $record->logChange('Created', null, $record->getAttributes()));

        static::updated(function (self $record): void {
            $changes = collect($record->getChanges())->except('updated_at')->all();

            if ($changes !== []) {
                // Inside this event the original values are still the ones from before the change.
                $record->logChange('Changed', array_intersect_key($record->getRawOriginal(), $changes), $changes);
            }
        });

        static::deleting(fn () => throw new LogicException('Accounts records are cancelled, never deleted.'));
    }

    private function logChange(string $action, ?array $old, array $new): void
    {
        AuditHelper::log('Accounts', $action, class_basename($this), $this->getKey(),
            Str::headline(class_basename($this)).' '.($this->number ?? '#'.$this->getKey()).' '.Str::lower($action).'.', $old, $new);
    }
}
