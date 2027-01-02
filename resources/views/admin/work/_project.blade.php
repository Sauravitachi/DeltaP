@php
    $state = $project->state();
    $work = $project->tasks_count ? round($project->done_count / $project->tasks_count * 100) : 0;
    $open = $project->tasks_count - $project->done_count;
    $actions = match ($state) {
        'active' => ['deliver' => 'Mark delivered', 'archive' => 'Archive'],
        'archived' => ['restore' => 'Restore'],
        default => ['reopen' => 'Back to in progress', 'archive' => 'Archive'],
    };
@endphp
<div class="work-line">
    <span class="work-line-main">
        <strong>{{ $project->name }} <span class="work-pill is-{{ $state }}">{{ App\Models\Work\Project::STATES[$state] }}</span></strong>
        <small>
            @if ($view === 'list'){{ $project->client->name }}, @endif{{ $open }} open {{ Str::plural('task', $open) }}@if ($project->due_on), due {{ Carbon\Carbon::parse($project->due_on)->format('j M Y') }}@endif
        </small>
    </span>
    <x-admin.work.avatar :user="$project->owner" />
    <span class="work-progress"><span class="work-bar"><span style="width: {{ $work }}%"></span></span><small>{{ $work }}% work done</small></span>
    <span><strong>{{ rupees($project->paid) }}</strong><small>of {{ rupees($project->value) }} paid</small></span>
    <div class="dropdown">
        <button class="work-icon-btn" data-bs-toggle="dropdown" aria-label="Actions for {{ $project->name }}"><i class="ti ti-dots-vertical"></i></button>
        <div class="dropdown-menu dropdown-menu-end">
            <button class="dropdown-item" data-form="project-form" data-values="{{ json_encode(['_id' => $project->id, ...$project->only('name', 'client_id', 'owner_id', 'value', 'paid', 'due_on')]) }}">Edit</button>
            @foreach ($actions as $action => $label)
                <form method="POST" action="{{ route('admin.projects.state', $project) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button class="dropdown-item">{{ $label }}</button></form>
            @endforeach
            <form method="POST" action="{{ route('admin.projects.destroy', $project) }}" onsubmit="return confirm('Delete this project? Its tasks stay with the people doing them.')">@csrf @method('DELETE')<button class="dropdown-item text-danger">Delete</button></form>
        </div>
    </div>
</div>
