<?php

use App\Models\Attendance;
use App\Models\AttendanceOuting;
use App\Models\Employee;
use App\Models\Site;
use App\Models\User;
use App\Services\FaceMatcher;
use Database\Seeders\DummyDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

const DUMMY_TEST_PASSWORD = 'dummy-test-password';

function setDummyPassword(?string $value): void
{
    config(['app.dummy_data_password' => $value]);
}

beforeEach(function () {
    setDummyPassword(DUMMY_TEST_PASSWORD);
});

test('it refuses to run in production', function () {
    app()['env'] = 'production';

    $this->artisan('app:dummy-data', ['--force' => true])
        ->expectsOutputToContain('disabled in production')
        ->assertFailed();
});

test('it aborts when DUMMY_DATA_PASSWORD is not set', function () {
    setDummyPassword('');

    $this->artisan('app:dummy-data', ['--force' => true])
        ->expectsOutputToContain('DUMMY_DATA_PASSWORD is not set')
        ->assertFailed();
});

test('it aborts after three wrong passwords and changes nothing', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->artisan('app:dummy-data', ['--force' => true])
        ->expectsQuestion('Admin email', $admin->email)
        ->expectsQuestion('Password', 'wrong-1')
        ->expectsQuestion('Admin email', $admin->email)
        ->expectsQuestion('Password', 'wrong-2')
        ->expectsQuestion('Admin email', $admin->email)
        ->expectsQuestion('Password', 'wrong-3')
        ->expectsOutputToContain('Too many failed attempts')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

test('it rejects a valid user who is not an admin', function () {
    $user = User::factory()->create(['is_admin' => false]);

    $this->artisan('app:dummy-data', ['--force' => true])
        ->expectsQuestion('Admin email', $user->email)
        ->expectsQuestion('Password', 'password')
        ->expectsOutputToContain('not an admin')
        ->expectsQuestion('Admin email', $user->email)
        ->expectsQuestion('Password', 'password')
        ->expectsQuestion('Admin email', $user->email)
        ->expectsQuestion('Password', 'password')
        ->assertFailed();
});

test('on an empty users table only a core email with the dummy password is accepted', function () {
    $this->artisan('app:dummy-data')
        ->expectsQuestion('Admin email', 'someone@example.com')
        ->expectsQuestion('Password', DUMMY_TEST_PASSWORD)
        ->expectsQuestion('Admin email', 'sahil.kumar@gfinternational.com.au')
        ->expectsQuestion('Password', DUMMY_TEST_PASSWORD)
        ->expectsConfirmation(
            'This will DELETE ALL DATA in database ['.DB::connection()->getDatabaseName().'] (connection: '.DB::getDefaultConnection().') and replace it with dummy data. Continue?',
            'no'
        )
        ->expectsOutputToContain('Cancelled')
        ->assertSuccessful();

    expect(User::count())->toBe(0);
});

/**
 * A fake 128-number face descriptor, stored the way the app stores one
 * (json_encode'd into the array-cast column, so the column holds a JSON
 * string). Never a real person's face.
 */
function fakeDescriptor(int $seed): string
{
    mt_srand($seed);
    $values = array_map(fn () => round(mt_rand(-1000000, 1000000) / 10000000, 8), range(1, 128));
    mt_srand();

    return json_encode(json_encode($values));
}

/**
 * Insert an employee row directly, so the face column holds exactly the
 * given raw value.
 */
function insertEmployee(string $code, string $name, ?string $descriptor, array $extra = []): void
{
    DB::table('employees')->insert($extra + [
        'employee_code' => $code,
        'name' => $name,
        'department' => 'Dept '.$code,
        'designation' => 'Role '.$code,
        'status' => 'Active',
        'face_descriptor' => $descriptor,
        'face_registered_at' => $descriptor ? '2026-10-07 10:44:39' : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function runDummyData($test, string $email): PendingCommand
{
    return $test->artisan('app:dummy-data', ['--force' => true])
        ->expectsQuestion('Admin email', $email)
        ->expectsQuestion('Password', 'password');
}

test('an admin can reset the database and seed dummy data', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    runDummyData($this, $admin->email)
        ->expectsOutputToContain('solomone.tuilagivou@gfinternational.com.au')
        ->expectsOutputToContain('demo.user@gfinternational.com.au')
        ->doesntExpectOutputToContain(DUMMY_TEST_PASSWORD)
        ->assertSuccessful();

    // Login accounts: 4 core admins + demo admin + demo user.
    expect(User::count())->toBe(6)
        ->and(User::where('is_admin', true)->count())->toBe(5)
        ->and(User::where('is_admin', false)->count())->toBe(1)
        ->and(User::orderBy('email')->pluck('email')->all())->toBe(collect(DummyDataSeeder::logins())->pluck('email')->sort()->values()->all());

    $user = User::where('email', 'adrian.anthony@gfinternational.com.au')->first();
    expect(Hash::check(DUMMY_TEST_PASSWORD, $user->password))->toBeTrue();

    // Exactly one demo login per role (the app's only roles: Admin / User).
    $demoAdmin = User::where('email', 'demo.admin@gfinternational.com.au')->sole();
    $demoUser = User::where('email', 'demo.user@gfinternational.com.au')->sole();

    expect(User::where('email', 'like', 'demo.%')->count())->toBe(2)
        ->and($demoAdmin->is_admin)->toBeTrue()
        ->and($demoUser->is_admin)->toBeFalse()
        ->and($demoAdmin->email_verified_at)->not->toBeNull()
        ->and($demoUser->email_verified_at)->not->toBeNull()
        ->and(Hash::check(DUMMY_TEST_PASSWORD, $demoAdmin->password))->toBeTrue()
        ->and(Hash::check(DUMMY_TEST_PASSWORD, $demoUser->password))->toBeTrue();
});

test('the four kept employees keep identical face data and are recognised', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $faces = [
        'S1' => fakeDescriptor(1),
        'S2' => fakeDescriptor(2),
        'S3' => fakeDescriptor(3),
        'S4' => fakeDescriptor(4),
        'X9' => fakeDescriptor(9),
    ];

    // Odd case/spacing, a middle name and the "Sahil" spelling all match;
    // another Kumar does not.
    insertEmployee('S1', '  SAHIL   kumar ', $faces['S1']);
    insertEmployee('S2', 'Ritish Chand', $faces['S2']);
    insertEmployee('S3', 'Adrian Middle Anthony', $faces['S3']);
    insertEmployee('S4', 'solomone tuilagivou', $faces['S4']);
    insertEmployee('X9', 'Krist Other Kumar', $faces['X9']);

    $before = DB::table('employees')->whereIn('employee_code', ['S1', 'S2', 'S3', 'S4'])
        ->orderBy('employee_code')->get(['employee_code', 'name', 'department', 'designation', 'face_descriptor', 'face_registered_at']);

    runDummyData($this, $admin->email)
        ->expectsOutputToContain('face data kept')
        ->doesntExpectOutputToContain('not found')
        ->doesntExpectOutputToContain('no face data registered')
        ->doesntExpectOutputToContain(substr(json_decode($faces['S1']), 1, 40))
        ->assertSuccessful();

    $after = DB::table('employees')->whereIn('employee_code', ['S1', 'S2', 'S3', 'S4'])
        ->orderBy('employee_code')->get(['employee_code', 'name', 'department', 'designation', 'face_descriptor', 'face_registered_at']);

    expect($after->count())->toBe(4);

    foreach ($before as $i => $row) {
        expect($after[$i]->employee_code)->toBe($row->employee_code)
            ->and($after[$i]->name)->toBe($row->name)
            ->and($after[$i]->department)->toBe($row->department)
            ->and($after[$i]->designation)->toBe($row->designation)
            ->and(hash('sha256', $after[$i]->face_descriptor))->toBe(hash('sha256', $row->face_descriptor))
            ->and(strtotime($after[$i]->face_registered_at))->toBe(strtotime($row->face_registered_at));
    }

    $site = Site::where('code', DummyDataSeeder::SITE['code'])->sole();

    expect(Employee::where('employee_code', 'X9')->exists())->toBeFalse()
        ->and(Employee::count())->toBe(6)
        ->and(Employee::where('site_id', $site->id)->count())->toBe(6);

    // The kiosk's matcher still identifies each of them from their face.
    $matcher = app(FaceMatcher::class);
    $known = $matcher->knownFaces();
    expect($known)->toHaveCount(4);

    foreach (['S1', 'S2', 'S3', 'S4'] as $code) {
        $sample = json_decode(json_decode($faces[$code]), true);
        expect($matcher->identify([$sample], $known)['employee']->employee_code)->toBe($code);
    }
});

test('a missing person or one without a face is warned about but the reset still runs', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    insertEmployee('S1', 'Shahil Kumar', fakeDescriptor(1));
    insertEmployee('S2', 'Ritish Chand', null); // never registered a face
    insertEmployee('S3', 'Adrian Anthony', fakeDescriptor(3));
    // Solomone Tuilagivou is not in the database.

    runDummyData($this, $admin->email)
        ->expectsOutputToContain('Solomone Tuilagivou: not found')
        ->expectsOutputToContain('Ritish Chand: no face data registered')
        ->assertSuccessful();

    $solomone = Employee::where('name', 'Solomone Tuilagivou')->sole();
    $ritish = Employee::where('employee_code', 'S2')->sole();

    expect($solomone->face_descriptor)->toBeNull()
        ->and($solomone->employee_code)->toBe(DummyDataSeeder::KEPT_EMPLOYEES['solomone']['fallback_code'])
        ->and($ritish->face_descriptor)->toBeNull()
        ->and(Employee::count())->toBe(6)
        ->and(Attendance::count())->toBe(29)
        ->and(app(FaceMatcher::class)->knownFaces())->toHaveCount(2);
});

test('the reset still runs when no employees exist at all', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    runDummyData($this, $admin->email)
        ->expectsOutputToContain('Shahil Kumar: not found')
        ->expectsOutputToContain('Ritish Chand: not found')
        ->expectsOutputToContain('Adrian Anthony: not found')
        ->expectsOutputToContain('Solomone Tuilagivou: not found')
        ->assertSuccessful();

    expect(Employee::count())->toBe(6)
        ->and(User::count())->toBe(6);
});

test('six employees get five working days of varied attendance', function () {
    $this->seed(DummyDataSeeder::class);

    $days = array_map(fn ($d) => $d->toDateString(), DummyDataSeeder::workingDays());
    $dates = Attendance::orderBy('attendance_date')->get()
        ->map(fn ($a) => $a->attendance_date->toDateString())->unique()->values()->all();

    expect(Employee::count())->toBe(6)
        ->and(Employee::where('employee_code', 'like', 'DEMO-%')->count())->toBe(2)
        ->and($dates)->toBe($days)
        ->and(Attendance::count())->toBe(29) // 6 x 5, one absence
        ->and(Attendance::where('status', 'Late')->count())->toBe(1)
        ->and(Attendance::where('status', 'Present')->count())->toBe(28)
        ->and(Attendance::where('check_out', '<', '15:00:00')->count())->toBe(1) // early leave
        ->and(AttendanceOuting::count())->toBeGreaterThanOrEqual(1);

    // Exactly one employee has a missing day (absent: no row).
    $perEmployee = Attendance::selectRaw('employee_id, count(*) as days')->groupBy('employee_id')->pluck('days')->map(fn ($n) => (int) $n);
    expect($perEmployee->count())->toBe(6)
        ->and($perEmployee->filter(fn ($n) => $n === 4)->count())->toBe(1)
        ->and($perEmployee->filter(fn ($n) => $n === 5)->count())->toBe(5);

    // Every outing falls inside a worked day.
    foreach (AttendanceOuting::with('attendance')->get() as $outing) {
        expect($outing->employee_id)->toBe($outing->attendance->employee_id)
            ->and($outing->return_time > $outing->out_time)->toBeTrue();
    }
});

test('the dummy data seeder is idempotent', function () {
    insertEmployee('S1', 'Shahil Kumar', fakeDescriptor(1));
    $raw = DB::table('employees')->where('employee_code', 'S1')->value('face_descriptor');

    $this->seed(DummyDataSeeder::class);
    $this->seed(DummyDataSeeder::class);

    expect(User::count())->toBe(6)
        ->and(Employee::count())->toBe(6)
        ->and(Attendance::count())->toBe(29)
        ->and(hash('sha256', DB::table('employees')->where('employee_code', 'S1')->value('face_descriptor')))->toBe(hash('sha256', $raw));
});

/**
 * Sites with gaps in their ids, the lowest one inactive, inserted with
 * explicit ids the same way the reset puts them back.
 */
function insertSites(): array
{
    $sites = [
        ['id' => 3, 'name' => 'Old Depot', 'code' => 'OLD', 'active' => false, 'created_at' => '2026-09-29 10:00:00', 'updated_at' => '2026-10-01 11:00:00'],
        ['id' => 7, 'name' => 'Main Bakery', 'code' => 'MB', 'active' => true, 'created_at' => '2026-09-30 09:00:00', 'updated_at' => '2026-09-30 09:00:00'],
        ['id' => 12, 'name' => 'Dairy Plant', 'code' => 'DP-2', 'active' => true, 'created_at' => '2026-10-02 08:30:00', 'updated_at' => '2026-10-02 08:30:00'],
    ];

    DummyDataSeeder::restoreSites($sites);

    return $sites;
}

test('existing sites are kept with the same ids and the kept people stay on their own site', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $sites = insertSites();

    insertEmployee('S1', 'Shahil Kumar', fakeDescriptor(1), ['site_id' => 12]);
    insertEmployee('S2', 'Ritish Chand', fakeDescriptor(2), ['site_id' => 3]); // inactive, but kept
    insertEmployee('S3', 'Adrian Anthony', fakeDescriptor(3)); // no site
    insertEmployee('S4', 'Solomone Tuilagivou', fakeDescriptor(4), ['site_id' => 7]);
    $faces = DB::table('employees')->orderBy('employee_code')->pluck('face_descriptor', 'employee_code');

    runDummyData($this, $admin->email)
        ->expectsOutputToContain('Site (kept, same id)')
        ->expectsOutputToContain('Dairy Plant')
        ->doesntExpectOutputToContain('Demo Site')
        ->assertSuccessful();

    $after = DB::table('sites')->orderBy('id')->get(['id', 'name', 'code', 'active']);

    expect($after->map(fn ($s) => [(int) $s->id, $s->name, $s->code, (bool) $s->active])->all())
        ->toBe(array_map(fn ($s) => [$s['id'], $s['name'], $s['code'], $s['active']], $sites))
        ->and(Site::where('code', DummyDataSeeder::SITE['code'])->exists())->toBeFalse();

    $siteOf = fn (string $code) => (int) Employee::where('employee_code', $code)->value('site_id');

    // Kept people back on their own site; the one without a site and the
    // fictional employees go to the first active site (7, not inactive 3).
    expect($siteOf('S1'))->toBe(12)
        ->and($siteOf('S2'))->toBe(3)
        ->and($siteOf('S4'))->toBe(7)
        ->and($siteOf('S3'))->toBe(7)
        ->and($siteOf('DEMO-001'))->toBe(7)
        ->and($siteOf('DEMO-002'))->toBe(7)
        ->and(Employee::count())->toBe(6)
        ->and(Attendance::count())->toBe(29);

    foreach ($faces as $code => $raw) {
        expect(hash('sha256', DB::table('employees')->where('employee_code', $code)->value('face_descriptor')))
            ->toBe(hash('sha256', $raw));
    }

    // A site added afterwards gets the next id, not one that is taken.
    expect(Site::create(['name' => 'New Site', 'code' => 'NEW'])->id)->toBe(13);
});

test('a demo site is created only when there were no sites at all', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    runDummyData($this, $admin->email)
        ->expectsOutputToContain('Site (created: there were no sites)')
        ->assertSuccessful();

    $site = Site::sole();

    expect($site->code)->toBe(DummyDataSeeder::SITE['code'])
        ->and((bool) $site->active)->toBeTrue()
        ->and(Employee::where('site_id', $site->id)->count())->toBe(6);
});

test('the seeder puts everyone on the existing first active site and keeps it idempotent', function () {
    insertSites();

    $this->seed(DummyDataSeeder::class);
    $this->seed(DummyDataSeeder::class);

    expect(Site::count())->toBe(3)
        ->and(Employee::where('site_id', 7)->count())->toBe(6);
});
