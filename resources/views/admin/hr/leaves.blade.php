@use(Diglactic\Breadcrumbs\Breadcrumbs)

@extends('admin.layouts.app', [
    'pageTitle' => "Leave: {$company->name}",
    'breadcrumbs' => Breadcrumbs::render('admin.hr', 'Leave'),
])

@section('content')
    @include('admin.hr._errors')
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Waiting for a decision</h3></div>
        <div class="list-group list-group-flush">
            @forelse ($pending as $leave)
                <div class="list-group-item d-flex flex-wrap gap-3 justify-content-between align-items-center">
                    <div>
                        <strong>{{ $leave->employee->name }}</strong>: {{ $leave->type->name }}, {{ $leave->period() }} ({{ $leave->days }} days)
                        <div class="text-secondary">{{ $leave->reason }}</div>
                    </div>
                    @if ($service->canDecide(auth()->user(), $leave))
                        @include('admin.hr._decide', ['action' => route('admin.hr.leaves.decide', $leave)])
                    @else
                        <span class="text-secondary">Someone else must decide this</span>
                    @endif
                </div>
            @empty
                <div class="list-group-item text-secondary">No requests are waiting.</div>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3 class="card-title">Decided and cancelled</h3></div>
        <div class="table-responsive">
            <table class="table card-table">
                <thead><tr><th>Employee</th><th>Leave</th><th>Dates</th><th>Days</th><th>Status</th><th>Decided by</th><th></th></tr></thead>
                <tbody>
                    @forelse ($others as $leave)
                        <tr>
                            <td>{{ $leave->employee->name }}</td>
                            <td>{{ $leave->type->name }}</td>
                            <td>{{ $leave->period() }}</td>
                            <td>{{ $leave->days }}</td>
                            <td>@include('admin.hr._leave-status')</td>
                            <td>{{ $leave->decider?->name ?? '-' }}<div class="text-secondary">{{ $leave->decision_note }}</div></td>
                            <td>
                                @if ($leave->status === 'approved')
                                    <form method="POST" action="{{ route('admin.hr.leaves.cancel', $leave) }}" onsubmit="return confirm('Cancel this leave?')">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger">Cancel</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-secondary">Nothing here yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($others->hasPages())
            <div class="card-footer">{{ $others->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection
