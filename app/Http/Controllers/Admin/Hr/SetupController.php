<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Constants\Permission;
use App\Models\Hr\Department;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use App\Models\Hr\Leave;
use App\Models\Hr\LeaveType;
use App\Models\Hr\Shift;
use App\Services\ActivityLogService;
use App\Services\Hr\CurrentCompany;
use App\Services\Hr\HrException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The company's own lists: departments, designations, shifts, leave types and holidays.
 */
class SetupController extends \App\Foundation\Controller
{
    /** model, singular name, and the [model, column] that uses it */
    public const TYPES = [
        'departments' => [Department::class, 'department', [Employee::class, 'department_id']],
        'designations' => [Designation::class, 'designation', [Employee::class, 'designation_id']],
        'shifts' => [Shift::class, 'shift', [Employee::class, 'shift_id']],
        'leave-types' => [LeaveType::class, 'leave type', [Leave::class, 'leave_type_id']],
        'holidays' => [Holiday::class, 'holiday', null],
    ];

    public function __construct(protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit(Permission::HR_SETUP_MANAGE)];
    }

    public function index(): View
    {
        return view('admin.hr.setup', [
            'company' => CurrentCompany::get(),
            'lists' => collect(self::TYPES)->map(fn (array $type, string $key) => $type[0]::orderBy($key === 'holidays' ? 'date' : 'name')->get()),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        [$model, $label] = self::TYPES[$type];
        $record = $model::create($this->validated($request, $type));
        $this->activityLogService->created($label, $record);
        $this->flashToast('success', ucfirst($label).' added.');

        return redirect()->to(route('admin.hr.setup.index')."#$type");
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        [$model, $label] = self::TYPES[$type];
        $record = $model::findOrFail($id);
        $record->update($this->validated($request, $type, $id));
        $this->activityLogService->updated($label, $record);
        $this->flashToast('success', ucfirst($label).' updated.');

        return redirect()->to(route('admin.hr.setup.index')."#$type");
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        [$model, $label, $usedBy] = self::TYPES[$type];
        $record = $model::findOrFail($id);

        if ($usedBy && $usedBy[0]::where($usedBy[1], $id)->exists()) {
            throw new HrException("This $label is in use, so it cannot be deleted.");
        }

        $record->delete();
        $this->activityLogService->deleted($label, $record);
        $this->flashToast('success', ucfirst($label).' deleted.');

        return redirect()->to(route('admin.hr.setup.index')."#$type");
    }

    private function validated(Request $request, string $type, ?int $id = null): array
    {
        $unique = fn (string $column) => Rule::unique((new (self::TYPES[$type][0]))->getTable(), $column)
            ->where('company_id', CurrentCompany::id())->ignore($id);

        $rules = ['name' => ['required', 'string', 'max:100', ...($type === 'holidays' ? [] : [$unique('name')])]];

        $rules += match ($type) {
            'shifts' => [
                'starts_at' => ['required', 'date_format:H:i'],
                'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
                'grace_minutes' => ['required', 'integer', 'between:0,240'],
                'weekly_off' => ['array', 'max:6'],
                'weekly_off.*' => ['integer', 'between:0,6'],
            ],
            'leave-types' => [
                'days_per_year' => ['nullable', 'numeric', 'between:0,366', 'multiple_of:0.5'],
                'is_paid' => ['required', 'boolean'],
            ],
            'holidays' => ['date' => ['required', 'date_format:Y-m-d', $unique('date')]],
            default => [],
        };

        $data = $request->validate($rules);

        if ($type === 'shifts') {
            $data['weekly_off'] = array_map('intval', $data['weekly_off'] ?? []);
        }

        return $data;
    }
}
