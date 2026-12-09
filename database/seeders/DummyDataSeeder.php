<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendanceOuting;
use App\Models\Employee;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Dummy data for local testing: the four core admin logins, two demo
 * logins, six employees and their attendance for the past five working
 * days.
 *
 * Four of the employees are real people whose registered faces are kept
 * across a reset (see KEPT_EMPLOYEES): app:dummy-data reads them with
 * captureKeptEmployees() before migrate:fresh and hands them to
 * keepEmployees(), so they are still recognised at the kiosk afterwards.
 *
 * Sites are kept the same way (captureSites() / keepSites()), with the
 * same ids: a kiosk tablet remembers its site by row id (the kiosk_site
 * cookie, see RestoreKioskSite), so existing tablets keep working. Only
 * when there are no sites at all is the Demo Site (SITE) created.
 *
 * Run by `php artisan app:dummy-data` after migrate:fresh. Not part of
 * DatabaseSeeder's default run. Safe to run again: rows are matched on
 * email / site id or code / employee code / employee + date.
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

    /** Created only when the database has no sites at all. */
    public const SITE = ['name' => 'Demo Site', 'code' => 'DEMO'];

    /**
     * Real employees whose face recognition data survives a reset.
     *
     * A row matches when its name, lower-cased with all spaces removed,
     * starts with one of `first` and ends with `last`, so middle names and
     * odd spacing still match ("Shahil  S. Kumar"). `fallback_code` is only
     * used when the person is not in the database before the reset; they
     * are then created without face data and must register again.
     */
    public const KEPT_EMPLOYEES = [
        'shahil' => ['name' => 'Shahil Kumar', 'first' => ['shahil', 'sahil'], 'last' => 'kumar', 'fallback_code' => 'KEEP-001'],
        'ritish' => ['name' => 'Ritish Chand', 'first' => ['ritish'], 'last' => 'chand', 'fallback_code' => 'KEEP-002'],
        'adrian' => ['name' => 'Adrian Anthony', 'first' => ['adrian'], 'last' => 'anthony', 'fallback_code' => 'KEEP-003'],
        'solomone' => ['name' => 'Solomone Tuilagivou', 'first' => ['solomone'], 'last' => 'tuilagivou', 'fallback_code' => 'KEEP-004'],
    ];

    /**
     * Fictional employees being tracked (not app logins).
     */
    public const EMPLOYEES = [
        ['employee_code' => 'DEMO-001', 'name' => 'Litia Ravouvou', 'department' => 'Production', 'designation' => 'Machine Operator'],
        ['employee_code' => 'DEMO-002', 'name' => 'Daniel Prasad', 'department' => 'Warehouse', 'designation' => 'Forklift Driver'],
    ];

    /** Kept-employee result: face data restored. */
    public const KEPT_OK = 'face data kept';

    /** Kept-employee result: found, but no face was ever registered. */
    public const KEPT_NO_FACE = 'no face data registered';

    /** Kept-employee result: not in the database before the reset. */
    public const KEPT_NOT_FOUND = 'not found';

    /**
     * Attendance per employee for working days 1..5 (oldest first), keyed
     * by KEPT_EMPLOYEES key or fictional employee code.
     * [check_in, check_out, remarks]; null = absent (no row, which is
     * how the kiosk records an absence: the views show "Absent").
     * Status is derived the same way the kiosk does: on time up to 08:05.
     */
    private const SCHEDULE = [
        'shahil' => [
            ['07:56:00', '16:42:00', null],
            ['08:38:00', '17:02:00', 'Late arrival - traffic delay'],
            ['07:53:00', '16:39:00', null],
            ['07:58:00', '16:45:00', null],
            ['07:55:00', '16:40:00', null],
        ],
        'ritish' => [
            ['07:49:00', '16:33:00', null],
            ['07:51:00', '16:36:00', null],
            ['07:47:00', '16:31:00', null],
            ['07:50:00', '13:20:00', 'Left early - medical appointment'],
            ['07:52:00', '16:35:00', null],
        ],
        'adrian' => [
            ['07:44:00', '16:48:00', null],
            ['07:46:00', '16:52:00', null],
            ['07:43:00', '16:47:00', null],
            ['07:45:00', '16:50:00', null],
            ['07:48:00', '16:46:00', null],
        ],
        'solomone' => [
            ['07:52:00', '16:37:00', null],
            ['07:48:00', '16:41:00', null],
            ['07:54:00', '16:34:00', null],
            ['07:50:00', '16:43:00', null],
            ['07:53:00', '16:38:00', null],
        ],
        'DEMO-001' => [
            ['07:57:00', '16:30:00', null],
            ['07:55:00', '16:32:00', null],
            ['07:59:00', '16:31:00', null],
            ['07:56:00', '16:34:00', null],
            null, // absent
        ],
        'DEMO-002' => [
            ['07:58:00', '16:45:00', null],
            ['08:03:00', '16:52:00', null], // within the 08:05 grace: Present
            ['07:57:00', '16:48:00', null],
            ['08:00:00', '16:46:00', null],
            ['07:59:00', '16:47:00', null],
        ],
    ];

    /**
     * Outings, so the outings report has something to show:
     * [schedule key, working day index, out, return, reason].
     * The kiosk only asks for a reason (destination stays empty).
     */
    private const OUTINGS = [
        ['solomone', 2, '12:05:00', '12:35:00', 'Bank errand'],
        ['DEMO-002', 3, '10:15:00', '10:50:00', 'Collect parts from supplier'],
    ];

    /**
     * Kept employees as read by captureKeptEmployees(); null = read them
     * from the current database when the seeder runs.
     *
     * @var array<string, array<string, mixed>|null>|null
     */
    private ?array $kept = null;

    /** @var array<string, string> name => KEPT_* result, for the summary */
    private array $keptResults = [];

    /**
     * Sites as read by captureSites() (raw rows, all columns); null = use
     * whatever sites the database has when the seeder runs.
     *
     * @var array<int, array<string, mixed>>|null
     */
    private ?array $sites = null;

    /** True when the last run created the Demo Site because no sites existed. */
    private bool $createdDemoSite = false;

    /**
     * Recreate these sites, with the same ids (captured before the wipe).
     *
     * @param  array<int, array<string, mixed>>  $sites
     */
    public function keepSites(array $sites): static
    {
        $this->sites = $sites;

        return $this;
    }

    /** Whether the last run had to create the Demo Site. */
    public function createdDemoSite(): bool
    {
        return $this->createdDemoSite;
    }

    /**
     * Use these kept employees (captured before the database was wiped).
     *
     * @param  array<string, array<string, mixed>|null>  $kept
     */
    public function keepEmployees(array $kept): static
    {
        $this->kept = $kept;

        return $this;
    }

    /**
     * What happened to each kept employee in the last run.
     *
     * @return array<string, string> name => KEPT_OK / KEPT_NO_FACE / KEPT_NOT_FOUND
     */
    public function keptResults(): array
    {
        return $this->keptResults;
    }

    public function run(): void
    {
        $password = config('app.dummy_data_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('DUMMY_DATA_PASSWORD is not set in .env.');
        }

        $kept = $this->kept ?? self::captureKeptEmployees();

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

        // Sites first: employees.site_id references them. Sites themselves
        // reference no other table.
        if ($this->sites !== null) {
            self::restoreSites($this->sites);
        }

        $site = $this->defaultSite();

        $employees = []; // schedule key => Employee

        foreach (self::KEPT_EMPLOYEES as $key => $person) {
            $row = $kept[$key] ?? null;
            $ownSite = isset($row['site_id']) ? Site::find((int) $row['site_id']) : null;

            $employees[$key] = $this->restoreKeptEmployee($person, $row, $ownSite ?? $site);
        }

        foreach (self::EMPLOYEES as $data) {
            $employees[$data['employee_code']] = Employee::updateOrCreate(
                ['employee_code' => $data['employee_code']],
                $data + ['site_id' => $site->id, 'status' => 'Active']
            );
        }

        $this->seedAttendance($employees);
    }

    /**
     * The site for the fictional employees and for kept people whose own
     * site is gone: the first active site by id (or, if every site is
     * inactive, the first site by id). Only when there are no sites at all
     * is the Demo Site created.
     */
    private function defaultSite(): Site
    {
        $site = Site::where('active', true)->orderBy('id')->first()
            ?? Site::orderBy('id')->first();

        if ($site) {
            return $site;
        }

        $this->createdDemoSite = true;

        return Site::create(self::SITE + ['active' => true]);
    }

    /**
     * Read every row of the sites table, all columns, in memory only.
     * Never throws: a missing table gives no sites.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function captureSites(): array
    {
        try {
            if (! Schema::hasTable('sites')) {
                return [];
            }

            return DB::table('sites')->orderBy('id')->get()
                ->map(fn ($row) => (array) $row)->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Insert the captured sites with their original ids. A site whose id is
     * already there (a second run) is left as it is. Columns the current
     * schema does not have are dropped.
     *
     * On SQL Server an explicit id needs IDENTITY_INSERT, set on the same
     * connection around the insert (unprepared, so it applies to the
     * session and not just one statement). PostgreSQL's sequence is moved
     * past the highest id afterwards. MySQL/MariaDB and SQLite accept
     * explicit ids and advance their counters by themselves.
     *
     * @param  array<int, array<string, mixed>>  $sites
     */
    public static function restoreSites(array $sites): void
    {
        $columns = Schema::getColumnListing('sites');
        $existing = DB::table('sites')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $rows = [];

        foreach ($sites as $site) {
            if (! isset($site['id']) || in_array((int) $site['id'], $existing, true)) {
                continue;
            }

            $rows[] = array_intersect_key($site, array_flip($columns));
        }

        if ($rows === []) {
            return;
        }

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $table = $connection->getQueryGrammar()->wrapTable('sites');

        if ($driver === 'sqlsrv') {
            $connection->unprepared("SET IDENTITY_INSERT {$table} ON");
        }

        try {
            foreach ($rows as $row) {
                $connection->table('sites')->insert($row);
            }
        } finally {
            if ($driver === 'sqlsrv') {
                $connection->unprepared("SET IDENTITY_INSERT {$table} OFF");
            }
        }

        if ($driver === 'pgsql') {
            $connection->statement(
                "SELECT setval(pg_get_serial_sequence('sites', 'id'), (SELECT MAX(id) FROM {$table}))"
            );
        }
    }

    /**
     * Read the kept employees from the current database, in memory only.
     * Face data is read as the raw column value so it is written back
     * byte for byte. Never throws: a missing table or column, or a person
     * who is not there, gives null for that person.
     *
     * @return array<string, array<string, mixed>|null>
     */
    public static function captureKeptEmployees(): array
    {
        $kept = array_fill_keys(array_keys(self::KEPT_EMPLOYEES), null);

        try {
            if (! Schema::hasTable('employees')) {
                return $kept;
            }

            $wanted = array_intersect(
                ['id', 'employee_code', 'name', 'department', 'designation', 'site_id', 'status', 'face_descriptor', 'face_registered_at'],
                Schema::getColumnListing('employees')
            );

            $rows = DB::table('employees')->orderBy('id')->get($wanted);
        } catch (Throwable) {
            return $kept;
        }

        foreach (self::KEPT_EMPLOYEES as $key => $person) {
            $matches = $rows->filter(fn ($row) => self::nameMatches((string) $row->name, $person));

            // Prefer a row that has a registered face, then the oldest.
            $row = $matches->first(fn ($row) => self::hasFace($row->face_descriptor ?? null))
                ?? $matches->first();

            if ($row) {
                $kept[$key] = [
                    'employee_code' => $row->employee_code,
                    'name' => $row->name,
                    'department' => $row->department ?? null,
                    'designation' => $row->designation ?? null,
                    'site_id' => $row->site_id ?? null,
                    'status' => $row->status ?? 'Active',
                    'face_descriptor' => $row->face_descriptor ?? null,
                    'face_registered_at' => $row->face_registered_at ?? null,
                ];
            }
        }

        return $kept;
    }

    /**
     * Name match: case- and space-insensitive, first name (any accepted
     * spelling) at the start and surname at the end.
     *
     * @param  array{first: array<int, string>, last: string}  $person
     */
    public static function nameMatches(string $name, array $person): bool
    {
        $compact = preg_replace('/\s+/u', '', mb_strtolower($name));

        if (! str_ends_with($compact, $person['last'])) {
            return false;
        }

        foreach ($person['first'] as $first) {
            if (str_starts_with($compact, $first)) {
                return true;
            }
        }

        return false;
    }

    private static function hasFace(mixed $descriptor): bool
    {
        return is_string($descriptor) && trim($descriptor) !== '' && strtolower(trim($descriptor)) !== 'null';
    }

    /**
     * Recreate one kept employee on the given site. Face data is written as
     * the raw column value (not through the model's array cast) so it stays
     * byte-for-byte identical to what was read.
     *
     * @param  array<string, mixed>|null  $row
     */
    private function restoreKeptEmployee(array $person, ?array $row, Site $site): Employee
    {
        if ($row === null) {
            $this->keptResults[$person['name']] = self::KEPT_NOT_FOUND;

            return Employee::updateOrCreate(
                ['employee_code' => $person['fallback_code']],
                ['name' => $person['name'], 'site_id' => $site->id, 'status' => 'Active']
            );
        }

        $employee = Employee::updateOrCreate(
            ['employee_code' => $row['employee_code']],
            [
                'name' => $row['name'],
                'department' => $row['department'],
                'designation' => $row['designation'],
                'status' => $row['status'] ?: 'Active',
                'site_id' => $site->id,
            ]
        );

        $hasFace = self::hasFace($row['face_descriptor']);

        DB::table('employees')->where('id', $employee->id)->update([
            'face_descriptor' => $hasFace ? $row['face_descriptor'] : null,
            'face_registered_at' => $hasFace ? $row['face_registered_at'] : null,
        ]);

        $this->keptResults[$person['name']] = $hasFace ? self::KEPT_OK : self::KEPT_NO_FACE;

        return $employee;
    }

    /**
     * @param  array<string, Employee>  $employees  schedule key => employee
     */
    private function seedAttendance(array $employees): void
    {
        $days = self::workingDays();
        $officialStart = '08:05:00';

        foreach (self::SCHEDULE as $key => $slots) {
            $employee = $employees[$key];

            foreach ($slots as $i => $slot) {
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

                foreach (self::OUTINGS as [$outingKey, $day, $outTime, $returnTime, $reason]) {
                    if ($outingKey !== $key || $day !== $i) {
                        continue;
                    }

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
