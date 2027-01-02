<?php

namespace App\Models\Work;

use App\Foundation\Model;

class ChecklistTick extends Model
{
    public $timestamps = false;

    protected $table = 'work_checklist_ticks';

    protected $fillable = ['checklist_item_id', 'date', 'ticked_at'];

    protected $casts = ['ticked_at' => 'datetime'];
}
