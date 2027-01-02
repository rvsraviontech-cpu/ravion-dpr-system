<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Bell alert for the CEO: Accounts asks for a payment to be approved soon. */
class UrgentPaymentNotification extends Notification
{
    public function __construct(private string $title, private string $detail, private int $billId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'detail' => $this->detail, 'bill_id' => $this->billId];
    }
}
