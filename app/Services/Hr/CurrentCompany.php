<?php

namespace App\Services\Hr;

use App\Models\Company;
use App\Models\Hr\Employee;
use App\Models\User;

/**
 * The single company all HR records belong to. It is internal: users never see or choose it,
 * and it is created the first time it is needed.
 */
class CurrentCompany
{
    public static function id(): ?int
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        $key = "hr_company:{$user->id}";
        $attributes = request()->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, self::resolve($user));
        }

        return $attributes->get($key);
    }

    public static function get(): ?Company
    {
        return Company::find(self::id() ?? 0);
    }

    /**
     * Work in the given company for the rest of this request.
     */
    public static function use(int $companyId): void
    {
        request()->attributes->set('hr_company:'.auth()->id(), $companyId);
    }

    /**
     * The signed-in user's own employee record.
     */
    public static function employeeOf(User $user): ?Employee
    {
        return Employee::withoutGlobalScope('company')->where('user_id', $user->id)->whereNull('left_on')->first();
    }

    private static function resolve(User $user): int
    {
        return self::employeeOf($user)?->company_id
            ?? Company::min('id')
            ?? Company::firstOrCreate(['name' => 'Main'])->id;
    }
}
