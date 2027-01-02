<?php

namespace App\Http\Controllers\Admin\Work;

use App\Constants\Permission;
use App\Models\User;
use App\Models\Work\Client;
use App\Models\Work\Project;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends \App\Foundation\Controller
{
    public const TABS = ['active' => 'Active', 'due' => 'Delivered, payment due', 'completed' => 'Completed', 'all' => 'All', 'archived' => 'Archived'];

    public function __construct(protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit(Permission::PROJECT_MANAGE)];
    }

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'active';
        $view = $request->query('view') === 'list' ? 'list' : 'client';
        $search = trim((string) $request->query('search'));
        $owner = (int) $request->query('owner') ?: null;

        $projects = Project::inState($tab)->with(['client', 'owner'])
            ->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->whereNotNull('completed_at')])
            ->when($owner, fn ($q) => $q->where('owner_id', $owner))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%$search%")->orWhereHas('client', fn ($q) => $q->where('name', 'like', "%$search%"))))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.work.projects', [
            'projects' => $projects,
            'tab' => $tab,
            'view' => $view,
            'search' => $search,
            'owner' => $owner,
            'counts' => collect(self::TABS)->map(fn (string $label, string $state) => Project::inState($state)->count()),
            'booked' => (float) Project::inState('all')->sum('value'),
            'users' => User::where('status', true)->orderBy('name')->pluck('name', 'id'),
            'clients' => Client::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $project = Project::create($this->validated($request));
        $this->activityLogService->created("project {$project->name}", $project);
        $this->flashToast('success', 'Project added.');

        return back();
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $project->update($this->validated($request, $project));
        $this->activityLogService->updated("project {$project->name}", $project);
        $this->flashToast('success', 'Project saved.');

        return back();
    }

    public function state(Request $request, Project $project): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'in:deliver,reopen,archive,restore']])['action'];
        $project->update(match ($action) {
            'deliver' => ['delivered_at' => $project->delivered_at ?? now()],
            'reopen' => ['delivered_at' => null],
            'archive' => ['archived_at' => $project->archived_at ?? now()],
            'restore' => ['archived_at' => null],
        });
        $this->activityLogService->updated("project {$project->name} ($action)", $project);

        return back();
    }

    public function destroy(Project $project): RedirectResponse
    {
        $project->delete();
        $this->activityLogService->deleted("project {$project->name}", $project);
        $this->flashToast('success', 'Project deleted.');

        return back();
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        // An inactive client stays on its own projects, but cannot get new ones
        $client = Rule::exists('work_clients', 'id')->where(fn ($q) => $q->where(fn ($q) => $q
            ->where('is_active', true)->orWhere('id', $project?->client_id)));

        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'client_id' => ['required', 'integer', $client],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'value' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'paid' => ['required', 'numeric', 'min:0', 'lte:value'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['paid.lte' => 'The amount received cannot be more than the project value.']);
    }
}
