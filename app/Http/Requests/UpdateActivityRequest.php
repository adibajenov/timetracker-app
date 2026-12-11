<?php

namespace App\Http\Requests;

use App\Enums\Billability;
use App\Models\Activity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('update', $this->route('activity'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Activity $activity */
        $activity = $this->route('activity');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('activities', 'name')->ignore($activity)],
            'default_billability' => ['required', Rule::enum(Billability::class)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'An activity with this name already exists.',
        ];
    }
}
