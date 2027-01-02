<?php

namespace App\Models\Work;

use App\Foundation\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something one person does every working day.
 */
class ChecklistItem extends Model
{
    protected $table = 'work_checklist_items';

    protected $fillable = ['user_id', 'created_by', 'title', 'starts_on', 'ended_on'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ticks(): HasMany
    {
        return $this->hasMany(ChecklistTick::class);
    }

    public function scopeBetween(Builder $query, string $from, string $to): void
    {
        $query->where('starts_on', '<=', $to)->where(fn ($q) => $q->whereNull('ended_on')->orWhere('ended_on', '>', $from));
    }

    public function isOn(string $date): bool
    {
        return $this->starts_on <= $date && ($this->ended_on === null || $this->ended_on > $date);
    }
}
