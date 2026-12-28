<?php

namespace App\Models\Hr;

use App\Foundation\Model;
use App\Traits\Models\BelongsToCompany;
use Carbon\CarbonImmutable;

class Shift extends Model
{
    use BelongsToCompany;

    protected $table = 'hr_shifts';

    protected $fillable = ['name', 'starts_at', 'ends_at', 'grace_minutes', 'weekly_off'];

    protected $casts = ['weekly_off' => 'array', 'grace_minutes' => 'integer'];

    public function isOvernight(): bool
    {
        return substr($this->ends_at, 0, 5) <= substr($this->starts_at, 0, 5);
    }

    public function startOn(string $date, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse("$date {$this->starts_at}", $timezone);
    }

    public function lengthInMinutes(): int
    {
        $start = CarbonImmutable::parse("2000-01-01 {$this->starts_at}");
        $end = CarbonImmutable::parse("2000-01-01 {$this->ends_at}");

        return (int) $start->diffInMinutes($this->isOvernight() ? $end->addDay() : $end);
    }
}
