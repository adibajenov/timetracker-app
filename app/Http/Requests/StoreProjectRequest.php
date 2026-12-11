<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('create', Project::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('projects', 'name')->whereNull('parent_id')->whereNull('deleted_at')],
            'is_active' => ['required', 'boolean'],
            'managers' => ['array'],
            'managers.*' => ['integer', Rule::exists('users', 'id')],
            'people' => ['array'],
            'people.*' => ['integer', Rule::exists('users', 'id')],
            'activities' => ['array'],
            'activities.*' => ['integer', Rule::exists('activities', 'id')->where('is_active', true)->where('is_system', false)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'A project with this name already exists.',
        ];
    }
}
