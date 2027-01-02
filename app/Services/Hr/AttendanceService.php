<?php

namespace App\Services\Hr;

use App\Models\Hr\Attendance;
use App\Models\Hr\Employee;
use App\Models\Hr\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    /** An open check-in older than this was forgotten, and HR has to correct it. */
    private const OPEN_HOURS = 20;

    /** Used for employees without a shift. */
    private const DEFAULT_SHIFT_MINUTES = 480;

    public function open(Employee $employee): ?Attendance
    {
        return $employee->attendances()
            ->whereNotNull('checked_in_at')
            ->whereNull('checked_out_at')
            ->where('checked_in_at', '>=', now()->subHours(self::OPEN_HOURS))
            ->latest('checked_in_at')
            ->first();
    }

    public function checkIn(Employee $employee): Attendance
    {
        return DB::transaction(function () use ($employee): Attendance {
            $employee = Employee::with(['shift', 'company'])->lockForUpdate()->findOrFail($employee->id);
            $date = $this->workingDate($employee);

            if (! $employee->isEmployedOn($date)) {
                throw new HrException('You are not employed on this date.');
            }
            if ($this->open($employee) || $employee->attendances()->where('date', $date)->exists()) {
                throw new HrException('Attendance is already recorded for this day. Ask HR if it needs correcting.');
            }
            if ($employee->leaves()->where('status', 'approved')->where('is_half_day', false)->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->exists()) {
                throw new HrException('You are on approved leave today. Ask HR to cancel it first.');
            }

            $attendance = new Attendance(['employee_id' => $employee->id, 'date' => $date, 'status' => 'present', 'checked_in_at' => now()]);
            $this->calculate($attendance, $employee);
            $attendance->save();

            return $attendance;
        });
    }

    public function checkOut(Employee $employee): Attendance
    {
        return DB::transaction(function () use ($employee): Attendance {
            $employee = Employee::with(['shift', 'company'])->lockForUpdate()->findOrFail($employee->id);
            $attendance = $this->open($employee) ?? throw new HrException('You are not checked in.');

            $attendance->checked_out_at = now();
            $this->calculate($attendance, $employee);

            $shiftMinutes = $employee->shift?->lengthInMinutes() ?? self::DEFAULT_SHIFT_MINUTES;
            $attendance->status = $attendance->worked_minutes < $shiftMinutes / 2 ? 'half_day' : 'present';
            $attendance->save();

            return $attendance;
        });
    }

    /**
     * HR enters or corrects a day. Times are in the company's time zone.
     *
     * @param  array{date: string, status: string, checked_in?: ?string, checked_out?: ?string, note?: ?string}  $data
     */
    public function mark(Employee $employee, array $data, User $by): Attendance
    {
        return DB::transaction(function () use ($employee, $data, $by): Attendance {
            $employee = Employee::with(['shift', 'company'])->lockForUpdate()->findOrFail($employee->id);
            $date = $data['date'];

            if ($date > $this->today($employee) || ! $employee->isEmployedOn($date)) {
                throw new HrException('Choose a past or current date on which this person was employed.');
            }

            $absent = $data['status'] === 'absent';
            $in = $absent ? null : $this->localTime($date, $data['checked_in'] ?? null, $employee);
            $out = $absent ? null : $this->localTime($date, $data['checked_out'] ?? null, $employee);

            if ($out && ! $in) {
                throw new HrException('Enter a check-in time as well.');
            }
            if ($in && $out && $out <= $in) {
                $out = $out->addDay();
            }
            if (($out ?? $in)?->isFuture()) {
                throw new HrException('Check-in and check-out times cannot be in the future.');
            }

            $attendance = $employee->attendances()->firstOrNew(['date' => $date]);
            $attendance->fill([
                'status' => $data['status'],
                'checked_in_at' => $in,
                'checked_out_at' => $out,
                'note' => $data['note'] ?? null,
                'marked_by' => $by->id,
            ]);
            $this->calculate($attendance, $employee);
            $attendance->save();

            return $attendance;
        });
    }

    /**
     * One row per employee with a code for each day of the month.
     *
     * P present, HD half day, L leave, HL half-day leave, H holiday, WO weekly off, A absent
     *
     * @param  Collection<int, Employee>  $employees
     */
    public function register(Collection $employees, string $month): Collection
    {
        $employees->loadMissing(['shift', 'company']);
        $first = CarbonImmutable::createFromFormat('!Y-m', $month);
        $dates = collect(range(1, $first->daysInMonth))->map(fn (int $day): string => $first->setDay($day)->toDateString());
        $range = [$dates->first(), $dates->last()];

        $holidays = Holiday::whereBetween('date', $range)->pluck('date')->flip();
        $employees->load([
            'attendances' => fn ($q) => $q->whereBetween('date', $range),
            'leaves' => fn ($q) => $q->where('status', 'approved')->where('starts_on', '<=', $range[1])->where('ends_on', '>=', $range[0]),
        ]);

        return $employees->map(function (Employee $employee) use ($dates, $holidays): array {
            $attendances = $employee->attendances->keyBy('date');
            $today = $this->today($employee);
            $totals = ['present' => 0, 'leave' => 0, 'absent' => 0, 'late' => 0];
            $days = [];

            foreach ($dates as $date) {
                $attendance = $attendances->get($date);
                $isOff = $holidays->has($date) || $this->isWeeklyOff($employee, $date);
                $leave = $isOff ? null : $employee->leaves->first(fn ($l) => $l->starts_on <= $date && $l->ends_on >= $date);
                $leaveDays = match (true) { ! $leave => 0, $leave->is_half_day => 0.5, default => 1 };

                $code = match (true) {
                    ! $employee->isEmployedOn($date) => '',
                    $attendance?->status === 'present' => 'P',
                    $attendance?->status === 'half_day' => 'HD',
                    $leaveDays === 1 => 'L',
                    $leaveDays === 0.5 => 'HL',
                    $attendance?->status === 'absent' => 'A',
                    $holidays->has($date) => 'H',
                    $isOff => 'WO',
                    $date >= $today => '',
                    default => 'A',
                };

                if ($code !== '') {
                    $present = match ($code) { 'P' => 1, 'HD' => 0.5, default => 0 };
                    // A day never counts for more than one, so work comes first and leave fills the rest
                    $onLeave = min($leaveDays, 1 - $present);
                    $isDue = $date < $today || $attendance?->status === 'absent';
                    $totals['present'] += $present;
                    $totals['leave'] += $onLeave;
                    $totals['absent'] += in_array($code, ['A', 'HL']) && $isDue ? 1 - $present - $onLeave : 0;
                    $totals['late'] += ($attendance?->late_minutes ?? 0) > 0 ? 1 : 0;
                }

                $days[$date] = ['code' => $code, 'attendance' => $attendance];
            }

            return compact('employee', 'days', 'totals');
        });
    }

    /**
     * Where everyone is on one day, for the day board and the voice assistant.
     *
     * @return Collection<int, array{employee: Employee, status: string, attendance: ?Attendance}>
     */
    public function day(string $date): Collection
    {
        $employees = Employee::where('joined_on', '<=', $date)
            ->where(fn ($q) => $q->whereNull('left_on')->orWhere('left_on', '>=', $date))
            ->with('designation')->orderBy('name')->get();

        return $this->register($employees, substr($date, 0, 7))->toBase()->map(function (array $row) use ($date): array {
            ['code' => $code, 'attendance' => $attendance] = $row['days'][$date];

            return [
                'employee' => $row['employee'],
                'attendance' => $attendance,
                'status' => match (true) {
                    in_array($code, ['P', 'HD']) && $attendance->late_minutes > 0 => 'late',
                    in_array($code, ['P', 'HD']) => 'present',
                    in_array($code, ['L', 'HL']) => 'leave',
                    in_array($code, ['H', 'WO']) => 'off',
                    $code === 'A' => 'absent',
                    default => 'waiting', // today, and not checked in yet
                },
            ];
        });
    }

    public function isWeeklyOff(Employee $employee, string $date): bool
    {
        return in_array((int) date('w', strtotime($date)), array_map('intval', $employee->shift?->weekly_off ?? []), true);
    }

    public function today(Employee $employee): string
    {
        return now($employee->company->timezone)->toDateString();
    }

    /**
     * After midnight on a night shift, the working day is still the day the shift started.
     */
    private function workingDate(Employee $employee): string
    {
        $now = CarbonImmutable::now($employee->company->timezone);
        $shift = $employee->shift;

        return $shift?->isOvernight() && $now->format('H:i') < substr($shift->ends_at, 0, 5)
            ? $now->subDay()->toDateString()
            : $now->toDateString();
    }

    private function calculate(Attendance $attendance, Employee $employee): void
    {
        $in = $attendance->checked_in_at;
        $out = $attendance->checked_out_at;
        $shift = $employee->shift;

        $attendance->worked_minutes = $in && $out ? (int) $in->diffInMinutes($out) : 0;
        $attendance->late_minutes = 0;

        // Work on a day off is never late
        if ($in && $shift && ! $this->isWeeklyOff($employee, $attendance->date)) {
            $late = (int) $shift->startOn($attendance->date, $employee->company->timezone)->diffInMinutes($in, false);
            $attendance->late_minutes = $late > $shift->grace_minutes ? $late : 0;
        }
    }

    private function localTime(string $date, ?string $time, Employee $employee): ?CarbonImmutable
    {
        return $time
            ? CarbonImmutable::parse("$date $time", $employee->company->timezone)->setTimezone(date_default_timezone_get())
            : null;
    }
}
