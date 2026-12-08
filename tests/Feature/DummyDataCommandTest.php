<?php

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DummyDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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

test('an admin can reset the database and seed dummy data', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->artisan('app:dummy-data', ['--force' => true])
        ->expectsQuestion('Admin email', $admin->email)
        ->expectsQuestion('Password', 'password')
        ->expectsOutputToContain('solomone.tuilagivou@gfinternational.com.au')
        ->expectsOutputToContain('demo.user@gfinternational.com.au')
        ->doesntExpectOutputToContain(DUMMY_TEST_PASSWORD)
        ->assertSuccessful();

    expect(User::count())->toBe(6)
        ->and(User::where('is_admin', true)->count())->toBe(5)
        ->and(User::where('is_admin', false)->count())->toBe(1)
        ->and(Employee::count())->toBe(3)
        ->and(Attendance::distinct()->count('attendance_date'))->toBe(5)
        ->and(Attendance::where('status', 'Late')->count())->toBe(1)
        ->and(Attendance::count())->toBe(14);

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

test('the dummy data seeder is idempotent', function () {
    $this->seed(DummyDataSeeder::class);
    $this->seed(DummyDataSeeder::class);

    expect(User::count())->toBe(6)
        ->and(Employee::count())->toBe(3)
        ->and(Attendance::count())->toBe(14);
});
