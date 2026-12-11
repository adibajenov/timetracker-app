<?php

namespace App\Http\Requests;

use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Adds a time entry, or changes one. The person the time is for is the signed-in person,
 * or anyone when an Admin enters it for them.
 */
class SaveTimeEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('manageTime', $this->person());
    }

    /**
     * A blank hours or minutes box counts as zero, so "2 h" and "45 min" can be typed alone.
     */
    protected function prepareForValidation(): void
    {
        foreach (['hours', 'minutes'] as $field) {
            if ($this->input($field) === null || $this->input($field) === '') {
                $this->merge([$field => 0]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', Rule::in(['dashboard'])],
            'date' => ['required', 'date_format:Y-m-d'],
            'project_id' => ['required', 'integer'],
            'sub_project_id' => ['nullable', 'integer'],
            'activity_id' => ['required', 'integer'],
            'hours' => ['required', 'integer', 'min:0', 'max:24'],
            'minutes' => ['required', 'integer', 'min:0', 'max:59'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'overtime_confirmed' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.*' => 'Choose a valid date.',
            'hours.*' => 'Enter whole hours, from 0 to 24.',
            'minutes.*' => 'Enter whole minutes, from 0 to 59.',
            'project_id.required' => 'Choose a project.',
            'activity_id.required' => 'Choose an activity.',
        ];
    }

    /**
     * The person the time is for.
     */
    public function person(): User
    {
        $entry = $this->route('entry');

        if ($entry instanceof TimeEntry) {
            return $entry->user;
        }

        return $this->filled('user_id') ? User::findOrFail($this->integer('user_id')) : $this->user();
    }
}
