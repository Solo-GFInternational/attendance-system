<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\AttendanceOuting;
use App\Models\Employee;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DummyDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Wipes the current database (migrate:fresh) and fills it with dummy data.
 * The four employees in DummyDataSeeder::KEPT_EMPLOYEES are read first and
 * recreated with their face data, so the kiosk still recognises them.
 * Every site is read first too and recreated with the same id, so kiosk
 * tablets (which remember their site by id) keep working.
 * Local/testing only: refuses to run in production, and asks for the
 * email and password of an existing admin before doing anything.
 */
class DummyData extends Command
{
    protected $signature = 'app:dummy-data
                            {--force : Skip the "are you sure" confirmation (the credential check still applies)}';

    protected $description = 'Reset the database and fill it with dummy data (admins, employees, attendance), keeping the existing sites and the registered faces of four real employees';

    private const MAX_ATTEMPTS = 3;

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run: this command wipes the database and is disabled in production.');

            return self::FAILURE;
        }

        $password = config('app.dummy_data_password');

        if (! is_string($password) || $password === '') {
            $this->error('DUMMY_DATA_PASSWORD is not set. Add it to .env (then run "php artisan config:clear" if config is cached) and try again.');

            return self::FAILURE;
        }

        if (! $this->authenticate($password)) {
            $this->error('Too many failed attempts. Nothing was changed.');

            return self::FAILURE;
        }

        $database = DB::connection()->getDatabaseName();
        $connection = DB::getDefaultConnection();

        if (! $this->option('force')
            && ! $this->confirm("This will DELETE ALL DATA in database [{$database}] (connection: {$connection}) and replace it with dummy data. Continue?", false)) {
            $this->info('Cancelled. Nothing was changed.');

            return self::SUCCESS;
        }

        // Read the employees whose faces are kept, and every site, before
        // the wipe. In memory only: face data is never printed, logged or
        // written to a file.
        $kept = DummyDataSeeder::captureKeptEmployees();
        $sites = DummyDataSeeder::captureSites();

        $this->info("Resetting database [{$database}]...");
        $this->call('migrate:fresh', ['--force' => true]);

        // The app has no base/lookup seeder (departments are free text and
        // sites are created by admins), so DummyDataSeeder puts the sites
        // back (same ids), or creates a Demo Site only if there were none.
        // DatabaseSeeder is not run: it only creates a "Test User" with the
        // password "password". The seeder is run here rather than through
        // db:seed so the kept employees and sites can be handed to it.
        $this->info('Seeding dummy data...');
        $seeder = (new DummyDataSeeder)->setContainer($this->laravel)->setCommand($this)
            ->keepEmployees($kept)
            ->keepSites($sites);
        Model::unguarded(fn () => $seeder->__invoke());

        $this->newLine();
        $this->info("Done. Database [{$database}] now contains:");
        $this->table(['Item', 'Count'], [
            ['Users', User::count()],
            ['Sites', Site::count()],
            ['Employees', Employee::count()],
            ['Attendance records', Attendance::count()],
            ['Outings', AttendanceOuting::count()],
        ]);

        $this->table(['Login email', 'Role'], array_map(
            fn (array $user) => [$user['email'], $user['is_admin'] ? 'Admin' : 'User'],
            DummyDataSeeder::logins()
        ));
        $this->line('Password: the value of DUMMY_DATA_PASSWORD in .env.');

        $this->table(
            [$seeder->createdDemoSite() ? 'Site (created: there were no sites)' : 'Site (kept, same id)', 'Code', 'Active', 'Employees'],
            Site::withCount('employees')->orderBy('id')->get()->map(fn (Site $site) => [
                "{$site->id}: {$site->name}",
                $site->code,
                $site->active ? 'Yes' : 'No',
                $site->employees_count,
            ])->all()
        );

        $results = $seeder->keptResults();
        $this->table(['Kept employee (face recognition)', 'Result'], array_map(
            fn (string $name, string $result) => [$name, $result],
            array_keys($results),
            $results
        ));

        foreach ($results as $name => $result) {
            if ($result !== DummyDataSeeder::KEPT_OK) {
                $this->warn("{$name}: {$result}. Created without face data; they must register their face again.");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Ask for an admin's email and password, up to three times.
     * Checked against the current users table with the app's hasher;
     * when that table is missing or empty, only a core account with the
     * DUMMY_DATA_PASSWORD is accepted.
     */
    private function authenticate(string $dummyPassword): bool
    {
        $usersExist = Schema::hasTable('users') && User::query()->exists();

        if (! $usersExist) {
            $this->warn('The users table is missing or empty: sign in with a core account and the DUMMY_DATA_PASSWORD.');
        }

        $coreEmails = array_column(DummyDataSeeder::CORE_USERS, 'email');

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $email = strtolower(trim((string) $this->ask('Admin email')));
            $secret = (string) $this->secret('Password');

            if ($usersExist) {
                $user = User::where('email', $email)->first();

                if ($user && Hash::check($secret, $user->password)) {
                    if ($user->is_admin) {
                        return true;
                    }

                    $this->error('That account is not an admin.');

                    continue;
                }
            } elseif (in_array($email, $coreEmails, true) && hash_equals($dummyPassword, $secret)) {
                return true;
            }

            $remaining = self::MAX_ATTEMPTS - $attempt;
            $this->error('Invalid email or password.'.($remaining ? " {$remaining} attempt(s) left." : ''));
        }

        return false;
    }
}
