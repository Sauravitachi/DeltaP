<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Constants\Permission;
use App\Models\Company;
use App\Services\ActivityLogService;
use App\Services\Hr\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CompanyController extends \App\Foundation\Controller
{
    public function __construct(protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit(Permission::COMPANY_MANAGE)];
    }

    public function index(): View
    {
        return view('admin.hr.companies', [
            'companies' => Company::orderBy('name')->get(),
            'currentId' => CurrentCompany::id(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = Company::create($this->validated($request));
        $request->session()->put(CurrentCompany::SESSION_KEY, $company->id);
        $this->activityLogService->created('company', $company);
        $this->flashToast('success', "{$company->name} added. Now set up its shifts and leave types.");

        return redirect()->route('admin.hr.setup.index');
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $company->update($this->validated($request, $company));
        $this->activityLogService->updated('company', $company);
        $this->flashToast('success', 'Company updated.');

        return back();
    }

    public function switch(Request $request, Company $company): RedirectResponse
    {
        $request->session()->put(CurrentCompany::SESSION_KEY, $company->id);
        $this->flashToast('success', "You are now working in {$company->name}.");

        return redirect()->route('admin.hr.employees.index');
    }

    private function validated(Request $request, ?Company $company = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('companies')->ignore($company)],
            'timezone' => ['required', 'timezone:all'],
        ]);
    }
}
