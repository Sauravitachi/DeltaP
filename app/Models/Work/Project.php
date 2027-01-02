<?php

namespace App\Models\Work;

use App\Foundation\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A project is complete only when the work is delivered and the full payment is in.
 */
class Project extends Model
{
    public const STATES = ['active' => 'In progress', 'due' => 'Delivered, payment due', 'completed' => 'Completed', 'archived' => 'Archived'];

    protected $table = 'work_projects';

    protected $fillable = ['client_id', 'owner_id', 'name', 'value', 'paid', 'due_on', 'delivered_at', 'archived_at'];

    protected $casts = ['value' => 'float', 'paid' => 'float', 'delivered_at' => 'datetime', 'archived_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function scopeInState(Builder $query, string $state): void
    {
        match ($state) {
            'active' => $query->whereNull('archived_at')->whereNull('delivered_at'),
            'due' => $query->whereNull('archived_at')->whereNotNull('delivered_at')->whereColumn('paid', '<', 'value'),
            'completed' => $query->whereNull('archived_at')->whereNotNull('delivered_at')->whereColumn('paid', '>=', 'value'),
            'archived' => $query->whereNotNull('archived_at'),
            default => $query->whereNull('archived_at'),
        };
    }

    public function state(): string
    {
        return match (true) {
            $this->archived_at !== null => 'archived',
            $this->delivered_at === null => 'active',
            $this->paid < $this->value => 'due',
            default => 'completed',
        };
    }
}
