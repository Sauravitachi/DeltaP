<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Traits\Models\BelongsToCompany;

class Department extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_departments';

    protected $fillable = ['name'];
}
