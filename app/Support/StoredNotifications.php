<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saves a notification shown in the panel for many people with one query.
 * Only for notifications that use the "database" channel and nothing else.
 */
class StoredNotifications
{
    /** @param  Collection<int, User>  $users */
    public static function send(Collection $users, Notification $notification): void
    {
        $now = now();

        $users->map(fn (User $user): array => [
            'id' => (string) Str::uuid(),
            'type' => $notification::class,
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode($notification->toArray($user), JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ])->chunk(100)->each(fn (Collection $rows) => DB::table('notifications')->insert($rows->values()->all()));
    }
}
