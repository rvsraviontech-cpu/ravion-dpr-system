@extends('layouts.app')
@section('content')
<div class="p-4 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">Notifications</h1>
        <form method="POST" action="{{ route('erp.notifications.read-all') }}">
            @csrf
            <button class="border rounded px-3 py-2 bg-white">Mark all as read</button>
        </form>
    </div>
    @forelse($notifications as $notification)
        <div class="bg-white border rounded-lg p-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="font-semibold">{{ $notification->data['title'] ?? 'Notification' }}</div>
                <div class="text-sm text-gray-600">@if($about = $notification->data['ticket_number'] ?? $notification->data['detail'] ?? null){{ $about }} · @endif{{ $notification->created_at->format('d M Y H:i') }}</div>
                @if(!$notification->read_at)
                    <span class="text-xs font-semibold text-blue-700">Unread</span>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if($notification->type === \App\Notifications\SupportTicketNotification::class)
                    <form method="POST" action="{{ route('erp.notifications.open', $notification->id) }}">
                        @csrf
                        <button class="rounded px-3 py-2 text-white" style="background:#0f766e">Open ticket</button>
                    </form>
                @endif
                @if($notification->type === \App\Notifications\ProductReviewNotification::class && isset($notification->data['review_id']) && auth()->user()->hasPermission('material_types.approve'))
                    <form method="POST" action="{{ route('erp.notifications.open', $notification->id) }}">
                        @csrf
                        <button class="btn btn-primary">Check product</button>
                    </form>
                @endif
                @if($notification->type === \App\Notifications\ClientStageDueNotification::class && auth()->user()->hasPermission('client_collections.view'))
                    <form method="POST" action="{{ route('erp.notifications.open', $notification->id) }}">
                        @csrf
                        <button class="btn btn-primary">Open the project</button>
                    </form>
                @endif
                @if($notification->type === \App\Notifications\UrgentPaymentNotification::class && auth()->user()->hasPermission('accounts.view'))
                    <form method="POST" action="{{ route('erp.notifications.open', $notification->id) }}">
                        @csrf
                        <button class="btn btn-primary">Open the bill</button>
                    </form>
                @endif
                @if(!$notification->read_at)
                    <form method="POST" action="{{ route('erp.notifications.read', $notification->id) }}">
                        @csrf
                        <button class="border rounded px-3 py-2">Mark as read</button>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="bg-white border rounded-lg p-6">No notifications yet.</div>
    @endforelse
    {{ $notifications->links() }}
</div>
@endsection
