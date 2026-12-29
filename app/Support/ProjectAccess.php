<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ProjectAccess
{
    /**
     * Roles that only work with the projects they are assigned to.
     */
    private const ASSIGNED_ONLY_ROLES = ['Engineer', 'Site Engineer'];

    public static function isLimitedToAssignedProjects(): bool
    {
        return in_array(auth()->user()?->role?->name, self::ASSIGNED_ONLY_ROLES, true);
    }

    /**
     * Ids of the current user's assigned active projects, for use inside another query.
     */
    public static function assignedProjectIdsQuery(): Builder
    {
        return DB::table('project_user')
            ->join('projects', 'projects.id', '=', 'project_user.project_id')
            ->where('project_user.user_id', auth()->id())
            ->where('projects.status', 'Active')
            ->select('project_user.project_id');
    }

    /**
     * Return all projects the current user is allowed to access.
     */
    public static function availableProjects()
    {
        $user = auth()->user();

        if (! $user) {
            return collect();
        }

        $role = $user->role?->name;

        /*
        |--------------------------------------------------------------------------
        | Management Roles
        |--------------------------------------------------------------------------
        |
        | These roles can access every active project.
        |
        */

        if (in_array($role, [
            'Admin',
            'CEO',
            'PMO',
            'DGM',
            'Accountant',
            'Store',
        ])) {

            return Project::query()
                ->active()
                ->orderBy('project_name')
                ->get();
        }

        /*
        |--------------------------------------------------------------------------
        | Engineer Roles
        |--------------------------------------------------------------------------
        |
        | Engineers can only access assigned projects.
        |
        */

        if (in_array($role, self::ASSIGNED_ONLY_ROLES, true)) {

            return $user->projects()
                ->active()
                ->orderBy('project_name')
                ->get();
        }

        /*
        |--------------------------------------------------------------------------
        | Default
        |--------------------------------------------------------------------------
        */

        return collect();
    }

    /**
     * Return allowed project IDs.
     */
    public static function allowedProjectIds(): array
    {
        return self::availableProjects()
            ->pluck('id')
            ->toArray();
    }

    /**
     * Determine whether the current user can access a project.
     */
    public static function canAccess(int $projectId): bool
    {
        return in_array(
            $projectId,
            self::allowedProjectIds(),
            true
        );
    }

    /**
     * Abort if the current user cannot access the project.
     */
    public static function authorize(int $projectId): void
    {
        abort_unless(
            self::canAccess($projectId),
            403,
            'You are not authorised to access this project.'
        );
    }
}