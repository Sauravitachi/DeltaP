<?php

namespace App\Models\Work;

use App\Foundation\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something one person does once.
 */
class Task extends Model
{
    protected $table = 'work_tasks';

    protected $fillable = ['user_id', 'created_by', 'project_id', 'title', 'due_on', 'completed_at'];

    protected $casts = ['completed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
