<?php

namespace App\Actions\Fortify;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user. One at a time, so that only one can be the first.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        return Cache::lock('registration', 10)->block(10, fn () => $this->register($input));
    }

    /**
     * Validate the input and save the user.
     *
     * @param  array<string, string>  $input
     */
    private function register(array $input): User
    {
        // Check if registration is allowed
        if (! Setting::isRegistrationAllowed()) {
            throw ValidationException::withMessages([
                'email' => __('Registration is currently disabled.'),
            ]);
        }

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ])->validate();

        // The first user becomes the administrator
        $isFirstUser = User::count() === 0;

        $user = new User([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        $user->is_admin = $isFirstUser;
        $user->save();

        // Automatically disable registration after first user is created
        if ($isFirstUser) {
            Setting::set('registration_enabled', '0');
        }

        return $user;
    }
}
