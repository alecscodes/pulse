<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\InteractsWithTwoFactorState;

class TwoFactorAuthenticationRequest extends FormRequest
{
    use InteractsWithTwoFactorState {
        ensureStateIsValid as ensureSessionStateIsValid;
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Features::enabled(Features::twoFactorAuthentication());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Ensure the two-factor authentication state is valid. A setup left unfinished in an earlier session starts over,
     * otherwise the QR code would disappear as soon as it is asked for.
     */
    public function ensureStateIsValid(): void
    {
        if (
            Fortify::confirmsTwoFactorAuthentication()
            && ! $this->session()->has('two_factor_empty_at')
            && ! $this->user()->hasEnabledTwoFactorAuthentication()
        ) {
            app(DisableTwoFactorAuthentication::class)($this->user());
        }

        $this->ensureSessionStateIsValid();
    }
}
