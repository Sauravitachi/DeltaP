@use(Diglactic\Breadcrumbs\Breadcrumbs)

@extends('admin.layouts.app', [
    'pageTitle' => "HR Setup: {$company->name}",
    'breadcrumbs' => Breadcrumbs::render('admin.hr', 'HR Setup'),
])

@php
    $titles = ['departments' => 'Departments', 'designations' => 'Designations', 'shifts' => 'Shifts', 'leave-types' => 'Leave types', 'holidays' => 'Holidays'];
    $summary = fn ($type, $item) => match ($type) {
        'shifts' => substr($item->starts_at, 0, 5) . ' to ' . substr($item->ends_at, 0, 5) . ($item->isOvernight() ? ' next day' : ''),
        'leave-types' => ($item->days_per_year === null ? 'No limit' : "{$item->days_per_year} days a year") . ($item->is_paid ? ', paid' : ', unpaid'),
        'holidays' => date('d M Y', strtotime($item->date)),
        default => '',
    };
@endphp

@section('content')
    @include('admin.hr._errors')
    @foreach ($lists as $type => $items)
        <div class="card mb-3" id="{{ $type }}">
            <div class="card-header"><h3 class="card-title">{{ $titles[$type] }}</h3></div>
            <div class="list-group list-group-flush">
                @foreach ($items as $item)
                    <details class="list-group-item">
                        <summary class="cursor-pointer"><strong>{{ $item->name }}</strong> <span class="text-secondary ms-2">{{ $summary($type, $item) }}</span></summary>
                        <form method="POST" action="{{ route('admin.hr.setup.update', [$type, $item->id]) }}" class="row g-2 mt-2 align-items-end">
                            @csrf
                            @method('PUT')
                            @include('admin.hr._setup-fields')
                            <div class="col-auto"><button class="btn btn-primary">Save</button></div>
                        </form>
                        <form method="POST" action="{{ route('admin.hr.setup.destroy', [$type, $item->id]) }}" class="mt-2" onsubmit="return confirm('Delete this?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </details>
                @endforeach
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.hr.setup.store', $type) }}" class="row g-2 align-items-end">
                    @csrf
                    @include('admin.hr._setup-fields', ['item' => null])
                    <div class="col-auto"><button class="btn btn-primary">Add</button></div>
                </form>
            </div>
        </div>
    @endforeach
@endsection
