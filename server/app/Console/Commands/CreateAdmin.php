<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Service\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create an administrator who can use the admin log in';

    public function handle(UserService $userService): int
    {
        $input = [
            'first_name' => $this->ask('First name'),
            'last_name' => $this->ask('Last name'),
            'email' => mb_strtolower((string) $this->ask('Email')),
            'login_id' => mb_strtolower((string) $this->ask('User ID for the admin log in')),
            'password' => $this->secret('Password (at least 12 characters, letters and numbers)'),
        ];

        $errors = Validator::make($input, [
            'first_name' => ['required', 'max:100'],
            'last_name' => ['required', 'max:100'],
            'email' => ['required', 'email', 'unique:users'],
            'login_id' => ['required', 'max:50', 'alpha_dash:ascii', 'unique:users'],
            'password' => ['required', Password::defaults()],
        ])->errors();

        if ($errors->isNotEmpty()) {
            array_map($this->error(...), $errors->all());

            return self::FAILURE;
        }

        $userService->createUser([...$input, 'role' => UserRole::SuperAdmin->value]);
        $this->info("Administrator \"{$input['login_id']}\" can log in now.");

        return self::SUCCESS;
    }
}
