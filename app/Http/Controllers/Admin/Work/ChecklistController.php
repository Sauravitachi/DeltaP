<?php

namespace App\Http\Controllers\Admin\Work;

use App\Constants\Permission;
use App\Models\User;
use App\Models\Work\ChecklistItem;
use App\Models\Work\Task;
use App\Services\ActivityLogService;
use App\Services\Work\ChecklistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Everyone's own checklist and tasks. No permission is needed.
 */
class ChecklistController extends \App\Foundation\Controller
{
    public function __construct(protected ChecklistService $service, protected ActivityLogService $activityLogService) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $today = $this->service->today();

        return view('admin.work.checklist', [
            'items' => $this->service->items($user, $today),
            'tasks' => $this->service->tasks($user, $today),
            'days' => $this->service->days([$user->id], $today, 7)[$user->id],
            'today' => $today,
            // Only managers can give work to other people
            'people' => $user->can(Permission::CHECKLIST_MANAGE->value) ? $this->service->people()->reject(fn (User $person) => $person->is($user)) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:daily,task'],
            'title' => ['required', 'string', 'max:200'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'for' => ['nullable', 'string', 'regex:/^(all|\d+)$/'],
        ]);
        $user = $request->user();
        $for = $data['for'] ?? (string) $user->id;
        $users = User::where('status', true)->when($for !== 'all', fn ($q) => $q->whereKey($for))->get();

        if ($users->isEmpty()) {
            throw ValidationException::withMessages(['for' => 'Choose someone with an active account.']);
        }

        // Refuses anyone who may not give work to these people
        $this->service->assign($user, $users, $data['kind'], [trim($data['title'])], $data['due_on'] ?? null);

        if ($for !== (string) $user->id) {
            $name = $for === 'all' ? 'everyone' : $users->first()->name;
            $this->activityLogService->created(($data['kind'] === 'daily' ? 'daily checklist work' : 'task')." for $name");
            $this->flashToast('success', "Added for $name.");
        }

        return redirect()->route('admin.checklist.index');
    }

    public function tickItem(Request $request, ChecklistItem $item): RedirectResponse
    {
        abort_unless($item->user_id === $request->user()->id, 404);
        $this->service->tickItem($item, $request->boolean('done'));

        return back();
    }

    public function tickTask(Request $request, Task $task): RedirectResponse
    {
        abort_unless($task->user_id === $request->user()->id, 404);
        $this->service->tickTask($task, $request->boolean('done'));

        return back();
    }

    public function destroyItem(Request $request, ChecklistItem $item): RedirectResponse
    {
        $this->authorizeRemoval($request, $item);
        $this->service->end($item);

        return back();
    }

    public function destroyTask(Request $request, Task $task): RedirectResponse
    {
        $this->authorizeRemoval($request, $task);
        $task->delete();

        return back();
    }

    /** People can remove what they added for themselves. Work given by someone else stays until a manager removes it. */
    private function authorizeRemoval(Request $request, ChecklistItem|Task $work): void
    {
        $user = $request->user();
        $isOwn = $work->user_id === $user->id && $work->created_by === $user->id;
        abort_unless($isOwn || $user->can(Permission::CHECKLIST_MANAGE->value), 403);
    }
}
