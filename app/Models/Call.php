<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Call extends Model
{
    use HasUuids;

    public const OVER = ['ended', 'missed', 'declined', 'cancelled'];

    protected $fillable = [
        'kind',
        'type',
        'status',
        'title',
        'host_id',
        'client_id',
        'scheduled_at',
        'duration_minutes',
        'started_at',
        'ended_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id')
            ->withDefault(fn (User $user, Call $call) => $user->forceFill(['name' => $call->host_name ?? 'Deleted user']));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Work\Client::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(CallParticipant::class);
    }

    public function signals(): HasMany
    {
        return $this->hasMany(CallSignal::class);
    }

    public function isMeeting(): bool
    {
        return $this->kind === 'meeting';
    }

    public function isOver(): bool
    {
        return in_array($this->status, self::OVER) || ($this->isMeeting() && now()->gt($this->closesAt()));
    }

    public function opensAt(): Carbon
    {
        return $this->scheduled_at->copy()->subMinutes(config('calls.join_early_minutes'));
    }

    public function closesAt(): Carbon
    {
        return $this->scheduled_at->copy()->addMinutes($this->duration_minutes + config('calls.join_late_minutes'));
    }
}
