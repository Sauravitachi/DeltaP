@use(App\Http\Controllers\Admin\Work\TeamController)
@use(App\Services\Work\ChecklistService)

@extends('admin.layouts.app', ['pageTitle' => 'Employee Management'])

@include('admin.work._assets')

@php
    $when = Carbon\Carbon::parse($date);
    $percent = $total ? round($done / $total * 100) : 0;
    $link = fn (array $change) => route('admin.team.index', array_filter([...['date' => $date === $today ? null : $date, 'status' => $status, 'user' => $person?->id], ...$change]));
@endphp

@section('content')
    <x-admin.work.head icon="ti-clipboard-check" title="Employee Management" text="Daily checklists: who ticked everything before leaving, and what is still pending.">
        <button class="btn btn-primary" data-form="assign-form" data-values="{{ json_encode(['user_ids' => $person ? [$person->id] : []]) }}"><i class="ti ti-user-plus me-1"></i>Assign work</button>
    </x-admin.work.head>

    <div data-refresh="30">
        <div class="card mb-3">
            <div class="card-body work-summary">
                <div class="work-date">
                    <a class="work-icon-btn" href="{{ $link(['date' => $when->copy()->subDay()->toDateString()]) }}" aria-label="Previous day"><i class="ti ti-chevron-left"></i></a>
                    <div>
                        <small>{{ $date === $today ? 'Today' : $when->format('l') }}</small>
                        <strong>{{ $when->format('j F') }}</strong>
                    </div>
                    @if ($date < $today)
                        <a class="work-icon-btn" href="{{ $link(['date' => $when->copy()->addDay()->toDateString()]) }}" aria-label="Next day"><i class="ti ti-chevron-right"></i></a>
                    @endif
                </div>
                <strong class="work-percent">{{ $percent }}%</strong>
                <div>
                    <div>of the team's checklist ticked</div>
                    <div class="work-hint">{{ $done }} of {{ $total }} items, refreshes every 30 seconds</div>
                </div>
            </div>
            <div class="work-bar is-wide {{ $total ? 'is-split' : '' }}"><span style="width: {{ $percent }}%"></span></div>
            <nav class="work-chips" aria-label="Filter by progress">
                <a @class(['is-on' => ! $status]) href="{{ $link(['status' => null]) }}">Everyone <b>{{ $everyone->count() }}</b></a>
                @foreach (TeamController::STATUSES as $key => $label)
                    <a @class(["is-$key", 'is-on' => $status === $key]) href="{{ $link(['status' => $key]) }}"><i class="work-dot"></i>{{ $label }} <b>{{ $everyone->where('day_status', $key)->count() }}</b></a>
                @endforeach
            </nav>
        </div>

        <div class="work-split">
            <div class="card work-people">
                <input class="form-control" type="search" placeholder="Find someone" aria-label="Find someone" data-find="[data-person]">
                @forelse ($people as $user)
                    @php $left = $user->day['total'] - $user->day['done'] @endphp
                    <a @class(['work-person', 'is-on' => $user->is($person)]) href="{{ $link(['user' => $user->id]) }}" data-person="{{ mb_strtolower($user->name) }}">
                        <x-admin.work.avatar :$user :progress="$user->day['total'] ? $user->day['done'] / $user->day['total'] * 100 : 0" />
                        <span class="work-person-name"><strong>{{ $user->name }}</strong><small>{{ $user->job_title }}</small></span>
                        <span class="work-person-count">
                            @if ($user->day['total'])
                                <strong>{{ $user->day['done'] }}/{{ $user->day['total'] }}</strong>
                                <small class="{{ $left ? 'is-orange' : 'is-green' }}">{{ $left ? "$left left" : 'Done' }}</small>
                            @else
                                <small>No checklist</small>
                            @endif
                        </span>
                    </a>
                @empty
                    <p class="work-empty">Nobody here.</p>
                @endforelse
            </div>

            @if ($person)
                @php
                    [$ticked, $pending] = $items->partition(fn ($item) => $item->tick);
                    $last = $ticked->max(fn ($item) => $item->tick->ticked_at);
                    $full = collect($personDays)->filter(fn ($day) => ChecklistService::status($day) === 'done')->count();
                    $counted = collect($personDays)->filter(fn ($day) => $day['total'] > 0)->count();
                @endphp
                <div class="card work-detail">
                    <div class="work-detail-head is-{{ $person->day_status }}">
                        <x-admin.work.avatar class="is-big" :user="$person" :progress="$person->day['total'] ? $person->day['done'] / $person->day['total'] * 100 : 0" />
                        <div>
                            <h2>{{ $person->name }}</h2>
                            <div class="work-hint">{{ $person->job_title }}</div>
                            <span class="work-pill is-{{ $person->day_status }}">{{ TeamController::STATUSES[$person->day_status] }}{{ $last ? ', last tick '.$last->format('g:i a') : '' }}</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <h3 class="work-label mt-0">Last 14 days</h3>
                            @if ($counted)
                                <span class="work-hint">Full checklist on {{ $full }} of {{ $counted }} days</span>
                            @endif
                        </div>
                        @include('admin.work._days', ['days' => $personDays, 'format' => 'j'])

                        @foreach (['Still to do' => $pending, 'Done' => $ticked, 'Tasks' => $tasks] as $heading => $works)
                            @if ($works->isNotEmpty())
                                <h3 class="work-label">{{ $heading }} <span class="work-count">{{ $works->count() }}</span></h3>
                                <ul class="work-list">
                                    @foreach ($works as $work)
                                        @include('admin.work._work-row', ['own' => false])
                                    @endforeach
                                </ul>
                            @endif
                        @endforeach
                        @if ($items->isEmpty() && $tasks->isEmpty())
                            <p class="work-empty mt-3">Nothing assigned for this day. Use Assign work to add something.</p>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    <x-admin.work.form id="assign-form" title="Assign work" :store="route('admin.team.store')" submit="Assign">
        <div class="mb-3">
            <div class="d-flex justify-content-between">
                <span class="form-label required">Who</span>
                <button class="btn btn-link p-0" type="button" data-check-all="user_ids[]">Everyone</button>
            </div>
            <div class="work-who">
                @foreach ($everyone as $user)
                    <label>
                        <input class="form-check-input" type="checkbox" name="user_ids[]" value="{{ $user->id }}">
                        <x-admin.work.avatar :$user />
                        <span><strong>{{ $user->name }}</strong><small>{{ $user->job_title }}</small></span>
                    </label>
                @endforeach
            </div>
        </div>
        <x-admin.work.field form="assign" name="kind" label="How often" required :options="['daily' => 'Every day (daily checklist)', 'task' => 'Once (task)']" />
        <x-admin.work.field form="assign" name="titles" label="What needs to be done" type="textarea" rows="4" required hint="Write one thing on each line." />
        <x-admin.work.field form="assign" name="due_on" label="Due date" type="date" hint="For one-time tasks only." />
    </x-admin.work.form>
@endsection
