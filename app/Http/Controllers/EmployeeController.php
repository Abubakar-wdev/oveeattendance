<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\EmployeeStatsService;
use App\Services\TeamLeadService;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function __construct(
        protected TeamLeadService $teamLeadService,
    ) {}

    /**
     * Get all employees with pagination.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $query = Employee::with('team');

        if ($request->has('search')) {
            $query->search($request->input('search'));
        }

        if ($request->boolean('all')) {
            $employees = $query->active()->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data' => EmployeeResource::collection($employees),
                'message' => 'Employees retrieved',
            ]);
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));
        $employees = $query->active()
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => EmployeeResource::collection($employees),
            'meta' => [
                'total' => $employees->total(),
                'per_page' => $employees->perPage(),
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
            ],
            'message' => 'Employees retrieved',
        ]);
    }

    /**
     * Store a new employee.
     *
     * @param  \App\Http\Requests\StoreEmployeeRequest  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(StoreEmployeeRequest $request)
    {
        $employee = Employee::create($request->validated());

        return response()->json([
            'success' => true,
            'data' => new EmployeeResource($employee),
            'message' => 'Employee created successfully',
        ], 201);
    }

    /**
     * Get a single employee.
     *
     * @param  \App\Models\Employee  $employee
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request, Employee $employee)
    {
        if (! $this->canViewEmployee($request, $employee)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => new EmployeeResource($employee->load('team')),
            'message' => 'Employee retrieved',
        ]);
    }

    public function stats(Request $request, Employee $employee, EmployeeStatsService $statsService)
    {
        if (! $this->canViewEmployee($request, $employee)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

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
            'message' => "Stats for {$employee->name} in {$month}",
        ]);
    }

    /**
     * Update an employee.
     *
     * @param  \App\Http\Requests\UpdateEmployeeRequest  $request
     * @param  \App\Models\Employee  $employee
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(UpdateEmployeeRequest $request, Employee $employee)
    {
        if (! $this->canUpdateEmployee($request, $employee)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $user = $request->user();
        $data = $user->hasPermission('employees.update')
            ? $request->validated()
            : $request->only(['phone', 'location']);

        $previousTeamId = $employee->team_id;
        $wasActive = $employee->is_active;

        $employee->update($data);

        if (array_key_exists('team_id', $data)) {
            $this->teamLeadService->handleEmployeeTeamChange($employee, $previousTeamId);
        }

        if ($wasActive && ! $employee->is_active) {
            $this->teamLeadService->handleEmployeeDeactivated($employee);
        }

        return response()->json([
            'success' => true,
            'data' => new EmployeeResource($employee),
            'message' => 'Employee updated successfully',
        ]);
    }

    /**
     * Delete an employee (soft delete).
     *
     * @param  \App\Models\Employee  $employee
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Employee $employee)
    {
        $employee->update(['is_active' => false]);
        $this->teamLeadService->handleEmployeeDeactivated($employee);

        return response()->json([
            'success' => true,
            'message' => 'Employee deleted successfully',
        ]);
    }

    private function canViewEmployee(Request $request, Employee $employee): bool
    {
        $user = $request->user();

        if ($user->hasPermission('employees.view')) {
            return true;
        }

        return $user->hasPermission('profile.view_own')
            && $user->employee_id
            && (int) $user->employee_id === (int) $employee->id;
    }

    private function canUpdateEmployee(Request $request, Employee $employee): bool
    {
        $user = $request->user();

        if ($user->hasPermission('employees.update')) {
            return true;
        }

        if (
            $user->hasPermission('profile.update_own')
            && $user->employee_id
            && (int) $user->employee_id === (int) $employee->id
        ) {
            return true;
        }

        return false;
    }
}
