@extends('admin.layouts.app', ['pageTitle' => 'My Checklist'])

@include('admin.work._assets')

@section('content')
    @php
        $done = $items->whereNotNull('tick')->count();
        $left = $items->count() - $done;
    @endphp
    <div class="work-narrow">
        <x-admin.work.head icon="ti-checklist" title="My Checklist" text="Your daily checklist and assigned tasks. Tick everything off to finish your day." />

        @include('admin.hr._errors')

        <div class="card">
            <div class="card-body">
                <div class="work-section-head">
                    <span class="work-tile" aria-hidden="true"><i class="ti ti-clipboard-check"></i></span>
                    <div>
                        <h2>Daily checklist</h2>
                        <p class="work-hint">Resets at {{ App\Services\Work\ChecklistService::RESET_HOUR }} AM. Tick before you leave.</p>
                    </div>
                    @if ($items->isNotEmpty())
                        <strong class="ms-auto">{{ $done }}/{{ $items->count() }}</strong>
                    @endif
                </div>
                <div class="work-bar"><span style="width: {{ $items->count() ? $done / $items->count() * 100 : 0 }}%"></span></div>

                @if ($left)
                    <div class="work-note is-orange"><i class="ti ti-alarm"></i> {{ $left }} left, finish before you leave</div>
                @elseif ($items->isNotEmpty())
                    <div class="work-note is-green"><i class="ti ti-circle-check"></i> All done for today</div>
                @endif

                <h3 class="work-label">Today</h3>
                <ul class="work-list">
                    @forelse ($items as $work)
                        @include('admin.work._work-row', ['own' => true])
                    @empty
                        <li class="work-empty">Nothing on your daily checklist yet.</li>
                    @endforelse
                </ul>

                <h3 class="work-label">Tasks</h3>
                <ul class="work-list">
                    @forelse ($tasks as $work)
                        @include('admin.work._work-row', ['own' => true])
                    @empty
                        <li class="work-empty">No open tasks.</li>
                    @endforelse
                </ul>

                <form class="work-add" method="POST" action="{{ route('admin.checklist.store') }}">
                    @csrf
                    <input class="form-control" name="title" maxlength="200" required value="{{ old('title') }}" placeholder="{{ $people->isEmpty() ? 'Add something for yourself' : 'What needs doing' }}" aria-label="What needs doing">
                    @if ($people->isNotEmpty())
                        <select class="form-select" name="for" aria-label="Who it is for">
                            <option value="{{ auth()->id() }}">For me</option>
                            <option value="all" @selected(old('for') === 'all')>For everyone</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected(old('for') == $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select class="form-select" name="kind" aria-label="How often">
                        <option value="task">Once</option>
                        <option value="daily">Every day</option>
                    </select>
                    <input class="form-control" type="date" name="due_on" aria-label="Due date, for a one-time task">
                    <button class="btn btn-primary">Add</button>
                </form>

                <h3 class="work-label">Last 7 days</h3>
                @include('admin.work._days', ['format' => 'D'])
            </div>
        </div>
    </div>
@endsection
