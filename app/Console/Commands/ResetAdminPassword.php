<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ResetAdminPassword extends Command
{
    protected $signature = 'adinakoho:admin:password';

    protected $description = 'Reset the existing administrator password without creating another account.';

    public function handle(): int
    {
        $adminId = DB::table('admin_registry')->where('id', 1)->value('user_id');
        $admin = $adminId ? User::whereKey($adminId)->where('is_admin', true)->first() : null;
        if (! $admin) {
            $this->components->error('No registered administrator was found.');

            return self::FAILURE;
        }

        $password = $this->secret('Administrator password (12 characters minimum)');
        $confirmation = $this->secret('Confirm administrator password');
        if (! is_string($password) || ! hash_equals($password, (string) $confirmation)) {
            $this->components->error('The passwords did not match. The account was not changed.');

            return self::FAILURE;
        }

        validator(['password' => $password], [
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        $admin->forceFill(['password' => Hash::make($password)])->save();
        $this->components->info('The existing administrator password was reset. No account was created.');

        return self::SUCCESS;
    }
}
