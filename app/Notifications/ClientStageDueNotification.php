<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Bell alert for Accounts: a client's stage is complete, so its amount can be asked for. */
class ClientStageDueNotification extends Notification
{
    public function __construct(private string $title, private string $detail, private int $projectId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'detail' => $this->detail, 'project_id' => $this->projectId];
    }
}
