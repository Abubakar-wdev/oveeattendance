<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertCalendarDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $type = $this->input('type');
        $scopedTypes = [Holiday::TYPE_WORK_FROM_HOME, Holiday::TYPE_EXTRA_WORKING];

        return [
            'date' => 'required|date',
            'type' => ['required', Rule::in([
                Holiday::TYPE_PUBLIC_HOLIDAY,
                Holiday::TYPE_WORK_FROM_HOME,
                Holiday::TYPE_EXTRA_WORKING,
            ])],
            'name' => 'required|string|max:255',
            'team_id' => [
                Rule::requiredIf(in_array($type, $scopedTypes, true) && ! $this->filled('employee_id')),
                'nullable',
                'integer',
                'exists:teams,id',
                'prohibited_if:type,'.Holiday::TYPE_PUBLIC_HOLIDAY,
                'prohibited_if:employee_id,*',
            ],
            'employee_id' => [
                'nullable',
                'integer',
                'exists:employees,id',
                'prohibited_if:type,'.Holiday::TYPE_PUBLIC_HOLIDAY,
            ],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $type = $this->input('type');

            if (! in_array($type, [Holiday::TYPE_WORK_FROM_HOME, Holiday::TYPE_EXTRA_WORKING], true)) {
                return;
            }

            $hasTeam = $this->filled('team_id');
            $hasEmployee = $this->filled('employee_id');

            if ($hasTeam && $hasEmployee) {
                $validator->errors()->add('team_id', 'Choose either a team or an individual employee, not both.');
            }

            if (! $hasTeam && ! $hasEmployee) {
                $validator->errors()->add('team_id', 'Select a team or an individual employee.');
            }
        });
    }
}
