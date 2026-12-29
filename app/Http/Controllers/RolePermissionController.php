<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Permission;
use Illuminate\Http\Request;
use App\Helpers\AuditHelper;
use App\Support\PermissionCatalogue;

class RolePermissionController extends Controller
{
    public function index()
{
    $roles = Role::withCount([
        'users',
        'permissions' => fn ($query) => $query->where('is_active', true),
    ])
        ->orderBy('name')
        ->get();

    $totalPermissions = Permission::where('is_active', true)->count();

    return view(
        'role-permissions.index',
        compact('roles', 'totalPermissions')
    );
}

    public function edit(Role $role)
    {
        $areas = PermissionCatalogue::arrange(
            Permission::where('is_active', true)->orderBy('name')->get()
        );

        $assignedPermissions = $role->permissions()
            ->pluck('permissions.id')
            ->toArray();

        return view(
            'role-permissions.edit',
            compact('role', 'areas', 'assignedPermissions')
        );
    }

    public function update(Request $request, Role $role)
    {
        $oldPermissionNames = $role->permissions()
    ->pluck('permissions.name')
    ->toArray();

$validated = $request->validate([
    'permissions' => ['array'],
    'permissions.*' => ['integer', 'exists:permissions,id'],
]);

// Switched-off permissions are not on the page, so keep the ones this role already had.
$permissionIds = $role->permissions()
    ->where('is_active', false)
    ->pluck('permissions.id')
    ->merge($validated['permissions'] ?? [])
    ->unique();

$role->permissions()->sync($permissionIds);

$newPermissionNames = $role->permissions()
    ->pluck('permissions.name')
    ->toArray();

AuditHelper::log(
    'Role Permissions',
    'Updated',
    'Role',
    $role->id,
    'Permissions updated for role: ' . $role->name,
    [
        'permissions' => $oldPermissionNames
    ],
    [
        'permissions' => $newPermissionNames
    ]
);

        return redirect()
            ->route('role-permissions.index')
            ->with('success', 'Role permissions updated successfully.');
    }
}