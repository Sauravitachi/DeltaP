@use(App\Models\Work\Deal)
@use(App\Models\Work\Project)
@use(Diglactic\Breadcrumbs\Breadcrumbs)

@extends('admin.layouts.app', [
    'pageTitle' => $client->name,
    'breadcrumbs' => Breadcrumbs::render('admin.clients.show', $client->name),
])

@include('admin.work._assets')

@section('content')
    <x-admin.work.head icon="ti-building" :title="$client->name" :text="collect([$client->contact_name, $client->phone, $client->email])->filter()->join(', ') ?: 'No contact details yet'">
        <a class="btn" href="{{ route('admin.meetings.index', ['client' => $client->id]) }}"><i class="ti ti-calendar-plus me-1"></i>Arrange meeting</a>
        <button class="btn btn-primary" data-form="client-form" data-values="{{ json_encode(['_id' => $client->id, 'is_active' => (int) $client->is_active, ...$client->only('name', 'contact_name', 'phone', 'email', 'note')]) }}">Edit</button>
        <form method="POST" action="{{ route('admin.clients.destroy', $client) }}" onsubmit="return confirm('Delete this client?')">@csrf @method('DELETE')<button class="btn btn-outline-danger">Delete</button></form>
    </x-admin.work.head>

    @if (! $client->is_active || $client->note)
        <div class="card mb-3"><div class="card-body">
            @unless ($client->is_active)<span class="work-pill">Inactive</span>@endunless
            <div style="white-space: pre-line">{{ $client->note }}</div>
        </div></div>
    @endif

    <h2 class="work-label">Projects</h2>
    <div class="card work-lines">
        @forelse ($projects as $project)
            <a class="work-line" href="{{ route('admin.projects.index', ['tab' => $project->state(), 'search' => $project->name]) }}">
                <span class="work-line-main"><strong>{{ $project->name }}</strong></span>
                <span class="work-pill is-{{ $project->state() }}">{{ Project::STATES[$project->state()] }}</span>
                <span><strong>{{ rupees($project->paid) }}</strong><small>of {{ rupees($project->value) }} paid</small></span>
            </a>
        @empty
            <p class="work-empty">No projects to show.</p>
        @endforelse
    </div>

    <h2 class="work-label">Deals</h2>
    <div class="card work-lines">
        @forelse ($deals as $deal)
            <div class="work-line">
                <span class="work-line-main"><strong>{{ $deal->title }}</strong></span>
                <span><i class="work-dot is-{{ $deal->stage }}"></i>{{ Deal::STAGES[$deal->stage] }}</span>
                <strong>{{ rupees($deal->value) }}</strong>
            </div>
        @empty
            <p class="work-empty">No deals to show.</p>
        @endforelse
    </div>

    <h2 class="work-label">Your meetings with this client</h2>
    <div class="card work-lines">
        @forelse ($meetings as $meeting)
            <div class="work-line">
                <span class="work-line-main"><strong>{{ $meeting->title }}</strong></span>
                <span>{{ $meeting->scheduled_at->format('j M Y, g:i a') }}</span>
            </div>
        @empty
            <p class="work-empty">No meetings yet.</p>
        @endforelse
    </div>

    @include('admin.work._client-form')
@endsection
