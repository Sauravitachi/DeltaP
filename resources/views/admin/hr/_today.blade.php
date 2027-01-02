@include('admin.work._assets')

@php
    $labels = ['present' => 'On time', 'late' => 'Late', 'waiting' => 'Not in yet', 'absent' => 'Absent', 'leave' => 'On leave', 'off' => 'Day off'];
    $time = fn ($value) => $value?->setTimezone($company->timezone)->format('g:i a');
@endphp
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Today, {{ Carbon\Carbon::parse($today)->format('j F') }}</h3></div>
    <div class="card-body">
        <div class="work-today">
            @foreach ($labels as $key => $label)
                @php $rows = $day->where('status', $key) @endphp
                <section>
                    <div class="stat-label"><i class="work-dot is-{{ $key }}"></i>{{ $label }}</div>
                    <div class="stat-value">{{ $rows->count() }}</div>
                    @foreach ($rows as $row)
                        <div class="work-hint">{{ $row['employee']->name }}@if ($row['attendance']?->checked_in_at), {{ $time($row['attendance']->checked_in_at) }}@endif @if ($key === 'late')({{ $row['attendance']->late_minutes }} min late)@endif</div>
                    @endforeach
                </section>
            @endforeach
        </div>
    </div>
</div>
