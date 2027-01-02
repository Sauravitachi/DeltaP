{{-- A square for each day: how much of the checklist was ticked --}}
<div class="work-days">
    @foreach ($days as $date => $day)
        @php
            $status = App\Services\Work\ChecklistService::status($day);
            $when = Carbon\Carbon::parse($date);
            $text = $day['total'] ? "{$day['done']} of {$day['total']} ticked" : 'No checklist';
        @endphp
        <div title="{{ $when->format('j M') }}: {{ $text }}">
            <span class="work-day is-{{ $status }}"><span class="visually-hidden">{{ $when->format('j M') }}: {{ $text }}</span></span>
            <small aria-hidden="true">{{ $when->format($format) }}</small>
        </div>
    @endforeach
</div>
