<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendanceOuting;
use App\Models\Employee;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dummy data for local testing: the four core admin logins, one site,
 * three employees and their attendance for the past five working days.
 *
 * Run by `php artisan app:dummy-data` after migrate:fresh. Not part of
 * DatabaseSeeder's default run. Safe to run again: rows are matched on
 * email / site code / employee code / employee + date.
 */
class DummyDataSeeder extends Seeder
{
    /**
     * App login accounts (admins), created every time.
     */
    public const CORE_USERS = [
        ['name' => 'Solomone Tuilagivou', 'email' => 'solomone.tuilagivou@gfinternational.com.au'],
        ['name' => 'Sahil Kumar', 'email' => 'sahil.kumar@gfinternational.com.au'],
        ['name' => 'Ritish Chand', 'email' => 'ritish.chand@gfinternational.com.au'],
        ['name' => 'Adrian Anthony', 'email' => 'adrian.anthony@gfinternational.com.au'],
    ];

    /**
     * One demo login per role the app has. The only role mechanism is
     * users.is_admin (Admin / User); there are no kiosk or site-scoped logins.
     */
    public const ROLE_USERS = [
        ['name' => 'Demo Admin', 'email' => 'demo.admin@gfinternational.com.au', 'is_admin' => true],
        ['name' => 'Demo User', 'email' => 'demo.user@gfinternational.com.au', 'is_admin' => false],
    ];

    public const SITE = ['name' => 'Demo Site', 'code' => 'DEMO'];

    /**
     * Fictional employees being tracked (not app logins).
     */
    public const EMPLOYEES = [
        ['employee_code' => 'DEMO-001', 'name' => 'Litia Ravouvou', 'department' => 'Production', 'designation' => 'Machine Operator'],
        ['employee_code' => 'DEMO-002', 'name' => 'Daniel Prasad', 'department' => 'Warehouse', 'designation' => 'Forklift Driver'],
        ['employee_code' => 'DEMO-003', 'name' => 'Grace Whitfield', 'department' => 'Quality Assurance', 'designation' => 'QA Technician'],
    ];

    /**
     * Attendance per employee for working days 1..5 (oldest first).
     * [check_in, check_out, remarks]; null = absent (no row, which is
     * how the kiosk records an absence: the views show "Absent").
     * Status is derived the same way the kiosk does: on time up to 08:05.
     */
    private const SCHEDULE = [
        'DEMO-001' => [
            ['07:52:00', '16:34:00', null],
            ['07:48:00', '16:41:00', null],
            ['07:55:00', '16:30:00', null],
            ['07:50:00', '16:38:00', null],
            null, // absent
        ],
        'DEMO-002' => [
            ['07:58:00', '16:45:00', null],
            ['08:01:00', '16:52:00', null],
            ['08:42:00', '17:05:00', 'Late arrival - traffic delay'],
            ['07:57:00', '16:48:00', null],
            ['07:59:00', '16:46:00', null],
        ],
        'DEMO-003' => [
            ['07:45:00', '16:31:00', null],
            ['07:47:00', '16:33:00', null],
            ['07:44:00', '16:36:00', null],
            ['07:49:00', '13:15:00', 'Left early - medical appointment'],
            ['07:46:00', '16:32:00', null],
        ],
    ];

    /**
     * One lunchtime outing, so the outings report has something to show:
     * [employee code, working day index, out, return, reason].
     */
    private const OUTING = ['DEMO-001', 1, '12:10:00', '12:40:00', 'Bank errand'];

    public function run(): void
    {
        $password = config('app.dummy_data_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('DUMMY_DATA_PASSWORD is not set in .env.');
        }

        foreach (self::logins() as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => $password, // hashed by the model's cast
                    'is_admin' => $user['is_admin'],
                ]
            )->forceFill(['email_verified_at' => now()])->save();
        }

        $site = Site::updateOrCreate(
            ['code' => self::SITE['code']],
            ['name' => self::SITE['name'], 'active' => true]
        );

        $days = self::workingDays();
        $officialStart = '08:05:00';

        foreach (self::EMPLOYEES as $data) {
            $employee = Employee::updateOrCreate(
                ['employee_code' => $data['employee_code']],
                $data + ['site_id' => $site->id, 'status' => 'Active']
            );

            foreach (self::SCHEDULE[$data['employee_code']] as $i => $slot) {
                if ($slot === null) {
                    continue;
                }

                [$in, $out, $remarks] = $slot;

                $attendance = Attendance::updateOrCreate(
                    ['employee_id' => $employee->id, 'attendance_date' => $days[$i]->toDateString()],
                    [
                        'status' => $in <= $officialStart ? 'Present' : 'Late',
                        'check_in' => $in,
                        'check_out' => $out,
                        'remarks' => $remarks,
                    ]
                );

                [$code, $day, $outTime, $returnTime, $reason] = self::OUTING;

                if ($code === $data['employee_code'] && $day === $i) {
                    AttendanceOuting::updateOrCreate(
                        ['attendance_id' => $attendance->id, 'out_time' => $outTime],
                        [
                            'employee_id' => $employee->id,
                            'return_time' => $returnTime,
                            'duration_minutes' => (int) Carbon::parse($outTime)->diffInMinutes(Carbon::parse($returnTime)),
                            'reason' => $reason,
                        ]
                    );
                }
            }
        }
    }

    /**
     * Every login the seeder creates: the core admins, then one per role.
     *
     * @return array<int, array{name: string, email: string, is_admin: bool}>
     */
    public static function logins(): array
    {
        return array_merge(
            array_map(fn (array $user) => $user + ['is_admin' => true], self::CORE_USERS),
            self::ROLE_USERS
        );
    }

    /**
     * The five weekdays before today, oldest first.
     *
     * @return array<int, Carbon>
     */
    public static function workingDays(): array
    {
        $days = [];
        $day = Carbon::today();

        while (count($days) < 5) {
            $day = $day->copy()->subDay();

            if ($day->isWeekday()) {
                array_unshift($days, $day);
            }
        }

        return $days;
    }
}
