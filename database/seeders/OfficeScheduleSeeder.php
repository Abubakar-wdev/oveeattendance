<?php

namespace Database\Seeders;

use App\Models\OfficeSchedule;
use Illuminate\Database\Seeder;

class OfficeScheduleSeeder extends Seeder
{
    public function run(): void
    {
        if (OfficeSchedule::query()->exists()) {
            return;
        }

        $defaultStart = config('services.zkteco.office_start_time', '09:00');
        $defaultEnd = config('services.zkteco.office_end_time', '18:00');

        foreach (OfficeSchedule::DAYS as $day => $label) {
            $isWeekday = $day >= 1 && $day <= 5;

            OfficeSchedule::create([
                'team_id' => null,
                'scope_key' => OfficeSchedule::COMPANY_SCOPE_KEY,
                'day_of_week' => $day,
                'is_working_day' => $isWeekday,
                'start_time' => $isWeekday ? $defaultStart : null,
                'end_time' => $isWeekday ? $defaultEnd : null,
            ]);
        }
    }
}
