<?php

namespace App\Notifications;

use App\Utilities\Structure;
use Illuminate\Notifications\Notification;

class WorkAssignedNotification extends Notification
{
    /** @param  array<string>  $titles */
    public function __construct(public string $kind, public array $titles, public string $by) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $more = count($this->titles) - 1;

        return Structure::notificationData(
            title: $this->kind === 'daily' ? 'Added to your daily checklist' : 'New task',
            message: "{$this->by}: {$this->titles[0]}".($more ? " and $more more" : ''),
            link: route('admin.checklist.index')
        );
    }
}
