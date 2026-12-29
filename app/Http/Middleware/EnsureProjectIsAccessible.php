<?php

namespace App\Http\Middleware;

use App\Support\ProjectAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops site engineers from opening {project} addresses of projects they are not assigned to.
 */
class EnsureProjectIsAccessible
{
    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');

        if ($project && ProjectAccess::isLimitedToAssignedProjects()) {
            ProjectAccess::authorize((int) (is_object($project) ? $project->getKey() : $project));
        }

        return $next($request);
    }
}
