<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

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
        $input['email'] = mb_strtolower(trim($input['email'] ?? ''));

        Validator::make($input, [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
        ], [], [
            'first_name' => 'nombre',
            'last_name' => 'apellido',
        ])->validate();

        return User::create([
            'first_name' => trim($input['first_name']),
            'last_name' => trim($input['last_name']),
            'email' => $input['email'],
            'password' => $input['password'], // el cast "hashed" del modelo aplica el hash
        ]);
    }
}
