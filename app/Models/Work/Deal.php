<?php

namespace App\Models\Work;

use App\Constants\Permission;
use App\Foundation\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deal extends Model
{
    /** In board order. Lost deals are not on the board. */
    public const STAGES = ['lead' => 'Lead', 'qualified' => 'Qualified', 'proposal' => 'Proposal', 'meeting' => 'Meeting', 'won' => 'Won', 'lost' => 'Lost'];

    public const CLOSED = ['won', 'lost'];

    protected $table = 'work_deals';

    protected $fillable = ['client_id', 'owner_id', 'title', 'contact', 'service', 'value', 'probability', 'stage', 'follow_up_on'];

    protected $casts = ['value' => 'float', 'probability' => 'integer', 'closed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (Deal $deal): void {
            if ($deal->isDirty('stage')) {
                $deal->closed_at = in_array($deal->stage, self::CLOSED, true) ? now() : null;
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can(Permission::DEAL_MANAGE->value)) {
            $query->where('owner_id', $user->id);
        }
    }
}
