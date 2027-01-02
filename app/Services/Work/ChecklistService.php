<?php

namespace App\Services\Work;

use App\Constants\Permission;
use App\Models\Hr\Employee;
use App\Models\User;
use App\Models\Work\ChecklistItem;
use App\Models\Work\Task;
use App\Notifications\WorkAssignedNotification;
use App\Support\StoredNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChecklistService
{
    public const RESET_HOUR = 6;

    /**
     * The working day. It changes at 6 AM, so a late shift still ticks the day it started on.
     */
    public function today(): string
    {
        return now()->subHours(self::RESET_HOUR)->toDateString();
    }

    /** @return Collection<int, User> everyone with an active login, with their job title */
    public function people(): Collection
    {
        $users = User::where('status', true)->orderBy('name')->get(['id', 'name']);
        $titles = Employee::withoutGlobalScope('company')->whereNull('left_on')->whereIn('user_id', $users->pluck('id'))
            ->with(['designation' => fn ($q) => $q->withoutGlobalScope('company')])->get()
            ->mapWithKeys(fn (Employee $employee) => [$employee->user_id => $employee->designation?->name]);

        return $users->each(fn (User $user) => $user->job_title = $titles->get($user->id));
    }

    /**
     * How much of the daily checklist each person ticked on each date.
     *
     * @param  array<int>  $userIds
     * @return array<int, array<string, array{done: int, total: int}>> by user, then date
     */
    public function days(array $userIds, string $to, int $count): array
    {
        $end = CarbonImmutable::parse($to);
        $dates = array_map(fn (int $back): string => $end->subDays($back)->toDateString(), range($count - 1, 0));
        $items = ChecklistItem::whereIn('user_id', $userIds)->between($dates[0], $to)
            ->with(['ticks' => fn ($q) => $q->whereBetween('date', [$dates[0], $to])])->get()->groupBy('user_id');
        $days = [];

        foreach ($userIds as $id) {
            foreach ($dates as $date) {
                $due = ($items->get($id) ?? collect())->filter(fn (ChecklistItem $item) => $item->isOn($date));
                $days[$id][$date] = [
                    'done' => $due->filter(fn (ChecklistItem $item) => $item->ticks->contains('date', $date))->count(),
                    'total' => $due->count(),
                ];
            }
        }

        return $days;
    }

    /** @return Collection<int, ChecklistItem> with "tick" set on the ones done that day */
    public function items(User $user, string $date): Collection
    {
        return ChecklistItem::where('user_id', $user->id)->between($date, $date)
            ->with(['ticks' => fn ($q) => $q->where('date', $date)])->orderBy('id')->get()
            ->each(fn (ChecklistItem $item) => $item->tick = $item->ticks->first());
    }

    /** @return Collection<int, Task> open tasks, and those finished on the given working day */
    public function tasks(User $user, string $date): Collection
    {
        $start = CarbonImmutable::parse($date)->setTime(self::RESET_HOUR, 0);

        return Task::where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('completed_at')->orWhereBetween('completed_at', [$start, $start->addDay()->subSecond()]))
            ->with(['project', 'creator'])
            ->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')
            ->get();
    }

    public static function status(array $day): string
    {
        return match (true) {
            $day['total'] === 0 => 'none',
            $day['done'] === 0 => 'not_started',
            $day['done'] < $day['total'] => 'in_progress',
            default => 'done',
        };
    }

    public function canAssign(User $by, User $to): bool
    {
        return $by->is($to) || $by->can(Permission::CHECKLIST_MANAGE->value);
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  array<string>  $titles
     */
    public function assign(User $by, Collection $users, string $kind, array $titles, ?string $dueOn = null, ?int $projectId = null): void
    {
        abort_unless($users->every(fn (User $user) => $this->canAssign($by, $user)), 403);

        $extra = $kind === 'daily' ? ['starts_on' => $this->today()] : ['due_on' => $dueOn, 'project_id' => $projectId];
        $rows = $users->crossJoin($titles)->map(fn (array $pair): array => [
            'user_id' => $pair[0]->id, 'created_by' => $by->id, 'title' => $pair[1], ...$extra, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Saved together: a whole team can get many lines at once
        DB::transaction(fn () => $rows->chunk(100)->each(fn (Collection $chunk) => $kind === 'daily'
            ? ChecklistItem::insert($chunk->values()->all())
            : Task::insert($chunk->values()->all())));

        StoredNotifications::send(
            $users->reject(fn (User $user) => $user->is($by)),
            new WorkAssignedNotification($kind, $titles, $by->name)
        );
    }

    public function tickItem(ChecklistItem $item, bool $done): void
    {
        $today = $this->today();
        abort_unless($item->isOn($today), 404);

        $done
            ? DB::table('work_checklist_ticks')->insertOrIgnore(['checklist_item_id' => $item->id, 'date' => $today, 'ticked_at' => now()])
            : $item->ticks()->where('date', $today)->delete();
    }

    public function tickTask(Task $task, bool $done): void
    {
        if ($done !== ($task->completed_at !== null)) {
            $task->update(['completed_at' => $done ? now() : null]);
        }
    }

    /**
     * Takes it off the list from today. Earlier days keep their history.
     */
    public function end(ChecklistItem $item): void
    {
        $item->starts_on === $this->today() ? $item->delete() : $item->update(['ended_on' => $this->today()]);
    }
}
