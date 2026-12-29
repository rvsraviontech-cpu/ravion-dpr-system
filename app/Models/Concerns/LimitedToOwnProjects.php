<?php

namespace App\Models\Concerns;

use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Site engineers only find, open and save records of the projects they are
 * assigned to. Every other role is unaffected.
 *
 * Document numbering and machine meter readings must look across all projects:
 * use Model::acrossProjects() there instead of Model::query().
 */
trait LimitedToOwnProjects
{
    public static function bootLimitedToOwnProjects(): void
    {
        static::addGlobalScope('own_projects', function (Builder $query): void {
            if (ProjectAccess::isLimitedToAssignedProjects()) {
                $query->whereIn(
                    $query->getModel()->qualifyColumn('project_id'),
                    ProjectAccess::assignedProjectIdsQuery()
                );
            }
        });

        static::saving(function (self $record): void {
            if (
                $record->project_id
                && $record->isDirty('project_id')
                && ProjectAccess::isLimitedToAssignedProjects()
            ) {
                ProjectAccess::authorize((int) $record->project_id);
            }
        });
    }

    public static function acrossProjects(): Builder
    {
        return static::withoutGlobalScope('own_projects');
    }
}
