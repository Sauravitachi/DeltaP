<?php

namespace App\Http\Controllers\Admin\Hr;

use App\Constants\Permission;
use App\Models\Hr\Leave;
use App\Services\ActivityLogService;
use App\Services\Hr\CurrentCompany;
use App\Services\Hr\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaveController extends \App\Foundation\Controller
{
    public function __construct(protected LeaveService $service, protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit(Permission::HR_LEAVE_MANAGE)];
    }

    public function index(): View
    {
        $with = ['employee.manager', 'type', 'decider'];

        return view('admin.hr.leaves', [
            'company' => CurrentCompany::get(),
            'service' => $this->service,
            'pending' => Leave::with($with)->where('status', 'pending')->orderBy('starts_on')->get(),
            'others' => Leave::with($with)->where('status', '!=', 'pending')->latest('starts_on')->paginate(25),
        ]);
    }

    public function decide(Request $request, Leave $leave): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:255']]);
        $leave = $this->service->decide($leave, $request->user(), $data['decision'] === 'approve', $data['note'] ?? null);
        $this->activityLogService->updated("leave request to {$leave->status}", $leave);
        $this->flashToast('success', "Leave {$leave->status}.");

        return back();
    }

    public function cancel(Request $request, Leave $leave): RedirectResponse
    {
        $this->service->cancel($leave, $request->user());
        $this->activityLogService->updated('leave request to cancelled', $leave);
        $this->flashToast('success', 'Leave cancelled.');

        return back();
    }
}
