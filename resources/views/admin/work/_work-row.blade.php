{{-- One checklist item or task. $own: the person looking is the one who does it, so they can tick it. --}}
@php
    $isTask = $work instanceof App\Models\Work\Task;
    $doneAt = $isTask ? $work->completed_at : $work->tick?->ticked_at;
    $group = $isTask ? 'tasks' : 'items';
    $canRemove = auth()->user()->can(App\Constants\Permission::CHECKLIST_MANAGE->value)
        || ($work->user_id === auth()->id() && $work->created_by === auth()->id());
@endphp
<li @class(['work-row', 'is-done' => $doneAt])>
    @if ($own)
        <form method="POST" action="{{ route("admin.checklist.$group.tick", $work) }}">
            @csrf
            <input type="hidden" name="done" value="{{ $doneAt ? 0 : 1 }}">
            <button class="work-tick" role="checkbox" aria-checked="{{ $doneAt ? 'true' : 'false' }}" aria-label="{{ $work->title }}"><i class="ti ti-check"></i></button>
        </form>
    @else
        <span class="work-tick" role="img" aria-label="{{ $doneAt ? 'Done' : 'Not done' }}"><i class="ti ti-check"></i></span>
    @endif
    <div class="work-row-text">
        <div>{{ $work->title }}</div>
        @if ($isTask && ($work->project || $work->due_on || ($work->creator && $work->created_by !== $work->user_id)))
            <div class="work-hint">
                {{ collect([
                    $work->project?->name,
                    $work->due_on ? 'due '.Carbon\Carbon::parse($work->due_on)->format('j M') : null,
                    $work->creator && $work->created_by !== $work->user_id ? "from {$work->creator->name}" : null,
                ])->filter()->join(', ') }}
                @if (! $doneAt && $work->due_on && $work->due_on < now()->toDateString())
                    <span class="work-pill is-red">Overdue</span>
                @endif
            </div>
        @endif
    </div>
    @if ($doneAt)
        <time class="work-hint">{{ $doneAt->format('g:i a') }}</time>
    @endif
    @if ($canRemove)
        <form method="POST" action="{{ route("admin.checklist.$group.destroy", $work) }}" onsubmit="return confirm('Remove this?')">
            @csrf
            @method('DELETE')
            <button class="work-icon-btn" aria-label="Remove {{ $work->title }}"><i class="ti ti-x"></i></button>
        </form>
    @endif
</li>
