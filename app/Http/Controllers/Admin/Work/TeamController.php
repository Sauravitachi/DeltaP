<?php

namespace App\Http\Controllers\Admin\Work;

use App\Constants\Permission;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Work\ChecklistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Everyone's checklists: who ticked everything, and what is still pending.
 */
class TeamController extends \App\Foundation\Controller
{
    public const STATUSES = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'done' => 'All done', 'none' => 'No checklist'];

    public function __construct(protected ChecklistService $service, protected ActivityLogService $activityLogService) {}

    public static function middleware(): array
    {
        return [permit(Permission::CHECKLIST_MANAGE)];
    }

    public function index(Request $request): View
    {
        $today = $this->service->today();
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', "before_or_equal:$today"],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'user' => ['nullable', 'integer'],
        ]);
        $date = $filters['date'] ?? $today;
        $status = $filters['status'] ?? null;

        $everyone = $this->service->people();
        $days = $this->service->days($everyone->pluck('id')->all(), $date, 14);
        $everyone->each(function (User $user) use ($days, $date): void {
            $user->day = $days[$user->id][$date];
            $user->day_status = ChecklistService::status($user->day);
        });

        $people = $status ? $everyone->where('day_status', $status)->values() : $everyone;
        $person = $people->firstWhere('id', $filters['user'] ?? null) ?? $people->first();

        return view('admin.work.team', [
            'today' => $today,
            'date' => $date,
            'status' => $status,
            'everyone' => $everyone,
            'people' => $people,
            'person' => $person,
            'personDays' => $person ? $days[$person->id] : [],
            'items' => $person ? $this->service->items($person, $date) : collect(),
            'tasks' => $person ? $this->service->tasks($person, $date) : collect(),
            'done' => $everyone->sum('day.done'),
            'total' => $everyone->sum('day.total'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:daily,task'],
            'user_ids' => ['required', 'array'],
            'user_ids.*' => ['integer', 'distinct'],
            'titles' => ['required', 'string', 'max:5000'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['user_ids.required' => 'Choose at least one person.', 'titles.required' => 'Write what needs to be done.']);

        $titles = collect(preg_split('/\R/u', $data['titles']))->map(fn (string $line) => trim($line))->filter()->unique()->values();

        if ($titles->count() > 30 || $titles->contains(fn (string $title) => Str::length($title) > 200)) {
            throw ValidationException::withMessages(['titles' => 'Write up to 30 lines, each up to 200 characters.']);
        }

        $users = User::whereIn('id', $data['user_ids'])->where('status', true)->orderBy('name')->get();

        if ($users->count() !== count($data['user_ids'])) {
            throw ValidationException::withMessages(['user_ids' => 'Choose people with an active account.']);
        }

        $this->service->assign($request->user(), $users, $data['kind'], $titles->all(), $data['due_on'] ?? null);
        $this->activityLogService->created(($data['kind'] === 'daily' ? 'daily checklist work' : 'tasks').' for '.Str::limit($users->pluck('name')->join(', '), 150));
        $this->flashToast('success', 'Work assigned.');

        return redirect()->route('admin.team.index', ['user' => $users->first()->id]);
    }
}
