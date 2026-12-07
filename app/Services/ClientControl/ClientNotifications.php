<?php

namespace App\Services\ClientControl;

use App\Models\ClientUser;
use App\Models\ClientProjectGrant;
use App\Notifications\ClientProjectNotification;

final class ClientNotifications
{
    public const TITLES = [
        'work-progress' => 'Work progress update',
        'payments' => 'Payment statement update',
        'quality' => 'Quality and testing update',
        'drawings' => 'Drawing update',
        'documents' => 'Document update',
        'decisions' => 'Decision update',
        'support' => 'Support update',
    ];

    public function __construct(private ClientProjectAccess $access) {}

    // Call only after an authorized publication or public support event commits.
    // No sensitive record details are stored in the notification payload.
    public function send(ClientUser $client, int $projectId, string $module, ?array $roles = null): bool
    {
        if (!isset(self::TITLES[$module]) || $projectId < 1) {
            throw new \InvalidArgumentException('Invalid notification target.');
        }
        if ($module === 'documents' && $roles === null) {
            throw new \InvalidArgumentException('Document visibility roles required.');
        }
        $roles = array_values(array_intersect(ClientProjectGrant::ROLES, $roles ?? ClientProjectGrant::ROLES));
        if ($module === 'payments') {
            $roles = array_values(array_intersect($roles, ['Owner/Decision Maker', 'Finance Viewer']));
        }
        if (!$roles || !$this->access->allowed($client, $projectId, $roles)) {
            return false;
        }
        $client->notify(new ClientProjectNotification([
            'project_id' => $projectId, 'module' => $module, 'roles' => $roles,
        ]));
        return true;
    }

    public function visible(ClientUser $client)
    {
        $query = $client->notifications()->where('type', ClientProjectNotification::class)
            ->whereIn('data->module', array_keys(self::TITLES));
        if ($client->status !== 'Active' || $client->deactivated_at !== null) {
            return $query->whereRaw('1 = 0');
        }
        $grants = $this->access->grants($client)->get(['project_id', 'role']);
        return $query->where(function ($q) use ($grants) {
            $q->whereRaw('1 = 0');
            foreach ($grants->unique(fn ($g) => $g->project_id.'|'.$g->role) as $grant) {
                if (!in_array($grant->role, ClientProjectGrant::ROLES, true)) { continue; }
                $q->orWhere(function ($branch) use ($grant) {
                    $branch->where('data->project_id', (int) $grant->project_id)
                        ->whereJsonContains('data->roles', $grant->role);
                    if (!in_array($grant->role, ['Owner/Decision Maker', 'Finance Viewer'], true)) {
                        $branch->where('data->module', '!=', 'payments');
                    }
                });
            }
        });
    }
}
