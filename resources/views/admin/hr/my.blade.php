@use(Diglactic\Breadcrumbs\Breadcrumbs)

@extends('admin.layouts.app', [
    'pageTitle' => 'My HR',
    'breadcrumbs' => Breadcrumbs::render('admin.hr', 'My HR'),
])

@section('content')
    @include('admin.hr._errors')
    @if (! $employee)
        <div class="card"><div class="card-body">Your login is not linked to an employee record yet. Ask HR to add you.</div></div>
    @else
        @php($time = fn ($value) => $value?->setTimezone($employee->company->timezone)->format('h:i A'))
        <div class="row g-3" data-shows-work>
            <div class="col-lg-4">
                <div class="card mb-3">
                    <div class="card-body">
                        <h3 class="card-title">{{ $employee->name }}</h3>
                        <p class="text-secondary">
                            {{ $employee->code }}@if ($employee->shift), {{ $employee->shift->name }} shift, {{ substr($employee->shift->starts_at, 0, 5) }} to {{ substr($employee->shift->ends_at, 0, 5) }}@endif
                        </p>
                        @if ($open)
                            <p>Checked in at {{ $time($open->checked_in_at) }}</p>
                            <form method="POST" action="{{ route('admin.hr.my.check-out') }}">@csrf<button class="btn btn-danger w-100">Check out</button></form>
                        @elseif ($todayRecord)
                            <p class="mb-0">
                                Today: {{ ['present' => 'Present', 'half_day' => 'Half day', 'absent' => 'Absent'][$todayRecord->status] }}
                                @if ($todayRecord->checked_out_at), {{ $time($todayRecord->checked_in_at) }} to {{ $time($todayRecord->checked_out_at) }}@endif
                            </p>
                        @else
                            <form method="POST" action="{{ route('admin.hr.my.check-in') }}">@csrf<button class="btn btn-success w-100">Check in</button></form>
                        @endif
                    </div>
                </div>
                <form class="card" method="POST" action="{{ route('admin.hr.my.leaves.store') }}">
                    @csrf
                    <div class="card-header"><h3 class="card-title">Ask for leave</h3></div>
                    <div class="card-body">
                        @if ($types->isEmpty())
                            <p class="text-secondary mb-0">HR has not added any leave types yet.</p>
                        @else
                            <x-admin.select name="leave_type_id" label="Leave type" :selected="old('leave_type_id')"
                                :options="$types->mapWithKeys(fn ($type) => [$type->id => $type->name . ($type->remaining === null ? '' : ' (' . $type->remaining . ' days left)')])->all()" />
                            <x-admin.input type="date" name="starts_on" label="From" required :value="old('starts_on')" />
                            <x-admin.input type="date" name="ends_on" label="To" required :value="old('ends_on')" />
                            <x-admin.checkbox name="is_half_day" value="1" label="Half day" :checked="old('is_half_day')" />
                            <div class="mt-3">
                                <label class="form-label required" for="reason">Reason</label>
                                <textarea class="form-control" id="reason" name="reason" maxlength="500" required>{{ old('reason') }}</textarea>
                            </div>
                        @endif
                    </div>
                    @if ($types->isNotEmpty())
                        <div class="card-footer text-end"><button class="btn btn-primary">Send request</button></div>
                    @endif
                </form>
            </div>
            <div class="col-lg-8">
                @if ($team->isNotEmpty())
                    <div class="card mb-3">
                        <div class="card-header"><h3 class="card-title">Your team's leave requests</h3></div>
                        <div class="list-group list-group-flush">
                            @foreach ($team as $leave)
                                <div class="list-group-item d-flex flex-wrap gap-3 justify-content-between align-items-center">
                                    <div>
                                        <strong>{{ $leave->employee->name }}</strong>: {{ $leave->type->name }}, {{ $leave->period() }} ({{ $leave->days }} days)
                                        <div class="text-secondary">{{ $leave->reason }}</div>
                                    </div>
                                    @include('admin.hr._decide', ['action' => route('admin.hr.my.team-leaves.decide', $leave->id)])
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between">
                        <h3 class="card-title">My attendance</h3>
                        <form method="GET"><input class="form-control" type="month" name="month" value="{{ $month }}" onchange="this.form.submit()" aria-label="Month"></form>
                    </div>
                    <div class="card-body">
                        <p>Present {{ $row['totals']['present'] }}, leave {{ $row['totals']['leave'] }}, absent {{ $row['totals']['absent'] }}, late {{ $row['totals']['late'] }}</p>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($row['days'] as $date => $day)
                                <div class="border rounded p-2 text-center" style="width: 58px; min-height: 62px">
                                    <div class="text-secondary">{{ (int) substr($date, 8) }}</div>
                                    @include('admin.hr._day', ['timezone' => $employee->company->timezone])
                                </div>
                            @endforeach
                        </div>
                        <small class="form-hint mt-2">P present, HD half day, L leave, HL half-day leave, A absent, H holiday, WO weekly off, * late</small>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3 class="card-title">My leave</h3></div>
                    <div class="list-group list-group-flush">
                        @forelse ($requests as $leave)
                            <div class="list-group-item d-flex flex-wrap gap-2 justify-content-between align-items-center">
                                <div>
                                    {{ $leave->type->name }}, {{ $leave->period() }} ({{ $leave->days }} days) @include('admin.hr._leave-status')
                                    <div class="text-secondary">{{ $leave->decision_note }}</div>
                                </div>
                                @if ($leave->status === 'pending' || ($leave->status === 'approved' && $leave->starts_on > $today))
                                    <form method="POST" action="{{ route('admin.hr.my.leaves.cancel', $leave->id) }}" onsubmit="return confirm('Cancel this leave?')">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-danger">Cancel</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <div class="list-group-item text-secondary">No leave requests yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection
