<?php

namespace App\Modules\Workflow\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WorkflowDefinitionRequest extends FormRequest
{
    public function messages(): array
    {
        return [
            'stages.*.escalate_after_hours.required_with' => 'Say how many hours past due the stage escalates.',
            'stages.*.escalation_permission_code.required_with' => 'Choose who the stage escalates to.',
            'stages.*.escalation_permission_code.different' => 'Escalate to a different permission than the stage already uses.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('stages') as $i => $stage) {
                if (! empty($stage['escalate_after_hours']) && empty($stage['due_in_hours'])) {
                    $validator->errors()->add("stages.{$i}.due_in_hours", 'A stage that escalates needs a due time.');
                }
            }
        }];
    }

    public function rules(): array
    {
        return [
            'process' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_.-]*$/', 'unique:workflow_definitions,code'],
            'name' => ['required', 'string', 'max:255'],
            'conditions' => ['nullable', 'array'],
            'conditions.*' => ['scalar'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'allow_self_approval' => ['sometimes', 'boolean'],
            'stages' => ['present', 'array', 'max:20'],
            'stages.*.code' => ['required', 'string', 'max:60', 'distinct'],
            'stages.*.name' => ['required', 'string', 'max:255'],
            'stages.*.permission_code' => ['required', 'string', 'exists:permissions,code'],
            'stages.*.due_in_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'stages.*.escalate_after_hours' => ['nullable', 'integer', 'min:1', 'max:8760', 'required_with:stages.*.escalation_permission_code'],
            'stages.*.escalation_permission_code' => ['nullable', 'string', 'exists:permissions,code', 'required_with:stages.*.escalate_after_hours', 'different:stages.*.permission_code'],
            'stages.*.can_return' => ['sometimes', 'boolean'],
            'replaces' => ['nullable', 'integer', 'exists:workflow_definitions,id'],
        ];
    }
}
