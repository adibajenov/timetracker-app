<?php

namespace App\Http\Requests\Profile;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * Changing the email (the login) asks for the current password.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $emailChanged = Str::lower((string) $this->input('email')) !== Str::lower($this->user()->email);

        return [
            ...$this->profileRules($this->user()->id),
            'current_password' => $emailChanged ? ['required', 'current_password'] : ['nullable'],
        ];
    }
}
