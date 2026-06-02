<?php

namespace App\Http\Controllers;

use App\Http\Resources\AttendanceResource;
use App\Http\Resources\EmployeeResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\EmployeeStatsService;
use Illuminate\Http\Request;

class MyController extends Controller
{
    private function requireEmployeeLink(Request $request): Employee
    {
        $user = $request->user();

        if (! $user->employee_id) {
            abort(response()->json(['message' => 'Unauthorized'], 403));
        }

        return Employee::with('team')->findOrFail($user->employee_id);
    }

    public function getProfile(Request $request)
    {
        $employee = $this->requireEmployeeLink($request);

        return response()->json([
            'success' => true,
            'data' => new EmployeeResource($employee),
            'message' => 'Profile retrieved',
        ]);
    }

    public function updateProfile(Request $request)
    {
        $employee = $this->requireEmployeeLink($request);

        $validated = $request->validate([
            'phone' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:255',
        ]);

        $employee->update($validated);

        return response()->json([
            'success' => true,
            'data' => new EmployeeResource($employee->fresh()->load('team')),
            'message' => 'Profile updated',
        ]);
    }

    public function getAttendance(Request $request)
    {
        $employee = $this->requireEmployeeLink($request);

        $perPage = min(100, max(1, (int) $request->input('limit', 20)));

        $attendance = Attendance::with('employee.team')
            ->where('employee_id', $employee->id)
            ->latest('date')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => AttendanceResource::collection($attendance),
            'meta' => [
                'total' => $attendance->total(),
                'per_page' => $attendance->perPage(),
                'current_page' => $attendance->currentPage(),
                'last_page' => $attendance->lastPage(),
            ],
            'message' => 'Attendance retrieved',
        ]);
    }

    public function getMonthly(Request $request, string $month)
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid month format. Use YYYY-MM.',
            ], 422);
        }

        $employee = $this->requireEmployeeLink($request);

        $attendance = Attendance::with('employee.team')
            ->where('employee_id', $employee->id)
            ->forMonth($month)
            ->orderBy('date')
            ->get();

        return response()->json([
            'success' => true,
            'data' => AttendanceResource::collection($attendance),
            'message' => "Attendance for {$month}",
        ]);
    }

    public function getStats(Request $request, EmployeeStatsService $statsService)
    {
        $employee = $this->requireEmployeeLink($request);
        $month = $request->query('month', now()->format('Y-m'));

        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid month format. Use YYYY-MM.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $statsService->monthlyStats($employee, $month),
            'message' => "Stats for {$month}",
        ]);
    }
}
