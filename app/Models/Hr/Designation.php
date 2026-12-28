<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Traits\Models\BelongsToCompany;

class Designation extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_designations';

    protected $fillable = ['name'];
}
