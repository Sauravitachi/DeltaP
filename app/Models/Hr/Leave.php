<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Models\User;
use App\Traits\Models\BelongsToCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Leave extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_leaves';

    protected $fillable = ['employee_id', 'leave_type_id', 'starts_on', 'ends_on', 'is_half_day', 'days', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected $casts = ['is_half_day' => 'boolean', 'days' => 'float', 'decided_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function period(): string
    {
        $format = fn (string $date): string => date('d M Y', strtotime($date));

        return $this->starts_on === $this->ends_on
            ? $format($this->starts_on).($this->is_half_day ? ' (half day)' : '')
            : $format($this->starts_on).' to '.$format($this->ends_on);
    }
}
