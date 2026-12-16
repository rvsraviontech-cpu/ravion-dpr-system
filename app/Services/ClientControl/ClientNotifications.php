<?php

namespace App\Services\ClientControl;

use App\Models\ClientUser;
use Illuminate\Support\Facades\DB;
use App\Models\ClientProjectGrant;
use App\Notifications\ClientProjectNotification;
use App\Services\ClientControl\Push\ClientPushDelivery;
use Illuminate\Support\Facades\Log;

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


    // Database-only notification: participates in the publication transaction.
    // Stable UUID per event and recipient prevents duplicate inserts.
    public static function record(int $projectId, string $module, int $recordId, string $event, ?string $visibility = null, ?int $recipient = null): void
    {
        if (!isset(self::TITLES[$module]) || $projectId < 1 || $recordId < 1 || DB::transactionLevel() < 1) {
            throw new \LogicException('Invalid transactional notification event.');
        }
        if ($module === 'support' && !$recipient) throw new \LogicException('Support recipient required.');
        $roles = ClientProjectGrant::ROLES;
        if ($module === 'payments') $roles = ['Owner/Decision Maker', 'Finance Viewer'];
        if ($module === 'documents') {
            $roles = $visibility === 'All' ? $roles : array_values(array_intersect($roles, [$visibility === 'Owner' ? 'Owner/Decision Maker' : $visibility]));
        }
        $access = app(ClientProjectAccess::class);
        $ids = DB::table('client_project_grants')->where('project_id', $projectId)->when($recipient !== null, fn ($q) => $q->where('client_user_id', $recipient))->distinct()->pluck('client_user_id');
        foreach (ClientUser::whereIn('id', $ids)->get() as $client) {
            if (!$roles || !$access->allowed($client, $projectId, $roles)) continue;
            $hash = hash('sha256', implode('|', [$client->id, $projectId, $module, $recordId, $event]));
            $id = substr($hash,0,8).'-'.substr($hash,8,4).'-8'.substr($hash,13,3).'-a'.substr($hash,17,3).'-'.substr($hash,20,12);
            $client->notifications()->getRelated()->newQuery()->upsert([[
                'id' => $id, 'type' => ClientProjectNotification::class,
                'notifiable_type' => $client->getMorphClass(), 'notifiable_id' => $client->getKey(),
                'data' => json_encode(['project_id'=>$projectId,'module'=>$module,'roles'=>$roles,'record_id'=>$recordId,'event'=>$event], JSON_THROW_ON_ERROR),
                'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ]], ['id'], ['id']);

            // Push is optional and must never run for a rolled-back publication.
            if (config('my_ravion_push.enabled')) {
                $clientId = (int) $client->getKey();
                DB::afterCommit(static function () use ($id, $clientId): void {
                    try {
                        app(ClientPushDelivery::class)->enqueue($id, $clientId);
                    } catch (\Throwable) {
                        // The publication and in-app notification are already committed.
                        // Avoid logging credentials, device tokens or exception payloads.
                        try {
                            Log::warning('My Ravion push enqueue failed.', ['notification_id' => $id]);
                        } catch (\Throwable) {
                            // Logging failure must not affect the publication response.
                        }
                    }
                });
            }
        }
    }

    public function visible(ClientUser $client)
    {
        $query = $client->notifications()->where('type', ClientProjectNotification::class)
            ->whereIn('data->module', array_keys(self::TITLES));
        if ($client->status !== 'Active' || $client->deactivated_at !== null) {
            return $query->whereRaw('1 = 0');
        }

        $record = "CAST(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.record_id')) AS UNSIGNED)";
        $project = "CAST(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.project_id')) AS UNSIGNED)";
        $query->where(function ($q) use ($record, $project, $client) {
            $q->whereNull('data->record_id'); // legacy generic alerts
            $checks = [
                'work-progress' => DB::table('client_work_progress_snapshots as s')->whereRaw("s.id = $record AND s.project_id = $project")->where('s.status','published')->whereNotNull('s.published_at'),
                'payments' => DB::table('client_payment_publications as s')->join('client_payment_contracts as c','c.id','=','s.contract_id')->whereRaw("s.id = $record AND c.project_id = $project")->where('s.status','published')->whereNotNull('s.published_at'),
                'quality' => DB::table('client_quality_test_results as s')->join('client_quality_project_tests as t','t.id','=','s.project_test_id')->whereRaw("s.id = $record AND t.project_id = $project")->where('s.status','Approved')->whereNotNull('s.published_at')->whereNull('s.withdrawn_at'),
                'drawings' => DB::table('client_drawing_publications as s')->join('client_drawings as d','d.id','=','s.drawing_id')->whereRaw("s.id = $record AND d.project_id = $project")->whereColumn('s.active_drawing_id','d.id')->whereNull('d.archived_at'),
                'documents' => DB::table('client_vault_document_versions as s')->join('client_vault_documents as d','d.id','=','s.document_id')->whereRaw("s.id = $record AND d.project_id = $project")->whereColumn('d.published_version_id','s.id')->where('d.status','Published')->where('s.status','Published')->whereNotNull('s.published_at')->whereNull('d.withdrawn_at'),
                'decisions' => DB::table('client_decisions as s')->whereRaw("s.id = $record AND s.project_id = $project")->whereIn('s.status',['Published','Responded','Acknowledged','Closed'])->whereNotNull('s.published_at')->whereNull('s.withdrawn_at'),
                'support' => DB::table('client_support_tickets as s')->whereRaw("s.id = $record AND s.project_id = $project")->where('s.client_user_id',$client->id),
            ];
            foreach ($checks as $module => $check) {
                if ($module === 'documents') {
                    $check->where(function ($v) use ($client) {
                        $v->where('d.visibility_role','All');
                        foreach ($this->access->grants($client)->get(['project_id','role']) as $grant) {
                            $v->orWhere(fn ($b) => $b->where('d.project_id',$grant->project_id)->whereIn('d.visibility_role', $grant->role === 'Owner/Decision Maker' ? ['Owner','Owner/Decision Maker'] : [$grant->role]));
                        }
                    });
                }
                $q->orWhere(fn ($b) => $b->where('data->module',$module)->whereExists($check->selectRaw('1')));
            }
        });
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
