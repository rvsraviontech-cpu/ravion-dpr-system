<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Services\ClientControl\ClientNotifications;
use Illuminate\Http\Request;

final class NotificationController extends Controller
{
    private function json(string $message, array $data)
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function index(Request $request, ClientNotifications $service)
    {
        $request->validate(['unread' => 'sometimes|boolean', 'page' => 'sometimes|integer|min:1']);
        $query = $service->visible($request->user('client_mobile'));
        $count = (clone $query)->whereNull('read_at')->count();
        if ($request->boolean('unread')) { $query->whereNull('read_at'); }
        $page = $query->reorder()->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        return $this->json('Notifications retrieved.', [
            'notifications' => $page->getCollection()->map(fn ($n) => [
                'id' => $n->id,
                'project_id' => (int) $n->data['project_id'],
                'module' => $n->data['module'],
                'title' => ClientNotifications::TITLES[$n->data['module']],
                'message' => 'Open the project module to view the latest available information.',
                'read_at' => $n->read_at?->toDateTimeString(),
                'created_at' => $n->created_at?->toDateTimeString(),
            ])->values(),
            'unread_count' => $count,
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function unreadCount(Request $request, ClientNotifications $service)
    {
        return $this->json('Unread count retrieved.', ['unread_count' => $service->visible($request->user('client_mobile'))->whereNull('read_at')->count()]);
    }

    public function read(Request $request, string $id, ClientNotifications $service)
    {
        $notification = $service->visible($request->user('client_mobile'))->findOrFail($id);
        $notification->markAsRead();
        return $this->json('Notification marked as read.', ['id' => $id]);
    }

    public function readAll(Request $request, ClientNotifications $service)
    {
        $count = $service->visible($request->user('client_mobile'))->whereNull('read_at')->update(['read_at' => now()]);
        return $this->json('Notifications marked as read.', ['updated_count' => $count]);
    }
}
