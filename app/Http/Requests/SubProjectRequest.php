<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Adds a sub-project to a project, or changes one (name and Active switch only).
 */
class SubProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Project $project */
        $project = $this->route('project');

        return Gate::forUser($this->user())->allows('manageSubProjects', $project);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('projects', 'name')
                    ->where('parent_id', $project->getKey())
                    ->whereNull('deleted_at')
                    ->ignore($this->route('subProject')),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'This project already has a sub-project with this name.',
        ];
    }
}
