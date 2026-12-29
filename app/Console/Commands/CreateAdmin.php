<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'adinakoho:admin';

    protected $description = 'Create the single administrator account (there is no public registration).';

    public function handle(): int
    {
        if (DB::table('admin_registry')->where('id', 1)->value('user_id') || User::where('is_admin', true)->exists()) {
            $this->components->error('An administrator already exists. Public administrator registration is disabled.');

            return self::FAILURE;
        }

        $name = $this->ask('Administrator name');
        $email = mb_strtolower(trim((string) $this->ask('Administrator email')));
        $password = $this->secret('Administrator password (12 characters minimum)');

        validator(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ])->validate();

        $created = DB::transaction(function () use ($name, $email, $password) {
            $registry = DB::table('admin_registry')->where('id', 1)->lockForUpdate()->first();
            if (! $registry || $registry->user_id || User::where('is_admin', true)->exists()) return false;
            $user = User::create(['name' => trim($name), 'email' => $email, 'password' => Hash::make($password)]);
            $user->forceFill(['is_admin' => true])->save();
            DB::table('admin_registry')->where('id', 1)->update(['user_id' => $user->id, 'updated_at' => now()]);

            return true;
        });

        if (! $created) {
            $this->components->error('An administrator already exists. Public administrator registration is disabled.');

            return self::FAILURE;
        }

        $this->components->info('Administrator account created. No public registration route is available.');

        return self::SUCCESS;
    }
}
