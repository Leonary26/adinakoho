<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Throwable;

class CreateAdmin extends Command
{
    protected $signature = 'adinakoho:admin {--check : Report schema and administrator status without changing data} {--reset-password : Explicitly authorize changing the password of the named existing administrator}';

    protected $description = 'Safely create the initial administrator or explicitly reset an existing administrator password.';

    public function handle(): int
    {
        if ($this->option('check') && $this->option('reset-password')) {
            $this->components->error('Choose either --check or --reset-password.');

            return self::FAILURE;
        }

        if ($this->option('check')) {
            return $this->checkStatus();
        }

        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'is_admin') || ! Schema::hasTable('admin_registry')) {
            $this->components->error('Required administrator tables or columns are missing. Apply the pending application migrations first.');

            return self::FAILURE;
        }

        return $this->option('reset-password') ? $this->resetPassword() : $this->createIfMissing();
    }

    private function checkStatus(): int
    {
        $usersTable = Schema::hasTable('users');
        $adminColumn = $usersTable && Schema::hasColumn('users', 'is_admin');
        $registryTable = Schema::hasTable('admin_registry');
        $schemaReady = $usersTable && $adminColumn && $registryTable
            && Schema::hasColumn('users', 'email') && Schema::hasColumn('users', 'password');

        $this->line('Default guard is web: '.(config('auth.defaults.guard') === 'web' ? 'yes' : 'no'));
        $this->line('Guard web configured: '.(config('auth.guards.web.driver') === 'session' ? 'yes' : 'no'));
        $this->line('Provider users configured: '.(config('auth.guards.web.provider') === 'users' ? 'yes' : 'no'));
        $this->line('Provider model is App\\Models\\User: '.(config('auth.providers.users.model') === User::class ? 'yes' : 'no'));
        $this->line('Required users/is_admin/admin_registry schema: '.($schemaReady ? 'present' : 'missing'));

        if (! $schemaReady) {
            return self::FAILURE;
        }

        $admins = User::where('is_admin', true)->count();
        $registeredId = DB::table('admin_registry')->where('id', 1)->value('user_id');
        $registeredAdmin = $registeredId && User::whereKey($registeredId)->where('is_admin', true)->exists();
        $this->line('Administrator account exists: '.($admins > 0 ? 'yes' : 'no'));
        $this->line('Registry points to an administrator: '.($registeredAdmin ? 'yes' : 'no'));

        return self::SUCCESS;
    }

    private function createIfMissing(): int
    {
        $name = trim((string) $this->ask('Administrator name'));
        $email = mb_strtolower(trim((string) $this->ask('Administrator email')));

        validator(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
        ])->validate();

        $existing = User::where('email', $email)->first();
        if ($existing) {
            if (! $existing->is_admin) {
                $this->components->error('That email belongs to a non-administrator account. No data was changed.');

                return self::FAILURE;
            }

            $this->components->info('The administrator account already exists. No data was changed.');

            return self::SUCCESS;
        }

        if (User::where('is_admin', true)->exists()) {
            $this->components->error('An administrator already exists. No account was created.');

            return self::FAILURE;
        }

        $password = $this->secret('Administrator password (12 characters minimum)');
        validator(['password' => $password], [
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        try {
            $created = DB::transaction(function () use ($name, $email, $password): bool {
                $registry = DB::table('admin_registry')->where('id', 1)->lockForUpdate()->first();
                if (! $registry || $registry->user_id || User::where('is_admin', true)->exists() || User::where('email', $email)->exists()) {
                    return false;
                }

                $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
                $user->forceFill(['is_admin' => true])->save();
                DB::table('admin_registry')->where('id', 1)->update(['user_id' => $user->id, 'updated_at' => now()]);

                return true;
            });
        } catch (Throwable) {
            // Database exception messages can include connection details or query bindings.
            $this->components->error('The administrator could not be created. Check the database connection and schema.');

            return self::FAILURE;
        }

        if (! $created) {
            $this->components->error('An administrator or matching account appeared during this operation. No account was created.');

            return self::FAILURE;
        }

        $this->components->info('Administrator account created.');

        return self::SUCCESS;
    }

    private function resetPassword(): int
    {
        $email = mb_strtolower(trim((string) $this->ask('Existing administrator email')));
        validator(compact('email'), ['email' => ['required', 'email:rfc', 'max:255']])->validate();

        $admin = User::where('email', $email)->where('is_admin', true)->first();
        if (! $admin) {
            $this->components->error('No administrator with that email was found. No data was changed.');

            return self::FAILURE;
        }

        if (! $this->confirm('Reset the password for this existing administrator?', false)) {
            $this->components->info('Cancelled. No data was changed.');

            return self::SUCCESS;
        }

        $password = $this->secret('New administrator password (12 characters minimum)');
        $confirmation = $this->secret('Confirm new administrator password');
        if (! is_string($password) || ! hash_equals($password, (string) $confirmation)) {
            $this->components->error('The passwords did not match. No data was changed.');

            return self::FAILURE;
        }

        validator(['password' => $password], [
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        $admin->forceFill(['password' => Hash::make($password)])->save();
        $this->components->info('The existing administrator password was reset.');

        return self::SUCCESS;
    }
}
