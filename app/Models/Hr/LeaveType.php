<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Traits\Models\BelongsToCompany;

class LeaveType extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_leave_types';

    protected $fillable = ['name', 'days_per_year', 'is_paid'];

    protected $casts = ['days_per_year' => 'float', 'is_paid' => 'boolean'];
}
