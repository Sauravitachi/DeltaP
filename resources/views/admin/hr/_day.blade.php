@php
    $colour = ['P' => 'green', 'HD' => 'yellow', 'L' => 'blue', 'HL' => 'azure', 'A' => 'red'][$day['code']] ?? 'secondary';
    $record = $day['attendance'];
    $tip = $record?->checked_in_at
        ? 'In ' . $record->checked_in_at->setTimezone($timezone)->format('h:i A')
            . ($record->checked_out_at ? ', out ' . $record->checked_out_at->setTimezone($timezone)->format('h:i A') : ', no check-out')
            . ($record->late_minutes ? ", {$record->late_minutes} min late" : '')
        : $record?->note;
@endphp
@if ($day['code'] !== '')
    <span class="badge bg-{{ $colour }}-lt" title="{{ $tip }}">{{ $day['code'] }}{{ $record?->late_minutes ? '*' : '' }}</span>
@endif
