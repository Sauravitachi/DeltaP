@use(App\Http\Controllers\Admin\Work\ProjectController)

@extends('admin.layouts.app', ['pageTitle' => 'Projects'])

@include('admin.work._assets')

@php
    $keep = array_filter(['view' => $view === 'list' ? 'list' : null, 'owner' => $owner, 'search' => $search]);
    // Inactive clients of the projects shown, so editing one keeps its client
    $choices = $clients->union($projects->pluck('client.name', 'client_id'))->sort();
@endphp

@section('content')
    <x-admin.work.head icon="ti-folder" title="Projects" text="A project is complete only when the work is delivered and the full payment is in.">
        <button class="btn btn-primary" data-form="project-form" data-values='{"value":0,"paid":0}' @disabled($clients->isEmpty())><i class="ti ti-plus me-1"></i>New project</button>
    </x-admin.work.head>

    @if ($clients->isEmpty())
        <div class="work-note is-orange"><i class="ti ti-info-circle"></i> Add a client first. Every project belongs to one.</div>
    @endif

    <div class="card work-overview">
        @foreach (['active' => 'In progress', 'due' => 'Delivered, due', 'completed' => 'Completed'] as $key => $label)
            <a @class(["is-$key", 'is-on' => $tab === $key]) href="{{ route('admin.projects.index', ['tab' => $key, ...$keep]) }}"><small>{{ $label }}</small><strong>{{ $counts[$key] }}</strong></a>
        @endforeach
        <a @class(['is-on' => $tab === 'all']) href="{{ route('admin.projects.index', ['tab' => 'all', ...$keep]) }}"><small>Work booked</small><strong>{{ rupees($booked) }}</strong></a>
    </div>

    <nav class="work-tabs">
        @foreach (ProjectController::TABS as $key => $label)
            <a @class(['is-on' => $tab === $key]) href="{{ route('admin.projects.index', ['tab' => $key, ...$keep]) }}">{{ $label }} {{ $counts[$key] }}</a>
        @endforeach
    </nav>

    <form class="work-toolbar is-start" method="GET">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="view" value="{{ $view }}">
        <input class="form-control" type="search" name="search" value="{{ $search }}" placeholder="Search project or client" aria-label="Search projects">
        <select class="form-select" name="owner" aria-label="Owner" onchange="this.form.submit()">
            <option value="">Everyone</option>
            @foreach ($users as $id => $name)
                <option value="{{ $id }}" @selected($owner === $id)>{{ $name }}</option>
            @endforeach
        </select>
        <button class="btn">Search</button>
        <div class="work-switch">
            @foreach (['client' => ['By client', 'ti-building'], 'list' => ['List', 'ti-list']] as $key => [$label, $icon])
                <a @class(['is-on' => $view === $key]) href="{{ route('admin.projects.index', [...$keep, 'tab' => $tab, 'view' => $key]) }}"><i class="ti {{ $icon }}"></i> {{ $label }}</a>
            @endforeach
        </div>
    </form>

    @if ($projects->isEmpty())
        <div class="card"><p class="work-empty">No projects here.</p></div>
    @elseif ($view === 'list')
        <div class="card work-lines">@foreach ($projects as $project) @include('admin.work._project') @endforeach</div>
    @else
        @foreach ($projects->groupBy('client_id') as $group)
            <div class="card work-lines mb-3">
                <div class="work-group"><i class="ti ti-building"></i> {{ $group->first()->client->name }} <small>{{ $group->count() }} {{ Str::plural('project', $group->count()) }}</small></div>
                @foreach ($group as $project)
                    @include('admin.work._project')
                @endforeach
            </div>
        @endforeach
    @endif
    <div class="mt-3">{{ $projects->links('pagination::bootstrap-5') }}</div>

    <x-admin.work.form id="project-form" title="New project" :store="route('admin.projects.store')" :update="route('admin.projects.update', '__id__')">
        <x-admin.work.field form="project" name="name" label="Project" required maxlength="150" />
        <x-admin.work.field form="project" name="client_id" label="Client" required :options="$choices" empty="Choose a client" />
        <x-admin.work.field form="project" name="owner_id" label="Owner" :options="$users" empty="Nobody" />
        <div class="row">
            <div class="col"><x-admin.work.field form="project" name="value" label="Value (₹)" type="number" min="0" step="0.01" required /></div>
            <div class="col"><x-admin.work.field form="project" name="paid" label="Received (₹)" type="number" min="0" step="0.01" required /></div>
        </div>
        <x-admin.work.field form="project" name="due_on" label="Due date" type="date" />
    </x-admin.work.form>
@endsection
