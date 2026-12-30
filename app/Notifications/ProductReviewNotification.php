<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Bell alert about a product, size, grade or brand added from site.
 * With a review_id it opens the approval page; without one it only informs.
 */
class ProductReviewNotification extends Notification
{
    public function __construct(
        private string $title,
        private string $detail,
        private ?int $reviewId = null
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return array_filter([
            'title' => $this->title,
            'detail' => $this->detail,
            'review_id' => $this->reviewId,
        ]);
    }
}
