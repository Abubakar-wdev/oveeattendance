<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateOfficeSchedulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'team_id' => 'nullable|integer|exists:teams,id',
            'schedules' => 'required|array|size:7',
            'schedules.*.day_of_week' => 'required|integer|between:0,6',
            'schedules.*.is_working_day' => 'required|boolean',
            'schedules.*.start_time' => 'nullable|date_format:H:i',
            'schedules.*.end_time' => 'nullable|date_format:H:i',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ($this->input('schedules', []) as $index => $row) {
                if (! ($row['is_working_day'] ?? false)) {
                    continue;
                }

                if (empty($row['start_time']) || empty($row['end_time'])) {
                    $validator->errors()->add(
                        "schedules.{$index}.start_time",
                        'Start and end times are required for working days.'
                    );

                    continue;
                }

                if ($row['start_time'] >= $row['end_time']) {
                    $validator->errors()->add(
                        "schedules.{$index}.end_time",
                        'End time must be after start time.'
                    );
                }
            }
        });
    }
}
