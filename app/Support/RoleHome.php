<?php

namespace App\Support;

use App\Models\User;

class RoleHome
{
    /**
     * Name of the dashboard route the user should land on.
     */
    public static function routeName(?User $user): string
    {
        return match ($user?->role?->name) {
            'Engineer', 'Site Engineer', 'Site Supervisor' => 'engineer-dashboard',
            'Admin' => 'admin-dashboard',
            'PMO', 'DGM' => 'pmo-dashboard',
            'CEO' => 'ceo-dashboard',
            'Accountant' => 'accountant-dashboard',
            default => 'dashboard',
        };
    }
}
