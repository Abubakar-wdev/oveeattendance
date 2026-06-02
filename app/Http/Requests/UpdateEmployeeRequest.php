<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEmployeeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'employee_id' => 'string|unique:employees,employee_id,' . $this->employee->id,
            'name' => 'string|max:255',
            'department' => 'nullable|string|max:255',
            'team_id' => 'nullable|integer|exists:teams,id',
            'position' => 'nullable|string|max:255',
            'zk_user_id' => 'nullable|integer|unique:employees,zk_user_id,' . $this->employee->id,
            'email' => 'nullable|email|unique:employees,email,' . $this->employee->id,
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'joining_date' => 'nullable|date',
            'office_start_time' => 'nullable|date_format:H:i',
            'office_end_time' => 'nullable|date_format:H:i',
            'late_grace_minutes' => 'nullable|integer|min:0|max:180',
            'early_grace_minutes' => 'nullable|integer|min:0|max:180',
            'is_active' => 'boolean',
        ];
    }
}
