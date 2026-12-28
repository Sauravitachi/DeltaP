<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Models\Hr\Employee;
use App\Models\Hr\Leave;
use App\Models\Hr\LeaveType;
use App\Services\Hr\AttendanceService;
use App\Services\Hr\CurrentCompany;
use App\Services\Hr\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Every employee's own attendance and leave, and their team's leave requests.
 * No permission is needed, but the login must be linked to an employee.
 */
class MyHrController extends \App\Foundation\Controller
{
    public function __construct(protected AttendanceService $attendance, protected LeaveService $leaves) {}

    public function index(Request $request): View
    {
        $employee = CurrentCompany::employeeOf($request->user());

        if (! $employee) {
            return view('admin.hr.my', ['employee' => null]);
        }

        CurrentCompany::use($employee->company_id);
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $today = $this->attendance->today($employee);
        $month = $request->query('month') ?: substr($today, 0, 7);
        $year = (int) substr($today, 0, 4);

        return view('admin.hr.my', [
            'employee' => $employee->load(['company', 'shift', 'manager']),
            'today' => $today,
            'month' => $month,
            'open' => $this->attendance->open($employee),
            'todayRecord' => $employee->attendances()->where('date', $today)->first(),
            'row' => $this->attendance->register(Employee::whereKey($employee->id)->get(), $month)->first(),
            'types' => LeaveType::orderBy('name')->get()->each(fn (LeaveType $type) => $type->remaining = $this->leaves->remaining($employee, $type, $year)),
            'requests' => $employee->leaves()->with('type')->latest('starts_on')->limit(20)->get(),
            'team' => Leave::with(['employee', 'type'])->where('status', 'pending')
                ->whereHas('employee', fn ($q) => $q->where('manager_id', $employee->id))->orderBy('starts_on')->get(),
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $this->attendance->checkIn($this->employee($request));

        return $this->done('You are checked in.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $this->attendance->checkOut($this->employee($request));

        return $this->done('You are checked out.');
    }

    public function applyLeave(Request $request): RedirectResponse
    {
        $employee = $this->employee($request);
        $data = $request->validate([
            'leave_type_id' => ['required', 'integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_half_day' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $this->leaves->apply($employee, $data);

        return $this->done('Leave request sent.');
    }

    public function cancelLeave(Request $request, int $id): RedirectResponse
    {
        $leave = $this->employee($request)->leaves()->findOrFail($id);
        $this->leaves->cancel($leave, $request->user());

        return $this->done('Leave cancelled.');
    }

    public function decideLeave(Request $request, int $id): RedirectResponse
    {
        $employee = $this->employee($request);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:255']]);
        $leave = Leave::whereHas('employee', fn ($q) => $q->where('manager_id', $employee->id))->findOrFail($id);
        $leave = $this->leaves->decide($leave, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);

        return $this->done("Leave {$leave->status}.");
    }

    private function employee(Request $request): Employee
    {
        $employee = CurrentCompany::employeeOf($request->user());
        abort_unless($employee, 403, 'Your login is not linked to an employee record. Ask HR to add you.');
        CurrentCompany::use($employee->company_id);

        return $employee;
    }

    private function done(string $message): RedirectResponse
    {
        $this->flashToast('success', $message);

        return redirect()->route('admin.hr.my.index');
    }
}
