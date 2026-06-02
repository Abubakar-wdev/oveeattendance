<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarkAbsentRequest;
use App\Http\Requests\StoreManualAttendanceRequest;
use App\Http\Requests\UpdateAttendanceStatusRequest;
use App\Http\Requests\UpdateAttendanceTimesRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AttendanceCalculationService;
use App\Services\WorkdayService;
use App\Services\ZKTecoService;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    /**
     * Sync attendance from ZKTeco machine.
     *
     * @param  \App\Services\ZKTecoService  $zkTecoService
     * @return \Illuminate\Http\JsonResponse
     */
    public function sync(ZKTecoService $zkTecoService)
    {
        $result = $zkTecoService->syncTodayWithRealtime(25);
        $count = (int) ($result['synced_count'] ?? 0);
        $captured = (int) ($result['realtime']['captured_count'] ?? 0);

        return response()->json([
            'success' => true,
            'data' => [
                'synced_count' => $count,
                'bulk_synced_count' => $result['bulk_synced_count'] ?? 0,
                'realtime_captured' => $captured,
                'synced_at' => now(),
            ],
            'message' => $count > 0
                ? "Synced $count punch(es) for today"
                : 'No new punches captured. Keep `php artisan attendance:listen` running on the office network so check-out punches are saved, then scan out again.',
        ]);
    }

    /**
     * List ZKTeco device enrolled users (match user_id to employee zk_user_id).
     */
    public function deviceUsers(ZKTecoService $zkTecoService)
    {
        return response()->json([
            'success' => true,
            'data' => $zkTecoService->getDeviceUsers(),
            'message' => 'Device users retrieved',
        ]);
    }

    /**
     * Listen for realtime punches for a short window and persist them.
     */
    public function syncRealtime(Request $request, ZKTecoService $zkTecoService)
    {
        $seconds = (int) $request->query('seconds', 20);
        $result = $zkTecoService->syncRealtime($seconds);

        return response()->json([
            'success' => true,
            'data' => [
                'listened_seconds' => max(5, min(60, $seconds)),
                'captured_count' => $result['captured_count'] ?? 0,
                'synced_count' => $result['synced_count'] ?? 0,
                'synced_at' => now(),
                'captured_logs' => $result['captured_logs'] ?? [],
            ],
            'message' => 'Realtime sync completed',
        ]);
    }

    /**
     * Get attendance for a specific date.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $date
     * @return \Illuminate\Http\JsonResponse
     */
    public function byDate(Request $request, $date)
    {
        $attendance = Attendance::with('employee.team')
            ->forDate($date)
            ->get();

        return response()->json([
            'success' => true,
            'data' => AttendanceResource::collection($attendance),
            'message' => "Attendance for $date",
        ]);
    }

    /**
     * Get attendance for a specific employee (last 30 records).
     *
     * @param  int  $employeeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function byEmployee(Request $request, $employeeId)
    {
        $user = $request->user();

        if ($user->isEmployee() && $user->employee_id) {
            $allowedId = (string) $user->employee_id;
            if ((string) $employeeId !== $allowedId) {
                $linked = Employee::find($user->employee_id);
                if (! $linked || (string) $employeeId !== (string) $linked->zk_user_id) {
                    return response()->json(['message' => 'Unauthorized'], 403);
                }
            }
        }

        $employee = Employee::query()
            ->where('id', $employeeId)
            ->orWhere('zk_user_id', $employeeId)
            ->first();

        if (! $employee) {
            return response()->json([
                'success' => true,
                'data' => [],
                'message' => "No employee found for identifier $employeeId",
            ]);
        }

        $query = Attendance::with('employee.team')
            ->where('employee_id', $employee->id);

        if ($month = $request->query('month')) {
            $query->forMonth($month)->orderBy('date');
        } else {
            $query->latest('date');
        }

        if ($limit = $request->query('limit')) {
            $query->limit(min(100, max(1, (int) $limit)));
        } elseif (! $request->query('month')) {
            $query->take(30);
        }

        $attendance = $query->get();

        return response()->json([
            'success' => true,
            'data' => AttendanceResource::collection($attendance),
            'message' => $request->query('month')
                ? "Attendance for employee $employeeId in {$request->query('month')}"
                : "Attendance records for employee $employeeId",
        ]);
    }

    /**
     * Get monthly attendance.
     *
     * @param  string  $month
     * @return \Illuminate\Http\JsonResponse
     */
    public function monthly($month)
    {
        $attendance = Attendance::with('employee')
            ->forMonth($month)
            ->get();

        return response()->json([
            'success' => true,
            'data' => AttendanceResource::collection($attendance),
            'message' => "Attendance for month $month",
        ]);
    }

    /**
     * Mark absent for employees without attendance.
     *
     * @param  \App\Http\Requests\MarkAbsentRequest  $request
     * @return \Illuminate\Http\JsonResponse
     */
    /**
     * Admin override for attendance status (e.g. Full Day vs Half Day).
     */
    public function updateStatus(UpdateAttendanceStatusRequest $request, Attendance $attendance)
    {
        $attendance->update([
            'status' => $request->validated('status'),
            'status_manual' => true,
        ]);

        return response()->json([
            'success' => true,
            'data' => new AttendanceResource($attendance->load('employee.team')),
            'message' => 'Attendance status updated',
        ]);
    }

    /**
     * Admin/HR manual correction for check-in and/or check-out times.
     */
    public function updateTimes(
        UpdateAttendanceTimesRequest $request,
        Attendance $attendance,
        AttendanceCalculationService $calculationService,
    ) {
        $attendance = $calculationService->applyManualTimes(
            $attendance->load('employee'),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'data' => new AttendanceResource($attendance),
            'message' => 'Attendance times updated',
        ]);
    }

    /**
     * Create or update attendance for an employee on a date (manual correction).
     */
    public function storeManual(
        StoreManualAttendanceRequest $request,
        AttendanceCalculationService $calculationService,
    ) {
        $validated = $request->validated();
        $employee = Employee::findOrFail($validated['employee_id']);

        $attendance = Attendance::firstOrNew([
            'employee_id' => $employee->id,
            'date' => $validated['date'],
        ]);

        $isNew = ! $attendance->exists;

        $attendance->zk_user_id = $employee->zk_user_id;
        $attendance->setRelation('employee', $employee);

        $payload = [];
        if (array_key_exists('check_in', $validated)) {
            $payload['check_in'] = $validated['check_in'];
        }
        if (array_key_exists('check_out', $validated)) {
            $payload['check_out'] = $validated['check_out'];
        }

        $attendance = $calculationService->applyManualTimes($attendance, $payload);

        return response()->json([
            'success' => true,
            'data' => new AttendanceResource($attendance),
            'message' => 'Manual attendance saved',
        ], $isNew ? 201 : 200);
    }

    public function markAbsent(MarkAbsentRequest $request, WorkdayService $workdayService)
    {
        $date = $request->validated('date');

        $activeEmployees = Employee::active()->get();
        $count = 0;
        $skippedWfh = 0;

        foreach ($activeEmployees as $employee) {
            if (! $workdayService->isWorkingDayForEmployee($date, $employee)) {
                if ($workdayService->isWorkFromHomeForEmployee($date, $employee)) {
                    $skippedWfh++;
                    Attendance::where('employee_id', $employee->id)
                        ->whereDate('date', $date)
                        ->where('status', 'Absent')
                        ->delete();
                }
                continue;
            }

            $exists = Attendance::where('employee_id', $employee->id)
                ->whereDate('date', $date)
                ->exists();

            if (!$exists) {
                Attendance::create([
                    'employee_id' => $employee->id,
                    'date' => $date,
                    'status' => 'Absent',
                ]);
                $count++;
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'marked_absent_count' => $count,
                'skipped_work_from_home' => $skippedWfh,
            ],
            'message' => "Marked $count employees as absent ($skippedWfh on work-from-home)",
        ]);
    }
}
