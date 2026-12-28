<?php

namespace App\Traits\Models;

use App\Models\Company;
use App\Services\Hr\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Keeps every query and every new record inside the current company.
 * With no current company, queries return nothing and creating fails.
 */
trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $query->where($query->getModel()->qualifyColumn('company_id'), CurrentCompany::id() ?? 0);
        });

        static::creating(function ($model): void {
            $model->company_id = CurrentCompany::id() ?? throw new LogicException('No company is selected.');
        });

        static::updating(function ($model): void {
            throw_if($model->isDirty('company_id'), LogicException::class, 'A record cannot move to another company.');
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
