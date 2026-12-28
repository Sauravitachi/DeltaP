<?php

namespace App\Services\Hr;

use App\Constants\Permission;
use App\Models\Company;
use App\Models\Hr\Employee;
use App\Models\User;

/**
 * Which company the signed-in user is working in.
 * Company managers can switch; everyone else is fixed to the company that employs them.
 */
class CurrentCompany
{
    public const SESSION_KEY = 'hr_company_id';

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
     * The signed-in user's own employee record, whichever company is selected.
     */
    public static function employeeOf(User $user): ?Employee
    {
        return Employee::withoutGlobalScope('company')->where('user_id', $user->id)->whereNull('left_on')->first();
    }

    private static function resolve(User $user): ?int
    {
        $ownCompany = self::employeeOf($user)?->company_id;

        if (! $user->can(Permission::COMPANY_MANAGE->value)) {
            return $ownCompany;
        }

        $selected = request()->hasSession() ? request()->session()->get(self::SESSION_KEY) : null;

        if ($selected && Company::whereKey($selected)->exists()) {
            return (int) $selected;
        }

        return $ownCompany ?? Company::min('id');
    }
}
