<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('taalim:create-admin {--email=} {--name=}')]
#[Description('Create the first administrator (or give an existing user the admin role)')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower($this->option('email') ?: text('Email', required: true));
        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            $existing->assignRole(User::ROLE_ADMIN);
            $this->info("{$email} is now an administrator.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: text('Name', required: true);
        $pass = password('Password (at least 10 characters)', required: true);

        $validator = Validator::make(['email' => $email, 'password' => $pass], [
            'email' => ['email'],
            'password' => [Password::min(10)],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $pass]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole(User::ROLE_ADMIN);

        $this->info("Administrator {$email} created. Sign in at ".url('/admin'));

        return self::SUCCESS;
    }
}
