<?php

namespace App\Services\Work;

use App\Models\User;
use App\Models\Work\Deal;

class DealService
{
    /**
     * @return array{weighted: float, open: int, open_value: float, won_count: int, won_value: float, win_rate: ?int}
     */
    public function stats(User $user): array
    {
        $open = Deal::visibleTo($user)->whereNotIn('stage', Deal::CLOSED)->get(['value', 'probability']);
        $wonThisMonth = Deal::visibleTo($user)->where('stage', 'won')->where('closed_at', '>=', now()->startOfMonth())->pluck('value');
        $closed = Deal::visibleTo($user)->whereIn('stage', Deal::CLOSED)->pluck('stage')->countBy();

        return [
            'weighted' => $open->sum(fn (Deal $deal) => $deal->value * $deal->probability / 100),
            'open' => $open->count(),
            'open_value' => (float) $open->sum('value'),
            'won_count' => $wonThisMonth->count(),
            'won_value' => (float) $wonThisMonth->sum(),
            'win_rate' => $closed->sum() ? (int) round($closed->get('won', 0) / $closed->sum() * 100) : null,
        ];
    }
}
