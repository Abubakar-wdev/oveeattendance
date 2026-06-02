<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => 'required|date',
            'type' => ['nullable', Rule::in([
                Holiday::TYPE_PUBLIC_HOLIDAY,
                Holiday::TYPE_WORK_FROM_HOME,
                Holiday::TYPE_EXTRA_WORKING,
            ])],
            'name' => 'required|string|max:255',
            'team_id' => 'nullable|integer|exists:teams,id',
            'employee_id' => 'nullable|integer|exists:employees,id',
        ];
    }
}
