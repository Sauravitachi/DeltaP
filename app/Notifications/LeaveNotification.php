<?php

namespace App\Notifications;

use App\Models\Hr\Leave;
use App\Utilities\Structure;
use Illuminate\Notifications\Notification;

class LeaveNotification extends Notification
{
    public function __construct(public Leave $leave) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $isRequest = $this->leave->status === 'pending';
        $isTeam = $this->leave->employee->manager?->user_id === $notifiable->id;

        return Structure::notificationData(
            title: $isRequest ? 'Leave request' : "Leave {$this->leave->status}",
            message: ($isRequest ? "{$this->leave->employee->name}: " : '')."{$this->leave->type->name}, {$this->leave->period()}",
            link: $isRequest && ! $isTeam ? route('admin.hr.leaves.index') : route('admin.hr.my.index')
        );
    }
}
