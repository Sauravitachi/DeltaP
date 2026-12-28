<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Traits\Models\BelongsToCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_attendances';

    protected $fillable = ['employee_id', 'date', 'status', 'checked_in_at', 'checked_out_at', 'late_minutes', 'worked_minutes', 'note', 'marked_by'];

    protected $casts = ['checked_in_at' => 'immutable_datetime', 'checked_out_at' => 'immutable_datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
