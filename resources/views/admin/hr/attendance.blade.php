@use(Diglactic\Breadcrumbs\Breadcrumbs)

@extends('admin.layouts.app', [
    'pageTitle' => 'Attendance',
    'breadcrumbs' => Breadcrumbs::render('admin.hr', 'Attendance'),
])

@section('content')
    @include('admin.hr._errors')
    @include('admin.hr._today')
    <form class="d-flex flex-wrap gap-2 mb-3" method="GET">
        <input class="form-control w-auto" type="month" name="month" value="{{ $month }}" required aria-label="Month">
        <select class="form-select w-auto" name="department_id" aria-label="Department">
            <option value="">All departments</option>
            @foreach ($departments as $id => $name)
                <option value="{{ $id }}" @selected($departmentId == $id)>{{ $name }}</option>
            @endforeach
        </select>
        <button class="btn">Show</button>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm card-table">
                <thead>
                    <tr>
                        <th>Employee</th><th>Present</th><th>Leave</th><th>Absent</th><th>Late</th>
                        @foreach (array_keys($rows->first()['days'] ?? []) as $date)
                            <th>{{ (int) substr($date, 8) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="text-nowrap">{{ $row['employee']->name }}</td>
                            <td>{{ $row['totals']['present'] }}</td>
                            <td>{{ $row['totals']['leave'] }}</td>
                            <td>{{ $row['totals']['absent'] }}</td>
                            <td>{{ $row['totals']['late'] }}</td>
                            @foreach ($row['days'] as $day)
                                <td>@include('admin.hr._day', ['timezone' => $company->timezone])</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-secondary">Nobody was employed in this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer text-secondary">
            P present, HD half day, L leave, HL half-day leave, A absent, H holiday, WO weekly off, * late. Point at a day to see its times.
            {{ $employees->links('pagination::bootstrap-5') }}
        </div>
    </div>

    <form class="card mt-3" method="POST" action="{{ route('admin.hr.attendance.store') }}">
        @csrf
        <div class="card-header"><h3 class="card-title">Enter or correct a day</h3></div>
        <div class="card-body row">
            <div class="col-md-4"><x-admin.select name="employee_id" label="Employee" placeholder="Select" :options="$people->all()" :selected="old('employee_id')" /></div>
            <div class="col-md-4"><x-admin.input type="date" name="date" label="Date" required :max="$today" :value="old('date', $today)" /></div>
            <div class="col-md-4"><x-admin.select name="status" label="Status" :options="['present' => 'Present', 'half_day' => 'Half day', 'absent' => 'Absent']" :selected="old('status')" /></div>
            <div class="col-md-4"><x-admin.input type="time" name="checked_in" label="Check-in" :value="old('checked_in')" /></div>
            <div class="col-md-4"><x-admin.input type="time" name="checked_out" label="Check-out" :value="old('checked_out')" /></div>
            <div class="col-md-4"><x-admin.input name="note" label="Note" maxlength="255" :value="old('note')" /></div>
            <small class="form-hint">This replaces anything already recorded for that day.</small>
        </div>
        <div class="card-footer text-end"><button class="btn btn-primary">Save</button></div>
    </form>
@endsection
