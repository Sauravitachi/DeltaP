@use(App\Models\Work\Deal)

@extends('admin.layouts.app', ['pageTitle' => 'Sales Pipeline'])

@include('admin.work._assets')

@php
    $values = fn (Deal $deal) => json_encode(['_id' => $deal->id, ...$deal->only('title', 'contact', 'service', 'value', 'probability', 'stage', 'follow_up_on', 'owner_id', 'client_id')]);
    $services = $deals->pluck('service')->filter()->unique()->sort();
@endphp

@section('content')
    <x-admin.work.head icon="ti-filter" title="Sales Pipeline" text="Track deals from first touch to close.">
        <button class="btn btn-primary" data-form="deal-form" data-values='{"probability":20,"stage":"lead","value":0}'><i class="ti ti-plus me-1"></i>New deal</button>
    </x-admin.work.head>

    <div class="work-stats">
        <x-admin.work.stat label="Weighted pipeline" :value="rupees($stats['weighted'])" icon="ti-gauge" hint="open deals, by probability" />
        <x-admin.work.stat label="Open deals" :value="$stats['open']" icon="ti-stack-2" :hint="rupees($stats['open_value'])" />
        <x-admin.work.stat label="Won this month" :value="rupees($stats['won_value'])" icon="ti-trophy" :hint="$stats['won_count'].' '.Str::plural('deal', $stats['won_count'])" />
        <x-admin.work.stat label="Win rate" :value="$stats['win_rate'] === null ? '-' : $stats['win_rate'].'%'" icon="ti-percentage" hint="all closed deals" />
    </div>

    <div class="work-toolbar">
        <div class="work-switch">
            <a @class(['is-on' => $view === 'board']) href="{{ route('admin.pipeline.index') }}"><i class="ti ti-layout-grid"></i> Board</a>
            <a @class(['is-on' => $view === 'list']) href="{{ route('admin.pipeline.index', ['view' => 'list']) }}"><i class="ti ti-list"></i> List</a>
        </div>
        <input class="form-control" type="search" placeholder="Search deals, clients, owners" aria-label="Search deals" data-find="[data-deal]">
    </div>

    @if ($view === 'board')
        <div class="work-board" data-board data-move="{{ route('admin.pipeline.move', '__id__') }}">
            @foreach (Arr::except(Deal::STAGES, 'lost') as $stage => $label)
                @php $column = $deals->where('stage', $stage) @endphp
                <section data-stage="{{ $stage }}" aria-label="{{ $label }}">
                    <header><i class="work-dot is-{{ $stage }}"></i>{{ $label }} <span class="work-count">{{ $column->count() }}</span><small>{{ rupees($column->sum('value')) }}</small></header>
                    @foreach ($column as $deal)
                        <button type="button" class="work-deal" draggable="true" data-id="{{ $deal->id }}" data-form="deal-form" data-values="{{ $values($deal) }}"
                            data-deal="{{ mb_strtolower("$deal->title $deal->contact {$deal->client?->name} {$deal->owner?->name} $deal->service") }}">
                            <strong>{{ $deal->title }}</strong>
                            <span class="work-hint">{{ $deal->client?->name ?? $deal->contact }}</span>
                            <span class="work-deal-mid"><b>{{ rupees($deal->value) }}</b>@if ($deal->service)<span class="work-tag">{{ $deal->service }}</span>@endif</span>
                            @if ($deal->follow_up_on && $stage !== 'won')
                                <span @class(['work-pill', 'is-orange' => $deal->follow_up_on <= now()->toDateString()])>Follow up {{ Carbon\Carbon::parse($deal->follow_up_on)->format('j M') }}</span>
                            @endif
                            <span class="work-deal-foot"><span class="work-count"><i class="work-dot is-{{ $stage }}"></i>{{ $deal->probability }}%</span><x-admin.work.avatar :user="$deal->owner" /></span>
                        </button>
                    @endforeach
                </section>
            @endforeach
        </div>
        <p class="work-hint mt-2">Drag a deal to another column, or open it to change its stage. Won deals stay here for 90 days. The list also shows lost deals.</p>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table card-table">
                    <thead><tr><th>Deal</th><th>Client</th><th>Stage</th><th>Value</th><th>Chance</th><th>Owner</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($deals as $deal)
                            <tr data-deal="{{ mb_strtolower("$deal->title $deal->contact {$deal->client?->name} {$deal->owner?->name} $deal->service") }}">
                                <td><strong>{{ $deal->title }}</strong></td>
                                <td>{{ $deal->client?->name ?? $deal->contact }}</td>
                                <td><i class="work-dot is-{{ $deal->stage }}"></i>{{ Deal::STAGES[$deal->stage] }}</td>
                                <td>{{ rupees($deal->value) }}</td>
                                <td>{{ $deal->probability }}%</td>
                                <td>{{ $deal->owner?->name }}</td>
                                <td>
                                    <div class="d-flex gap-1 justify-content-end">
                                        <button class="btn btn-sm" data-form="deal-form" data-values="{{ $values($deal) }}">Edit</button>
                                        <form method="POST" action="{{ route('admin.pipeline.destroy', $deal) }}" onsubmit="return confirm('Delete this deal?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-secondary">No deals yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <x-admin.work.form id="deal-form" title="New deal" :store="route('admin.pipeline.store')" :update="route('admin.pipeline.update', '__id__')">
        <x-admin.work.field form="deal" name="title" label="Deal" required maxlength="150" />
        <x-admin.work.field form="deal" name="contact" label="Contact or company" maxlength="150" />
        @if ($clients->isNotEmpty())
            <x-admin.work.field form="deal" name="client_id" label="Client" :options="$clients" empty="Not a client yet" />
        @endif
        <div class="row">
            <div class="col"><x-admin.work.field form="deal" name="value" label="Value (₹)" type="number" min="0" step="0.01" required /></div>
            <div class="col"><x-admin.work.field form="deal" name="probability" label="Chance (%)" type="number" min="0" max="100" required /></div>
        </div>
        <div class="row">
            <div class="col"><x-admin.work.field form="deal" name="stage" label="Stage" required :options="Deal::STAGES" /></div>
            <div class="col"><x-admin.work.field form="deal" name="follow_up_on" label="Follow up on" type="date" /></div>
        </div>
        <x-admin.work.field form="deal" name="service" label="Service" maxlength="60" list="deal-services" />
        <datalist id="deal-services">@foreach ($services as $service)<option value="{{ $service }}">@endforeach</datalist>
        @if ($owners->isNotEmpty())
            <x-admin.work.field form="deal" name="owner_id" label="Owner" :options="$owners" empty="Nobody" />
        @endif
    </x-admin.work.form>
@endsection
