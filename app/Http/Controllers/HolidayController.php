<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreHolidayRequest;
use App\Http\Requests\ToggleHolidayRequest;
use App\Http\Requests\UpsertCalendarDayRequest;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use App\Services\WorkdayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    public function index(Request $request, WorkdayService $workdayService)
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        $days = $workdayService->calendarDaysForMonth($year, $month);

        return response()->json([
            'success' => true,
            'data' => HolidayResource::collection($days),
            'message' => "Calendar days for {$year}-".str_pad((string) $month, 2, '0', STR_PAD_LEFT),
        ]);
    }

    public function dayInfo(string $date, WorkdayService $workdayService)
    {
        return response()->json([
            'success' => true,
            'data' => $workdayService->dayInfo($date),
            'message' => "Workday info for {$date}",
        ]);
    }

    public function attendanceSummary(string $date, WorkdayService $workdayService)
    {
        return response()->json([
            'success' => true,
            'data' => $workdayService->attendanceSummaryForDate($date),
            'message' => "Attendance summary for {$date}",
        ]);
    }

    public function upsert(UpsertCalendarDayRequest $request, WorkdayService $workdayService): JsonResponse
    {
        return $this->saveCalendarDay($request->validated(), $workdayService);
    }

    public function store(StoreHolidayRequest $request, WorkdayService $workdayService): JsonResponse
    {
        $validated = $request->validated();

        return $this->saveCalendarDay([
            'date' => $validated['date'],
            'type' => $validated['type'] ?? Holiday::TYPE_PUBLIC_HOLIDAY,
            'name' => $validated['name'],
            'team_id' => $validated['team_id'] ?? null,
            'employee_id' => $validated['employee_id'] ?? null,
        ], $workdayService);
    }

    public function toggle(ToggleHolidayRequest $request, WorkdayService $workdayService)
    {
        return response()->json([
            'success' => false,
            'message' => 'Use the calendar form to manage entries',
        ], 422);
    }

    public function destroy(Holiday $holiday)
    {
        $holiday->delete();

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Calendar entry removed',
        ]);
    }

    private function saveCalendarDay(array $validated, WorkdayService $workdayService): JsonResponse
    {
        $date = $validated['date'];

        if (
            $workdayService->isWeekend($date)
            && $validated['type'] === Holiday::TYPE_PUBLIC_HOLIDAY
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Use "Extra Working" to schedule teams or individuals on weekends.',
            ], 422);
        }

        $lookup = [
            'date' => $date,
            'type' => $validated['type'],
        ];

        if ($validated['type'] === Holiday::TYPE_PUBLIC_HOLIDAY) {
            $lookup['team_id'] = null;
            $lookup['employee_id'] = null;
        } elseif (! empty($validated['employee_id'])) {
            $lookup['employee_id'] = $validated['employee_id'];
            $lookup['team_id'] = null;
        } else {
            $lookup['team_id'] = $validated['team_id'];
            $lookup['employee_id'] = null;
        }

        $day = Holiday::updateOrCreate(
            $lookup,
            [
                'name' => $validated['name'],
                'team_id' => $lookup['team_id'],
                'employee_id' => $lookup['employee_id'],
            ]
        );

        $day->load(['team', 'employee']);

        $label = match ($day->type) {
            Holiday::TYPE_WORK_FROM_HOME => 'Work from home',
            Holiday::TYPE_EXTRA_WORKING => 'Extra working day',
            default => 'Public holiday',
        };

        return response()->json([
            'success' => true,
            'data' => new HolidayResource($day),
            'message' => "{$label} saved: {$day->name}",
        ]);
    }
}
