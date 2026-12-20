<?php

namespace App\Services;

use App\Exceptions\AttendanceActionException;
use App\Models\Attendance;
use App\Models\AttendanceOuting;
use App\Models\Employee;
use Carbon\Carbon;

/**
 * The kiosk's four actions and their rules, in one place.
 *
 * Used by the kiosk buttons (time = now) and by the offline sync, which
 * records what happened on a tablet while it had no connection (time =
 * when it happened on the tablet). Each method throws
 * AttendanceActionException with a message for the employee when the
 * action is not allowed.
 */
class AttendanceActions
{
    /** Signing in after this time counts as Late. */
    public const LATE_AFTER = '08:05:00';

    public function signIn(Employee $employee, Carbon $at, ?string $remarks = null): Attendance
    {
        if ($this->attendanceOn($employee, $at)) {
            throw new AttendanceActionException($employee->name . ' has already signed in today.');
        }

        $checkIn = $at->format('H:i:s');

        return Attendance::create([
            'employee_id' => $employee->id,
            'attendance_date' => $at->copy()->startOfDay(),
            'status' => $checkIn <= self::LATE_AFTER ? 'Present' : 'Late',
            'check_in' => $checkIn,
            'sign_in_photo' => null,
            'remarks' => $remarks,
        ]);
    }

    public function signOut(Employee $employee, Carbon $at): Attendance
    {
        $attendance = $this->attendanceOn($employee, $at);

        if (! $attendance) {
            throw new AttendanceActionException($employee->name . ' has not signed in today.');
        }

        if ($attendance->check_out) {
            throw new AttendanceActionException($employee->name . ' has already signed out today.');
        }

        if ($this->activeOuting($attendance)) {
            throw new AttendanceActionException(
                $employee->name . ' is currently out. Please mark Returning first.'
            );
        }

        $attendance->update(['check_out' => $at->format('H:i:s')]);

        return $attendance;
    }

    public function goingOut(Employee $employee, Carbon $at, string $reason): AttendanceOuting
    {
        $attendance = $this->attendanceOn($employee, $at);

        if (! $attendance) {
            throw new AttendanceActionException($employee->name . ' has not signed in today.');
        }

        if ($attendance->check_out) {
            throw new AttendanceActionException($employee->name . ' has already signed out today.');
        }

        if ($this->activeOuting($attendance)) {
            throw new AttendanceActionException($employee->name . ' is already marked as out.');
        }

        return AttendanceOuting::create([
            'attendance_id' => $attendance->id,
            'employee_id' => $employee->id,
            'out_time' => $at->format('H:i:s'),
            'reason' => $reason,
        ]);
    }

    public function returning(Employee $employee, Carbon $at): AttendanceOuting
    {
        $attendance = $this->attendanceOn($employee, $at);

        if (! $attendance) {
            throw new AttendanceActionException($employee->name . ' has no attendance record today.');
        }

        if ($attendance->check_out) {
            throw new AttendanceActionException($employee->name . ' has already signed out today.');
        }

        $outing = AttendanceOuting::where('attendance_id', $attendance->id)
            ->where('employee_id', $employee->id)
            ->whereNull('return_time')
            ->latest('id')
            ->first();

        if (! $outing) {
            throw new AttendanceActionException($employee->name . ' is not currently marked as out.');
        }

        // out_time is stored as H:i:s, so put it on the same day first.
        $outTime = $at->copy()->startOfDay()->setTimeFromTimeString($outing->out_time);

        $outing->update([
            'return_time' => $at->format('H:i:s'),
            'duration_minutes' => (int) round($outTime->diffInMinutes($at)),
        ]);

        return $outing;
    }

    private function attendanceOn(Employee $employee, Carbon $at): ?Attendance
    {
        return Attendance::where('employee_id', $employee->id)
            ->whereDate('attendance_date', $at->toDateString())
            ->first();
    }

    private function activeOuting(Attendance $attendance): ?AttendanceOuting
    {
        return AttendanceOuting::where('attendance_id', $attendance->id)
            ->whereNull('return_time')
            ->latest('id')
            ->first();
    }
}
