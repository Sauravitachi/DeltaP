<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Traits\Models\BelongsToCompany;

class Holiday extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_holidays';

    protected $fillable = ['name', 'date'];
}
