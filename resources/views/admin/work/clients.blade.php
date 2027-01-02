@extends('admin.layouts.app', ['pageTitle' => 'Clients'])

@include('admin.work._assets')

@section('content')
    <x-admin.work.head icon="ti-building" title="Clients" :text="$counts['active'].' active, '.array_sum($counts).' total'">
        <button class="btn btn-primary" data-form="client-form" data-values='{"is_active":1}'><i class="ti ti-plus me-1"></i>New client</button>
    </x-admin.work.head>

    <nav class="work-tabs">
        @foreach (['active' => ['Active', $counts['active']], 'inactive' => ['Inactive', $counts['inactive']], 'all' => ['All clients', array_sum($counts)]] as $key => [$label, $count])
            <a @class(['is-on' => $status === $key]) href="{{ route('admin.clients.index', ['status' => $key]) }}">{{ $label }} {{ $count }}</a>
        @endforeach
    </nav>

    <form class="work-toolbar is-start" method="GET">
        <input type="hidden" name="status" value="{{ $status }}">
        <input class="form-control" type="search" name="search" value="{{ $search }}" placeholder="Search client, contact, phone" aria-label="Search clients">
        <select class="form-select" name="sort" aria-label="Order" onchange="this.form.submit()">
            <option value="name">Name A-Z</option>
            <option value="newest" @selected($sort === 'newest')>Newest first</option>
        </select>
        <button class="btn">Search</button>
    </form>

    <div class="card work-lines">
        @forelse ($clients as $client)
            <a class="work-line" href="{{ route('admin.clients.show', $client) }}">
                <span class="work-stat-icon" aria-hidden="true"><i class="ti ti-building"></i></span>
                <span class="work-line-main"><strong>{{ $client->name }}</strong><small>{{ collect([$client->contact_name, $client->phone])->filter()->join(', ') }}</small></span>
                <span><strong>{{ $client->projects_count }}</strong><small>{{ Str::plural('project', $client->projects_count) }}</small></span>
                <span><strong>{{ rupees($client->received) }}</strong><small>of {{ rupees($client->booked) }} paid</small></span>
            </a>
        @empty
            <p class="work-empty">No clients here.</p>
        @endforelse
    </div>
    <div class="mt-3">{{ $clients->links('pagination::bootstrap-5') }}</div>

    @include('admin.work._client-form')
@endsection
