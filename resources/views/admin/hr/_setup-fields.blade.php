@php($days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'])
<div class="col-md-3">
    <label class="form-label required">Name</label>
    <input class="form-control" name="name" maxlength="100" required value="{{ $item?->name }}">
</div>
@if ($type === 'shifts')
    <div class="col-6 col-md-2">
        <label class="form-label required">Starts</label>
        <input class="form-control" type="time" name="starts_at" required value="{{ substr($item?->starts_at ?? '', 0, 5) }}">
    </div>
    <div class="col-6 col-md-2">
        <label class="form-label required">Ends</label>
        <input class="form-control" type="time" name="ends_at" required value="{{ substr($item?->ends_at ?? '', 0, 5) }}">
    </div>
    <div class="col-md-2">
        <label class="form-label required">Late after (minutes)</label>
        <input class="form-control" type="number" name="grace_minutes" min="0" max="240" required value="{{ $item?->grace_minutes ?? 10 }}">
    </div>
    <div class="col-12">
        <span class="form-label">Weekly off</span>
        @foreach ($days as $number => $day)
            <label class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" name="weekly_off[]" value="{{ $number }}" @checked(in_array($number, $item?->weekly_off ?? [0]))>
                <span class="form-check-label">{{ $day }}</span>
            </label>
        @endforeach
    </div>
@elseif ($type === 'leave-types')
    <div class="col-md-3">
        <label class="form-label">Days per year</label>
        <input class="form-control" type="number" name="days_per_year" min="0" max="366" step="0.5" placeholder="No limit" value="{{ $item?->days_per_year }}">
    </div>
    <div class="col-md-3">
        <label class="form-label">Pay</label>
        <select class="form-select" name="is_paid">
            <option value="1">Paid</option>
            <option value="0" @selected($item && ! $item->is_paid)>Unpaid</option>
        </select>
    </div>
@elseif ($type === 'holidays')
    <div class="col-md-3">
        <label class="form-label required">Date</label>
        <input class="form-control" type="date" name="date" required value="{{ $item?->date }}">
    </div>
@endif
