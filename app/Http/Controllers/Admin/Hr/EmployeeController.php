<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Constants\Permission;
use App\Models\Company;
use App\Models\Hr\Department;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Hr\Shift;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Hr\CurrentCompany;
use App\Services\Hr\HrException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends \App\Foundation\Controller
{
    public function __construct(protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [
            permit(Permission::HR_EMPLOYEE_MANAGE),
            // Logins are shared by all companies, so only company managers can link them
            permit(Permission::COMPANY_MANAGE, only: ['import']),
        ];
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $status = $request->query('status') === 'left' ? 'left' : 'active';

        $employees = Employee::with(['department', 'designation', 'shift', 'manager', 'user'])
            ->when($status === 'left', fn ($q) => $q->whereNotNull('left_on'), fn ($q) => $q->whereNull('left_on'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%$search%")->orWhere('code', 'like', "%$search%")->orWhere('phone', 'like', "%$search%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.hr.employees', [
            'company' => CurrentCompany::get(),
            'employees' => $employees,
            'search' => $search,
            'status' => $status,
            'logins' => $this->canLink($request) ? $this->freeLogins() : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.hr.employee-form', $this->formData($request, new Employee));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $employee = $this->add($data, $data['user_id'] ?? null);
        $this->activityLogService->created('employee', $employee);
        $this->flashToast('success', "{$employee->name} added.");

        return redirect()->route('admin.hr.employees.index');
    }

    /**
     * Add existing staff logins as employees.
     */
    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'users' => ['required', 'array', 'max:200'],
            'users.*' => ['integer', 'distinct', 'exists:users,id', Rule::unique('hr_employees', 'user_id')],
            'joined_on' => ['required', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach (User::whereIn('id', $data['users'])->orderBy('name')->get() as $user) {
                $this->add([
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone_number,
                    'joined_on' => $data['joined_on'],
                ], $user->id);
            }
        });

        $count = count($data['users']);
        $this->activityLogService->created("$count employees from staff logins");
        $this->flashToast('success', "$count employees added. Check their joining dates and shifts.");

        return redirect()->route('admin.hr.employees.index');
    }

    public function edit(Request $request, Employee $employee): View
    {
        return view('admin.hr.employee-form', $this->formData($request, $employee));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);
        $data['code'] ??= $employee->code;
        $employee->fill($data);

        if ($this->canLink($request)) {
            $employee->user_id = $data['user_id'] ?? null;
        }

        $employee->save();
        $this->activityLogService->updated('employee', $employee);
        $this->flashToast('success', 'Employee updated.');

        return redirect()->route('admin.hr.employees.index');
    }

    /**
     * Mark someone as left. Their records stay, and their login is switched off.
     */
    public function leave(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'left_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$employee->joined_on, 'before_or_equal:'.now($employee->company->timezone)->toDateString()],
        ]);
        $user = $employee->user;

        if ($user?->is($request->user())) {
            throw new HrException('You cannot mark yourself as left.');
        }
        if ($user?->can(Permission::COMPANY_MANAGE->value) && ! $this->canLink($request)) {
            throw new HrException('Only a company manager can do this for another company manager.');
        }

        DB::transaction(function () use ($employee, $user, $data): void {
            $employee->left_on = $data['left_on'];
            $employee->save();
            $employee->leaves()->where('status', 'pending')->update(['status' => 'cancelled']);
            $user?->update(['status' => false]);
        });

        $this->activityLogService->updated('employee: marked as left', $employee);
        $this->flashToast('success', "{$employee->name} is marked as left".($user ? ' and can no longer sign in.' : '.'));

        return redirect()->route('admin.hr.employees.index');
    }

    public function rejoin(Employee $employee): RedirectResponse
    {
        $employee->left_on = null;
        $employee->save();
        $this->activityLogService->updated('employee: rejoined', $employee);
        $this->flashToast('success', "{$employee->name} is active again.".($employee->user ? ' Switch their login back on from the Users page.' : ''));

        return redirect()->route('admin.hr.employees.index');
    }

    private function add(array $data, ?int $userId): Employee
    {
        return DB::transaction(function () use ($data, $userId): Employee {
            // Lock the company so two people added together cannot get the same code
            Company::lockForUpdate()->find(CurrentCompany::id());

            $employee = new Employee($data);
            $employee->code = $data['code'] ?? $this->nextCode();
            $employee->user_id = $userId;
            $employee->save();

            return $employee;
        });
    }

    private function nextCode(): string
    {
        $number = Employee::count();

        do {
            $code = sprintf('EMP%04d', ++$number);
        } while (Employee::where('code', $code)->exists());

        return $code;
    }

    private function canLink(Request $request): bool
    {
        return $request->user()->can(Permission::COMPANY_MANAGE->value);
    }

    private function freeLogins(?Employee $employee = null)
    {
        $linked = Employee::withoutGlobalScope('company')->whereNotNull('user_id')
            ->when($employee?->user_id, fn ($q, $id) => $q->where('user_id', '!=', $id))
            ->select('user_id');

        return User::whereNotIn('id', $linked)->orderBy('name')->get(['id', 'name', 'username']);
    }

    private function formData(Request $request, Employee $employee): array
    {
        return [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'designations' => Designation::orderBy('name')->pluck('name', 'id'),
            'shifts' => Shift::orderBy('name')->pluck('name', 'id'),
            'managers' => Employee::whereNull('left_on')->whereKeyNot($employee->id ?? 0)->orderBy('name')->pluck('name', 'id'),
            'logins' => $this->canLink($request) ? $this->freeLogins($employee)->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->username})"]) : null,
        ];
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $companyId = CurrentCompany::id();
        $own = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->where('company_id', $companyId)];

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('hr_employees')->where('company_id', $companyId)->ignore($employee)],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => $own('hr_departments'),
            'designation_id' => $own('hr_designations'),
            'shift_id' => $own('hr_shifts'),
            'manager_id' => [...$own('hr_employees'), Rule::notIn([$employee?->id])],
            'joined_on' => ['required', 'date_format:Y-m-d', ...($employee?->left_on ? ['before_or_equal:'.$employee->left_on] : [])],
        ];

        if ($this->canLink($request)) {
            $rules['user_id'] = ['nullable', 'integer', 'exists:users,id', Rule::unique('hr_employees', 'user_id')->ignore($employee)];
        }

        return $request->validate($rules, ['user_id.unique' => 'This login already belongs to another employee.']);
    }
}
