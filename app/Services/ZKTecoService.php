<?php
 
namespace App\Services;
 
use App\Models\Attendance;
use App\Models\DevicePunchLog;
use App\Models\Employee;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use Mithun\PhpZkteco\Libs\Services\Ping;
use Mithun\PhpZkteco\Libs\Services\Util;
use Mithun\PhpZkteco\Libs\ZKTeco;
 
class ZKTecoService
{
    protected string $zkIp;
    protected int    $zkPort;
    protected string $zkProtocol;
    protected int    $zkTimeout;
    protected int    $zkCommKey;
    protected string $deviceTimezone;

    public function __construct(
        protected OfficeScheduleService $officeScheduleService,
    ) {
        $this->zkIp           = config('services.zkteco.ip');
        $this->zkPort         = (int) config('services.zkteco.port');
        $this->zkProtocol     = config('services.zkteco.protocol', 'tcp');
        $this->zkCommKey      = (int) config('services.zkteco.comm_key', 0);
        $this->zkTimeout      = $this->normalizeTimeout((int) config('services.zkteco.timeout', 30));
        $this->deviceTimezone = config('services.zkteco.device_timezone', 'Asia/Karachi');
    }

    /** SDK timeout is seconds; env may use milliseconds (e.g. 120000). */
    protected function normalizeTimeout(int $timeout): int
    {
        if ($timeout > 300) {
            $timeout = (int) round($timeout / 1000);
        }

        return max(5, min(60, $timeout));
    }

    protected function makeClient(): ZKTeco
    {
        return new ZKTeco(
            host: $this->zkIp,
            port: $this->zkPort,
            timeout: $this->zkTimeout,
            password: $this->zkCommKey,
            protocol: $this->zkProtocol,
        );
    }

    /**
     * Parse a device timestamp (wall clock on the machine, no TZ suffix).
     */
    protected function parseDeviceTime(string $recordTime): Carbon
    {
        return Carbon::parse($recordTime, $this->deviceTimezone);
    }

    /** Minutes from $start to $end (0 if $end is not after $start). */
    protected function minutesBetween(Carbon $start, Carbon $end): int
    {
        if (! $end->greaterThan($start)) {
            return 0;
        }

        return (int) $start->diffInMinutes($end, true);
    }

    /** Late minutes after office start (+ grace). */
    protected function calculateLateMinutes(Carbon $checkIn, Carbon $lateThreshold): int
    {
        return $this->minutesBetween($lateThreshold, $checkIn);
    }

    /** Early departure minutes before office end (− grace). */
    protected function calculateEarlyDepartureMinutes(Carbon $checkOut, Carbon $earlyThreshold): int
    {
        if (! $checkOut->lessThan($earlyThreshold)) {
            return 0;
        }

        return $this->minutesBetween($checkOut, $earlyThreshold);
    }
 
    /**
     * Create and return a connected ZKTeco instance.
     *
     * @throws Exception
     */
    protected function getConnection(): ZKTeco
    {
        $zk = $this->makeClient();

        if (! $zk->connect()) {
            Log::error('Failed to connect to ZKTeco machine', [
                'ip'       => $this->zkIp,
                'port'     => $this->zkPort,
                'protocol' => $this->zkProtocol,
                'comm_key' => $this->zkCommKey,
            ]);
            throw new Exception("Unable to connect to ZKTeco device at {$this->zkIp}:{$this->zkPort} via {$this->zkProtocol}");
        }

        return $zk;
    }
 
    /**
     * Sync attendance records from ZKTeco machine.
     *
     * Each record from getAttendances() contains:
     *   uid         - internal serial number of the log entry
     *   user_id     - the enrolled user ID (matches Employee::zk_user_id)
     *   state       - 0=Check-In, 1=Check-Out, 2=Break-Out, 3=Break-In, 4=OT-In, 5=OT-Out
     *   record_time - "Y-m-d H:i:s" formatted string
     *   type        - auth type (1=Fingerprint, 4=RF Card, etc.)
     *   device_ip   - source device IP
     *
     * @return int Count of synced records
     */
    /**
     * Sync only today's logs for employees registered in the database (fast).
     */
    public function syncToday(): int
    {
        try {
            $today = now($this->deviceTimezone)->toDateString();
            $knownUserIds = Employee::query()
                ->whereNotNull('zk_user_id')
                ->pluck('zk_user_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->flip()
                ->all();

            if ($knownUserIds === []) {
                return 0;
            }

            $syncedCount = $this->replayStoredPunchesForDate($today, $knownUserIds);

            $zk = $this->getConnection();
            $zk->disableDevice();
            $attendances = $this->fetchBulkAttendanceLogs($zk);
            $zk->enableDevice();
            $zk->disconnect();

            if ($attendances === []) {
                Log::info('No attendance records found on ZKTeco device bulk read.');
            } else {
                $syncedCount += $this->replayAttendanceLogs($attendances, $today, $knownUserIds);
            }

            Log::info('Today attendance sync completed', [
                'date' => $today,
                'synced_count' => $syncedCount,
            ]);

            return $syncedCount;
        } catch (Exception $e) {
            Log::error('Today attendance sync failed', [
                'error' => $e->getMessage(),
                'ip' => $this->zkIp,
                'port' => $this->zkPort,
            ]);

            return 0;
        }
    }

    /**
     * Sync today from device bulk read plus a short realtime listen window.
     */
    public function syncTodayWithRealtime(int $listenSeconds = 25): array
    {
        $bulkCount = $this->syncToday();
        $realtime = $this->syncRealtime($listenSeconds);

        return [
            'bulk_synced_count' => $bulkCount,
            'realtime' => $realtime,
            'synced_count' => $bulkCount + (int) ($realtime['synced_count'] ?? 0),
        ];
    }

    /**
     * Full historical sync from device (slow — scans all stored logs).
     */
    public function sync(): int
    {
        $todaySynced = $this->syncToday();
        if ($todaySynced > 0) {
            return $todaySynced;
        }

        try {
            $zk = $this->getConnection();
            $zk->disableDevice();
            $attendances = $this->fetchBulkAttendanceLogs($zk);
            $zk->enableDevice();
            $zk->disconnect();

            if ($attendances === []) {
                Log::info('No attendance records found on ZKTeco device.');
                return 0;
            }

            $knownUserIds = Employee::query()
                ->whereNotNull('zk_user_id')
                ->pluck('zk_user_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->flip()
                ->all();

            $grouped = [];

            foreach ($attendances as $log) {
                $userId = (int) ($log['user_id'] ?? 0);
                if ($userId <= 0 || ! isset($knownUserIds[$userId])) {
                    continue;
                }

                $recordTime = $log['record_time'] ?? '';
                if ($recordTime === '') {
                    continue;
                }

                try {
                    $date = $this->parseDeviceTime($recordTime)->toDateString();
                } catch (\Throwable) {
                    continue;
                }

                $this->storeDevicePunch($log, 'bulk');
                $grouped[$userId][$date][] = $log;
            }

            $syncedCount = 0;

            foreach ($grouped as $dates) {
                foreach ($dates as $dayLogs) {
                    usort($dayLogs, fn ($a, $b) => strcmp($a['record_time'], $b['record_time']));

                    foreach ($dayLogs as $log) {
                        try {
                            if ($this->persistAttendanceLog($log)) {
                                $syncedCount++;
                            }
                        } catch (Exception $e) {
                            Log::error('Error syncing individual attendance record', [
                                'error' => $e->getMessage(),
                                'log' => $log,
                            ]);
                        }
                    }
                }
            }

            Log::info('Attendance sync completed', ['synced_count' => $syncedCount]);
            return $syncedCount;

        } catch (Exception $e) {
            Log::error('ZKTeco sync failed', [
                'error'    => $e->getMessage(),
                'ip'       => $this->zkIp,
                'port'     => $this->zkPort,
                'protocol' => $this->zkProtocol,
            ]);
            return 0;
        }
    }

    /**
     * List users enrolled on the device (for matching zk_user_id in employees).
     *
     * @return array<int, array{uid:int, user_id:int, name:string}>
     */
    public function getDeviceUsers(): array
    {
        try {
            $zk = $this->getConnection();
            $users = $zk->getUsers() ?? [];
            $zk->disconnect();

            return array_values(array_map(static function ($user) {
                return [
                    'uid' => (int) ($user['uid'] ?? 0),
                    'user_id' => (int) ($user['user_id'] ?? 0),
                    'name' => trim((string) ($user['name'] ?? '')),
                ];
            }, $users));
        } catch (Exception $e) {
            Log::error('Failed to list device users', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Process one realtime punch from the device.
     */
    protected function handleRealtimePunch(array $log): bool
    {
        Log::info('Realtime punch captured', [
            'user_id' => $log['user_id'] ?? null,
            'record_time' => $log['record_time'] ?? null,
            'state' => $log['state'] ?? null,
        ]);

        $this->storeDevicePunch($log, 'realtime');

        try {
            return $this->persistAttendanceLog($log);
        } catch (\Throwable $e) {
            Log::error('Failed to persist realtime attendance log', [
                'error' => $e->getMessage(),
                'log' => $log,
            ]);

            return false;
        }
    }

    /**
     * Keep a durable copy of each punch so check-out is not lost if processing fails.
     */
    protected function storeDevicePunch(array $log, string $source = 'realtime'): void
    {
        $zkUserId = (int) trim((string) ($log['user_id'] ?? ''));
        $recordTime = $log['record_time'] ?? $log['timestamp'] ?? null;

        if ($zkUserId <= 0 || ! $recordTime) {
            return;
        }

        try {
            DevicePunchLog::firstOrCreate(
                [
                    'zk_user_id' => $zkUserId,
                    'record_time' => $recordTime,
                ],
                [
                    'state' => array_key_exists('state', $log) ? (int) $log['state'] : null,
                    'source' => $source,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Could not store device punch log', [
                'zk_user_id' => $zkUserId,
                'record_time' => $recordTime,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Replay stored punches for a date (chronological) into daily attendance rows.
     *
     * @param  array<int, int>  $knownUserIds
     */
    protected function replayStoredPunchesForDate(string $date, array $knownUserIds): int
    {
        $this->seedPunchLogsFromAttendance($date, $knownUserIds);

        $punches = DevicePunchLog::query()
            ->whereDate('record_time', $date)
            ->whereIn('zk_user_id', array_keys($knownUserIds))
            ->orderBy('record_time')
            ->get();

        $syncedCount = 0;

        foreach ($punches as $punch) {
            $log = [
                'user_id' => $punch->zk_user_id,
                'record_time' => $punch->record_time->format('Y-m-d H:i:s'),
                'state' => $punch->state,
            ];

            try {
                if ($this->persistAttendanceLog($log)) {
                    $syncedCount++;
                }
            } catch (Exception $e) {
                Log::error('Error replaying stored punch', [
                    'error' => $e->getMessage(),
                    'log' => $log,
                ]);
            }
        }

        return $syncedCount;
    }

    /**
     * Ensure open attendance rows have their check-in represented in punch logs.
     *
     * @param  array<int, int>  $knownUserIds
     */
    protected function seedPunchLogsFromAttendance(string $date, array $knownUserIds): void
    {
        $records = Attendance::query()
            ->with('employee')
            ->whereDate('date', $date)
            ->whereNotNull('check_in')
            ->get();

        foreach ($records as $record) {
            $zkUserId = (int) ($record->employee?->zk_user_id ?? $record->zk_user_id ?? 0);
            if ($zkUserId <= 0 || ! isset($knownUserIds[$zkUserId])) {
                continue;
            }

            $checkInTime = $record->check_in->format('Y-m-d H:i:s');
            $this->storeDevicePunch([
                'user_id' => $zkUserId,
                'record_time' => $checkInTime,
                'state' => 0,
            ], 'attendance');

            if ($record->check_out) {
                $this->storeDevicePunch([
                    'user_id' => $zkUserId,
                    'record_time' => $record->check_out->format('Y-m-d H:i:s'),
                    'state' => 1,
                ], 'attendance');
            }
        }
    }

    /**
     * Read attendance logs from device memory using the standard 40-byte record layout.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchBulkAttendanceLogs(ZKTeco $zk): array
    {
        Ping::run($zk);

        $session = $zk->_command(Util::CMD_ATT_LOG_RRQ, '', Util::COMMAND_TYPE_DATA);
        if ($session === false) {
            return [];
        }

        $raw = Util::recData($zk);
        if ($raw === '' || $raw === false) {
            return [];
        }

        $candidates = [];
        foreach ([4, 8, 10, 12] as $headerOffset) {
            $parsed = $this->parseBulkAttendanceAtOffset($raw, $headerOffset);
            if (count($parsed) > count($candidates)) {
                $candidates = $parsed;
            }
        }

        return $candidates;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseBulkAttendanceAtOffset(string $raw, int $offset): array
    {
        $attendance = [];
        $length = strlen($raw);

        while ($offset + 40 <= $length) {
            $entry = substr($raw, $offset, 40);
            $rawTimestamp = unpack('V', substr($entry, 27, 4))[1];

            if ($rawTimestamp === 0) {
                $offset += 40;
                continue;
            }

            $uid = unpack('v', substr($entry, 0, 2))[1];
            $userIdString = rtrim(substr($entry, 2, 9), "\0");
            $userId = $userIdString !== '' && ctype_digit($userIdString)
                ? (int) $userIdString
                : $uid;

            if ($userId <= 0) {
                $offset += 40;
                continue;
            }

            $recordTime = Util::decodeTime($rawTimestamp);
            $year = (int) substr($recordTime, 0, 4);

            if ($year < 2020 || $year > 2035) {
                $offset += 40;
                continue;
            }

            $attendance[] = [
                'uid' => $uid,
                'user_id' => $userId,
                'state' => ord($entry[31]),
                'record_time' => $recordTime,
                'type' => ord($entry[26]),
                'device_ip' => $this->zkIp,
            ];

            $offset += 40;
        }

        return $attendance;
    }

    /**
     * Apply device logs in chronological order per user/day.
     *
     * @param  array<int, array<string, mixed>>  $logs
     * @param  array<int, int>  $knownUserIds
     */
    protected function replayAttendanceLogs(array $logs, string $today, array $knownUserIds): int
    {
        $grouped = [];

        foreach ($logs as $log) {
            $userId = (int) ($log['user_id'] ?? 0);
            if ($userId <= 0 || ! isset($knownUserIds[$userId])) {
                continue;
            }

            $recordTime = $log['record_time'] ?? '';
            if ($recordTime === '') {
                continue;
            }

            try {
                $parsedDate = $this->parseDeviceTime($recordTime)->toDateString();
            } catch (\Throwable) {
                continue;
            }

            if ($parsedDate !== $today) {
                continue;
            }

            $this->storeDevicePunch($log, 'bulk');
            $grouped[$userId][] = $log;
        }

        $syncedCount = 0;

        foreach ($grouped as $userLogs) {
            usort($userLogs, fn ($a, $b) => strcmp($a['record_time'], $b['record_time']));

            foreach ($userLogs as $log) {
                try {
                    if ($this->persistAttendanceLog($log)) {
                        $syncedCount++;
                    }
                } catch (Exception $e) {
                    Log::error('Error syncing today attendance record', [
                        'error' => $e->getMessage(),
                        'log' => $log,
                    ]);
                }
            }
        }

        return $syncedCount;
    }

    /**
     * Listen continuously (for background worker). Reconnects automatically.
     */
    public function listenForever(int $reconnectDelay = 5): void
    {
        $reconnectDelay = max(1, $reconnectDelay);

        while (true) {
            try {
                $zk = $this->getConnection();
                Log::info('Attendance listener connected', [
                    'ip' => $this->zkIp,
                    'port' => $this->zkPort,
                ]);

                $zk->getRealTimeLogs(function ($log) {
                    $this->handleRealtimePunch($log);
                }, 0);

                $zk->disconnect();
                Log::warning('Attendance listener disconnected — reconnecting');
            } catch (\Throwable $e) {
                Log::error('Attendance listener error', [
                    'error' => $e->getMessage(),
                    'ip' => $this->zkIp,
                    'port' => $this->zkPort,
                ]);
            }

            sleep($reconnectDelay);
        }
    }

    /**
     * Listen for realtime punches for a limited time (API / manual use).
     *
     * @return array{captured_count:int,synced_count:int,captured_logs:array}
     */
    public function syncRealtime(int $seconds = 20): array
    {
        $seconds = max(5, min(60, $seconds));

        try {
            $zk = $this->getConnection();
            $logs = [];
            $syncedCount = 0;

            $zk->getRealTimeLogs(function ($log) use (&$logs, &$syncedCount) {
                $logs[] = $log;

                if ($this->handleRealtimePunch($log)) {
                    $syncedCount++;
                }
            }, $seconds);

            $zk->disconnect();

            return [
                'captured_count' => count($logs),
                'synced_count' => $syncedCount,
                'captured_logs' => $logs,
            ];
        } catch (Exception $e) {
            Log::error('Realtime attendance sync failed', [
                'error' => $e->getMessage(),
                'ip' => $this->zkIp,
                'port' => $this->zkPort,
                'protocol' => $this->zkProtocol,
            ]);

            return [
                'captured_count' => 0,
                'synced_count' => 0,
                'captured_logs' => [],
            ];
        }
    }

    /**
     * Persist one attendance log row into daily check-in/check-out record.
     */
    protected function persistAttendanceLog(array $log): bool
    {
        // Realtime events send user_id as a string; bulk logs use integers.
        $zkUserId = (int) trim((string) ($log['user_id'] ?? ''));
        if ($zkUserId <= 0) {
            Log::warning('Skipping attendance log with invalid user_id', ['log' => $log]);
            return false;
        }

        $employee = Employee::where('zk_user_id', $zkUserId)->first();
        if (!$employee) {
            Log::warning('No employee found for ZK user ID', ['zk_user_id' => $zkUserId]);
            return false;
        }

        $recordTime = $log['record_time'] ?? $log['timestamp'] ?? null;
        if (!$recordTime) {
            Log::warning('Skipping attendance log without record_time', ['log' => $log]);
            return false;
        }

        $state = array_key_exists('state', $log) ? (int) $log['state'] : null;
        // ZKTeco: 0=Check-In, 1=Check-Out, 2=Break-Out, 3=Break-In, 4=OT-In, 5=OT-Out
        $isCheckOut = in_array($state, [1, 2, 5], true);
        $isCheckIn = in_array($state, [0, 3, 4], true);

        // Device sends local wall-clock time; do not use server "timestamp" from realtime events.
        $logTime = $this->parseDeviceTime($recordTime);
        $logDate = $logTime->format('Y-m-d');
        $officeHours = $this->officeScheduleService->resolveForEmployee($employee, $logTime);
        $lateGraceMinutes = max(0, (int) ($employee->late_grace_minutes ?? 0));
        $earlyGraceMinutes = max(0, (int) ($employee->early_grace_minutes ?? 0));

        $officeStart = Carbon::parse("{$logDate} {$officeHours['start']}", $logTime->timezone);
        $officeEnd = Carbon::parse("{$logDate} {$officeHours['end']}", $logTime->timezone);
        $lateThreshold = $officeStart->copy()->addMinutes($lateGraceMinutes);
        $earlyThreshold = $officeEnd->copy()->subMinutes($earlyGraceMinutes);

        $attendanceData = [
            'zk_user_id' => $zkUserId,
        ];

        $existingRecord = Attendance::where('employee_id', $employee->id)
            ->whereDate('date', $logDate)
            ->first();

        if (!$existingRecord) {
            if ($isCheckOut) {
                Log::warning('Checkout punch received before any check-in record', [
                    'zk_user_id' => $zkUserId,
                    'record_time' => $recordTime,
                    'state' => $state,
                ]);
                return false;
            }

            $attendanceData['check_in'] = $logTime;
            $attendanceData['date'] = $logDate;

            $lateMinutes = $this->calculateLateMinutes($logTime, $lateThreshold);

            $attendanceData['is_late'] = $lateMinutes > 0;
            $attendanceData['late_minutes'] = $lateMinutes;
            $attendanceData['status'] = $lateMinutes > 0 ? 'Late' : 'Present';

            Log::info('Recorded check-in from device punch', [
                'zk_user_id' => $zkUserId,
                'state' => $state,
                'record_time' => $recordTime,
            ]);
        } else {
            $preserveStatus = (bool) $existingRecord->status_manual;

            $checkInTime = $existingRecord->check_in
                ? $this->parseDeviceTime($existingRecord->check_in->format('Y-m-d H:i:s'))
                : null;

            $existingCheckOut = $existingRecord->check_out
                ? $this->parseDeviceTime($existingRecord->check_out->format('Y-m-d H:i:s'))
                : null;

            $hasCheckOut = (bool) $existingRecord->check_out;
            $hasOpenShift = $checkInTime && ! $hasCheckOut;

            // Many ZKTeco units (e.g. K40) send state=0 for BOTH check-in and check-out.
            // Rule: if already checked in, the next punch is check-out (alternating punch model).
            $isSameOrAfterCheckIn = $checkInTime && $logTime->greaterThanOrEqualTo($checkInTime);
            $shouldRecordCheckOut = $hasOpenShift
                && ($isCheckOut || $isSameOrAfterCheckIn)
                && (
                    ! $hasCheckOut
                    || $isCheckOut
                    || ($existingCheckOut && $logTime->greaterThan($existingCheckOut))
                );

            if ($shouldRecordCheckOut) {
                $workMinutes = $this->minutesBetween($checkInTime, $logTime);
                $workHours = round($workMinutes / 60, 2);
                $earlyMinutes = $this->calculateEarlyDepartureMinutes($logTime, $earlyThreshold);
                $lateMinutes = $this->calculateLateMinutes($checkInTime, $lateThreshold);

                $attendanceData['check_out'] = $logTime;
                $attendanceData['work_hours'] = $workHours;
                $attendanceData['is_early_departure'] = $earlyMinutes > 0;
                $attendanceData['early_departure_minutes'] = $earlyMinutes;
                $attendanceData['is_late'] = $lateMinutes > 0;
                $attendanceData['late_minutes'] = $lateMinutes;

                if (! $preserveStatus) {
                    if ($workHours < 4) {
                        $attendanceData['status'] = 'Half Day';
                    } elseif ($lateMinutes > 0) {
                        $attendanceData['status'] = 'Late';
                    } else {
                        $attendanceData['status'] = 'Present';
                    }
                }

                Log::info('Recorded check-out from device punch', [
                    'zk_user_id' => $zkUserId,
                    'state' => $state,
                    'record_time' => $recordTime,
                ]);
            } elseif ($isCheckIn && ! $checkInTime) {
                $lateMinutes = $this->calculateLateMinutes($logTime, $lateThreshold);

                $attendanceData['check_in'] = $logTime;
                $attendanceData['is_late'] = $lateMinutes > 0;
                $attendanceData['late_minutes'] = $lateMinutes;
                if (! $preserveStatus) {
                    $attendanceData['status'] = $lateMinutes > 0 ? 'Late' : 'Present';
                }
            } elseif ($hasOpenShift && $isCheckIn && $checkInTime && $logTime->lessThan($checkInTime)) {
                $lateMinutes = $this->calculateLateMinutes($logTime, $lateThreshold);

                $attendanceData['check_in'] = $logTime;
                $attendanceData['is_late'] = $lateMinutes > 0;
                $attendanceData['late_minutes'] = $lateMinutes;
                if (! $preserveStatus) {
                    $attendanceData['status'] = $lateMinutes > 0 ? 'Late' : 'Present';
                }

                Log::info('Adjusted earlier check-in from device punch', [
                    'zk_user_id' => $zkUserId,
                    'state' => $state,
                    'record_time' => $recordTime,
                ]);
            } else {
                Log::debug('Attendance punch ignored', [
                    'zk_user_id' => $zkUserId,
                    'state' => $state,
                    'record_time' => $recordTime,
                    'has_check_in' => (bool) $checkInTime,
                    'has_check_out' => $hasCheckOut,
                ]);
                return false;
            }
        }

        Attendance::updateOrCreate(
            [
                'employee_id' => $employee->id,
                'date' => $logDate,
            ],
            $attendanceData
        );

        return true;
    }
 
    /**
     * Test connection to ZKTeco machine.
     */
    public function testConnection(): bool
    {
        return $this->diagnoseConnection()['connected'];
    }

    /**
     * Network + protocol diagnostics for troubleshooting device connectivity.
     *
     * @return array{
     *   connected: bool,
     *   ip: string,
     *   port: int,
     *   protocol: string,
     *   comm_key: int,
     *   timeout_seconds: int,
     *   ping_ok: bool,
     *   port_open: bool,
     *   handshake_bytes: int,
     *   handshake_command: int|null,
     *   error: string|null,
     *   hints: array<int, string>
     * }
     */
    public function diagnoseConnection(): array
    {
        $result = [
            'connected' => false,
            'ip' => $this->zkIp,
            'port' => $this->zkPort,
            'protocol' => $this->zkProtocol,
            'comm_key' => $this->zkCommKey,
            'timeout_seconds' => $this->zkTimeout,
            'ping_ok' => $this->canPingDevice(),
            'port_open' => $this->isPortOpen(),
            'handshake_bytes' => 0,
            'handshake_command' => null,
            'error' => null,
            'hints' => [],
        ];

        if (! $result['ping_ok']) {
            $result['error'] = 'Device does not respond to ping.';
            $result['hints'][] = 'Confirm ZK_IP matches the device screen (Menu → Comm → IP).';
            $result['hints'][] = 'Your PC must be on the same network (or VPN) as the device.';

            return $result;
        }

        if (! $result['port_open']) {
            $result['error'] = "Port {$this->zkPort} is closed or filtered.";
            $result['hints'][] = 'Check device power, Ethernet/Wi‑Fi, and that Comm port is 4370 on the device.';

            return $result;
        }

        $handshake = $this->probeHandshake();
        $result['handshake_bytes'] = $handshake['bytes'];
        $result['handshake_command'] = $handshake['command'];

        if ($handshake['command'] === Util::CMD_ACK_UNAUTH) {
            $result['error'] = 'Device rejected connection (wrong comm key).';
            $result['hints'][] = 'Set ZK_COMM_KEY in .env to match Menu → Comm → Comm Key on the device.';
            $result['hints'][] = 'Use 0 if the device has no comm password.';

            return $result;
        }

        if ($handshake['bytes'] === 0) {
            $tcpProbe = $this->probeHandshakeForProtocol('tcp');
            $udpProbe = $this->probeHandshakeForProtocol('udp');
            $result['handshake_tcp_bytes'] = $tcpProbe['bytes'];
            $result['handshake_udp_bytes'] = $udpProbe['bytes'];
            $result['error'] = 'Port is open but the device sent no ZKTeco handshake reply.';
            $result['hints'][] = 'Closing Cursor/terminal windows does not fix this — the biometric device (or another office PC running ZKTime) must release the connection.';
            $result['hints'][] = 'On the device screen: Menu → Comm → confirm IP is still '.$this->zkIp.' and port is 4370.';
            $result['hints'][] = 'On the device: enable Ethernet/PC communication (disable “cloud only” / ADMS-only if attendance must sync locally).';
            $result['hints'][] = 'Power-cycle the terminal; ask if any other computer in the office uses ZKTime on this device.';
            if ($tcpProbe['bytes'] === 0 && $udpProbe['bytes'] === 0) {
                $result['hints'][] = 'TCP and UDP both got 0 bytes — the host at this IP may not be your ZKTeco, or firmware blocks SDK access.';
            } elseif ($udpProbe['bytes'] > 0 && $this->zkProtocol === 'tcp') {
                $result['hints'][] = 'UDP got a reply — set ZK_PROTOCOL=udp in .env, then: php artisan config:clear';
            } elseif ($tcpProbe['bytes'] > 0 && $this->zkProtocol === 'udp') {
                $result['hints'][] = 'TCP got a reply — set ZK_PROTOCOL=tcp in .env, then: php artisan config:clear';
            }

            return $result;
        }

        try {
            $zk = $this->getConnection();
            $zk->disconnect();
            $result['connected'] = true;
            Log::info('ZKTeco connection test successful', [
                'ip' => $this->zkIp,
                'port' => $this->zkPort,
                'protocol' => $this->zkProtocol,
            ]);
        } catch (Exception $e) {
            $result['error'] = $e->getMessage();
            $result['hints'][] = 'Handshake received but session failed — retry after closing other connections.';
        }

        return $result;
    }

    protected function canPingDevice(): bool
    {
        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $command = $isWindows
            ? 'ping -n 1 '.escapeshellarg($this->zkIp)
            : 'ping -c 1 -W 3 '.escapeshellarg($this->zkIp);

        exec($command, $output, $code);

        return $code === 0;
    }

    protected function isPortOpen(): bool
    {
        $socket = @fsockopen($this->zkIp, $this->zkPort, $errno, $errstr, 3);

        if ($socket === false) {
            return false;
        }

        fclose($socket);

        return true;
    }

    /**
     * @return array{bytes: int, command: int|null}
     */
    protected function probeHandshake(): array
    {
        $protocol = strtolower($this->zkProtocol) === 'tcp' ? 'tcp' : 'udp';

        return $this->probeHandshakeForProtocol($protocol);
    }

    /**
     * @return array{bytes: int, command: int|null}
     */
    protected function probeHandshakeForProtocol(string $protocol): array
    {
        $replyId = -1 + Util::USHRT_MAX;
        $packet = Util::createHeader(Util::CMD_CONNECT, 0, 0, $replyId, '');
        $response = '';

        try {
            if ($protocol === 'tcp') {
                $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
                if ($socket === false || ! @socket_connect($socket, $this->zkIp, $this->zkPort)) {
                    return ['bytes' => 0, 'command' => null];
                }
                socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 5, 'usec' => 0]);
                socket_write($socket, $packet);
                $response = (string) @socket_read($socket, 1024);
                socket_close($socket);
            } else {
                $socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
                if ($socket === false) {
                    return ['bytes' => 0, 'command' => null];
                }
                socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 5, 'usec' => 0]);
                socket_sendto($socket, $packet, strlen($packet), 0, $this->zkIp, $this->zkPort);
                @socket_recvfrom($socket, $response, 1024, 0, $this->zkIp, $this->zkPort);
                socket_close($socket);
            }
        } catch (\Throwable) {
            return ['bytes' => 0, 'command' => null];
        }

        $bytes = strlen($response);
        if ($bytes < 8) {
            return ['bytes' => $bytes, 'command' => null];
        }

        $header = unpack('H2h1/H2h2', substr($response, 0, 4));

        return [
            'bytes' => $bytes,
            'command' => hexdec($header['h2'].$header['h1']),
        ];
    }
 
    /**
     * Get device information.
     * Wraps each call individually so unsupported methods return null
     * instead of crashing the whole response.
     */
    public function getDeviceInfo(): ?array
    {
        try {
            $zk = $this->getConnection();

            $call = function (callable $fn) {
                try {
                    return $fn();
                } catch (\Throwable $e) {
                    return null;
                }
            };

            // getMemoryInfo() returns an object with userCounts / logCounts
            $memory = $call(fn() => $zk->getMemoryInfo());

            $info = [
                'serial_number' => $call(fn() => $zk->serialNumber()),
                'device_name'   => $call(fn() => $zk->deviceName()),
                'firmware'      => $call(fn() => $zk->fmVersion()),
                'platform'      => $call(fn() => $zk->platform()),
                'user_count'    => $memory?->userCounts  ?? null,
                'log_count'     => $memory?->logCounts   ?? null,
            ];
 
            $zk->disconnect();
            return $info;

        } catch (Exception $e) {
            Log::error('Failed to get ZKTeco device info', [
                'error'    => $e->getMessage(),
                'protocol' => $this->zkProtocol,
            ]);
            return null;
        }
    }

    /**
     * Get all enrolled users from the device.
     * Useful for verifying zk_user_id values match your employees table.
     */
    public function getUsers(): array
    {
        try {
            $zk    = $this->getConnection();
            $users = $zk->getUsers();
            $zk->disconnect();
            return $users ?? [];
        } catch (Exception $e) {
            Log::error('Failed to get ZKTeco users', ['error' => $e->getMessage()]);
            return [];
        }
    }
}