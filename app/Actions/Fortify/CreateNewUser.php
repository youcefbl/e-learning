<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\NotDisposableEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/** Self-registration creates a student. Teachers and staff are created by an admin. */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class), new NotDisposableEmail],
            'phone' => ['nullable', 'string', 'max:30'],
            'locale' => ['nullable', Rule::in(array_keys(config('taalim.locales')))],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => mb_strtolower($input['email']),
            'phone' => $input['phone'] ?? null,
            'locale' => $input['locale'] ?? app()->getLocale(),
            'password' => $input['password'],
        ]);

        $user->assignRole(User::ROLE_STUDENT);

        return $user;
    }
}
