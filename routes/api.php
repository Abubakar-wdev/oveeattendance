<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\OfficeScheduleController;
use App\Http\Controllers\MyController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\WfhController;
use App\Services\ZKTecoService;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/health', function () {
    return response()->json([
        'status'    => 'ok',
        'service'   => 'zk-attendance-backend',
        'timestamp' => now()->toISOString(),
    ]);
});

Route::get('/zk-deep-debug', function () {
    $ip   = config('services.zkteco.ip');
    $port = (int) config('services.zkteco.port');

    $zk = new \Mithun\PhpZkteco\Libs\ZKTeco(
        host:     $ip,
        port:     $port,
        protocol: 'tcp'
    );

    if (!$zk->connect()) {
        return response()->json([
            'connected' => false,
            'error'     => "Unable to connect to {$ip}:{$port}",
        ]);
    }

    $safe = static function (callable $fn) {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    };

    $zk->disableDevice();

    $memoryInfo = $safe(fn () => $zk->getMemoryInfo());
    $users      = $safe(fn () => $zk->getUsers());
    $attendance = $safe(fn () => $zk->getAttendances(null, 5));

    $device = [
        'serial_number' => $safe(fn () => $zk->serialNumber()),
        'device_name'   => $safe(fn () => $zk->deviceName()),
        'firmware'      => $safe(fn () => $zk->fmVersion()),
        'platform'      => $safe(fn () => $zk->platform()),
    ];

    $zk->enableDevice();
    $zk->disconnect();

    $userList    = is_array($users) ? $users : [];
    $attList     = is_array($attendance) ? $attendance : [];
    $memoryOk    = is_object($memoryInfo);

    return response()->json([
        'connected'        => true,
        'ip'               => $ip,
        'port'             => $port,
        'device'           => $device,
        'memory_info'      => $memoryOk ? $memoryInfo : false,
        'memory_info_note' => $memoryOk
            ? null
            : 'Device did not return valid storage stats (common on some firmware). Use user_count / attendance_count below.',
        'user_count'       => count($userList),
        'users_sample'     => array_slice($userList, 0, 3),
        'attendance_count' => count($attList),
        'attendance_sample'=> array_slice($attList, 0, 3),
        'hints'            => [
            'attendance_count_0' => count($attList) === 0
                ? 'No punches read from device — confirm logs exist on the device screen, punch a test scan, or try GET /api/zk-attendance-raw'
                : null,
        ],
    ]);
});
Route::get('/zk-test', function (ZKTecoService $zk) {
    $diagnosis = $zk->diagnoseConnection();

    if ($diagnosis['connected']) {
        return response()->json([
            'status' => '✅ Connected!',
            'device' => $zk->getDeviceInfo(),
            'diagnosis' => $diagnosis,
        ]);
    }

    return response()->json([
        'status' => '❌ Connection failed',
        'diagnosis' => $diagnosis,
    ], 503);
});

Route::get('/zk-attendance-raw', function () {
    $ip   = config('services.zkteco.ip');
    $port = (int) config('services.zkteco.port');

    $zk = new \Mithun\PhpZkteco\Libs\ZKTeco(
        host:     $ip,
        port:     $port,
        protocol: 'tcp'
    );

    if (!$zk->connect()) {
        return response()->json(['error' => 'Connection failed']);
    }

    // Disable device before reading (required by some firmware)
    $zk->disableDevice();

    $users      = $zk->getUsers();
    $attendance = $zk->getAttendances();

    // Re-enable device after reading
    $zk->enableDevice();
    $zk->disconnect();

    return response()->json([
        'protocol'          => 'tcp',
        'user_count'        => count($users),
        'attendance_count'  => is_array($attendance) ? count($attendance) : 'false/corrupted: ' . var_export($attendance, true),
        'attendance_sample' => is_array($attendance) ? array_slice($attendance, 0, 5) : [],
    ]);
});

Route::get('/zk-realtime-test', function () {
    $ip      = config('services.zkteco.ip');
    $port    = (int) config('services.zkteco.port');
    $seconds = max(5, min(60, (int) request()->query('seconds', 20)));

    $zk = new \Mithun\PhpZkteco\Libs\ZKTeco(
        host:     $ip,
        port:     $port,
        protocol: 'tcp'
    );

    if (!$zk->connect()) {
        return response()->json(['error' => 'Connection failed']);
    }

    $logs = [];

    try {
        $zk->disableDevice();
        $zk->enableDevice();

        $zk->getRealTimeLogs(function ($log) use (&$logs) {
            $logs[] = $log;
        }, $seconds);
    } catch (\Throwable $e) {
        $zk->disconnect();
        return response()->json([
            'error' => 'Realtime read failed',
            'message' => $e->getMessage(),
        ]);
    }

    $zk->disconnect();

    return response()->json([
        'listened_seconds' => $seconds,
        'captured_count' => count($logs),
        'captured_logs' => $logs,
    ]);
});

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
    ->middleware('throttle:5,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:10,1');

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Employee self-service
    Route::prefix('my')->group(function () {
        Route::get('/profile', [MyController::class, 'getProfile']);
        Route::put('/profile', [MyController::class, 'updateProfile']);
        Route::get('/attendance', [MyController::class, 'getAttendance']);
        Route::get('/attendance/{month}', [MyController::class, 'getMonthly'])->where('month', '\d{4}-\d{2}');
        Route::get('/stats', [MyController::class, 'getStats']);
    });

    // Super Admin — roles, permissions, sub-admins
    Route::middleware('super_admin')->prefix('super-admin')->group(function () {
        Route::get('/permissions', [RoleManagementController::class, 'permissionsIndex']);
        Route::get('/roles', [RoleManagementController::class, 'rolesIndex']);
        Route::post('/roles', [RoleManagementController::class, 'storeRole']);
        Route::put('/roles/{role}', [RoleManagementController::class, 'updateRole']);
        Route::delete('/roles/{role}', [RoleManagementController::class, 'destroyRole']);
        Route::get('/roles-assignable', [RoleManagementController::class, 'assignableRoles']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users/sub-admin', [UserController::class, 'createSubAdmin']);
        Route::post('/users/employee-account', [UserController::class, 'createEmployeeAccount']);
        Route::put('/users/{user}/role', [RoleManagementController::class, 'assignUserRole']);
        Route::put('/users/{user}/employee-account', [UserController::class, 'updateEmployeeAccount']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
    });

    // Teams
    Route::get('/teams', [TeamController::class, 'index'])->middleware('permission:teams.view');
    Route::post('/teams', [TeamController::class, 'store'])->middleware('permission:teams.create');
    Route::put('/teams/{team}', [TeamController::class, 'update'])->middleware('permission:teams.update');
    Route::delete('/teams/{team}', [TeamController::class, 'destroy'])->middleware('permission:teams.delete');

    // Employees
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:employees.view');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:employees.create');
    Route::get('/employees/{employee}/stats', [EmployeeController::class, 'stats']);
    Route::get('/employees/{employee}', [EmployeeController::class, 'show']);
    Route::put('/employees/{employee}', [EmployeeController::class, 'update']);
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])
        ->middleware('permission:employees.delete');

    // Attendance (admin/HR)
    Route::post('/attendance/sync', [AttendanceController::class, 'sync'])->middleware('permission:attendance.sync');
    Route::post('/attendance/sync-realtime', [AttendanceController::class, 'syncRealtime'])
        ->middleware('permission:attendance.sync');
    Route::get('/device/users', [AttendanceController::class, 'deviceUsers'])->middleware('permission:attendance.sync');
    Route::get('/attendance/date/{date}', [AttendanceController::class, 'byDate'])
        ->middleware('permission:attendance.view_all');
    Route::get('/attendance/employee/{employeeId}', [AttendanceController::class, 'byEmployee']);
    Route::get('/attendance/monthly/{month}', [AttendanceController::class, 'monthly'])
        ->middleware('permission:attendance.view_all');
    Route::patch('/attendance/{attendance}/status', [AttendanceController::class, 'updateStatus'])
        ->middleware('permission:attendance.mark_absent');
    Route::patch('/attendance/{attendance}/times', [AttendanceController::class, 'updateTimes'])
        ->middleware('permission:attendance.mark_absent');
    Route::post('/attendance/manual', [AttendanceController::class, 'storeManual'])
        ->middleware('permission:attendance.mark_absent');
    Route::post('/attendance/mark-absent', [AttendanceController::class, 'markAbsent'])
        ->middleware('permission:attendance.mark_absent');

    // Leave requests
    Route::get('/leaves', [LeaveRequestController::class, 'index']);
    Route::post('/leaves', [LeaveRequestController::class, 'store'])->middleware('permission:leaves.apply');
    Route::delete('/leaves/{leaveRequest}', [LeaveRequestController::class, 'cancel'])
        ->middleware('permission:leaves.apply');
    Route::post('/leaves/{leaveRequest}/team-lead/approve', [LeaveRequestController::class, 'teamLeadApprove'])
        ->middleware('permission:leaves.recommend');
    Route::post('/leaves/{leaveRequest}/team-lead/reject', [LeaveRequestController::class, 'teamLeadReject'])
        ->middleware('permission:leaves.recommend');
    Route::post('/leaves/{leaveRequest}/super-admin/approve', [LeaveRequestController::class, 'superAdminApprove'])
        ->middleware('permission:leaves.final_approve');
    Route::post('/leaves/{leaveRequest}/super-admin/reject', [LeaveRequestController::class, 'superAdminReject'])
        ->middleware('permission:leaves.final_approve');

    // WFH
    Route::get('/wfh', [WfhController::class, 'index']);
    Route::post('/wfh', [WfhController::class, 'store']);
    Route::delete('/wfh/{holiday}', [WfhController::class, 'destroy']);

    // Weekly office hours (admin/HR)
    Route::middleware('permission:teams.view')->group(function () {
        Route::get('/office-schedules', [OfficeScheduleController::class, 'index']);
        Route::put('/office-schedules', [OfficeScheduleController::class, 'update'])
            ->middleware('permission:employees.update');
    });

    // Calendar / holidays (admin/HR)
    Route::middleware('permission:teams.view')->group(function () {
        Route::get('/holidays', [HolidayController::class, 'index']);
        Route::get('/calendar-days', [HolidayController::class, 'index']);
        Route::get('/workdays/{date}', [HolidayController::class, 'dayInfo']);
        Route::get('/workdays/{date}/summary', [HolidayController::class, 'attendanceSummary']);
        Route::post('/holidays', [HolidayController::class, 'store']);
        Route::post('/calendar-days', [HolidayController::class, 'upsert']);
        Route::post('/holidays/toggle', [HolidayController::class, 'toggle']);
        Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy']);
        Route::delete('/calendar-days/{holiday}', [HolidayController::class, 'destroy']);
    });

    // Reports
    Route::get('/reports/export-excel/{date}', [ReportController::class, 'exportExcel'])
        ->middleware('permission:reports.export');
    Route::get('/reports/export-pdf/{date}', [ReportController::class, 'exportPdf'])
        ->middleware('permission:reports.export');
    Route::get('/reports/summary/{month}', [ReportController::class, 'summary'])
        ->middleware('permission:reports.view');
});