<?php

namespace App\Http\Controllers;

use App\Http\Resources\HolidayResource;
use App\Models\Holiday;
use Illuminate\Http\Request;

class WfhController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $month = $request->query('month', now()->format('Y-m'));

        $query = Holiday::query()
            ->with(['team', 'employee'])
            ->where('type', Holiday::TYPE_WORK_FROM_HOME);

        if ($user->hasPermission('wfh.view_all')) {
            if (preg_match('/^\d{4}-\d{2}$/', $month)) {
                [$year, $m] = explode('-', $month);
                $query->whereYear('date', (int) $year)->whereMonth('date', (int) $m);
            }
        } elseif ($user->employee_id) {
            $query->where('employee_id', $user->employee_id);
            if (preg_match('/^\d{4}-\d{2}$/', $month)) {
                [$year, $m] = explode('-', $month);
                $query->whereYear('date', (int) $year)->whereMonth('date', (int) $m);
            }
        } else {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $entries = $query->orderBy('date')->get();

        return response()->json([
            'success' => true,
            'data' => HolidayResource::collection($entries),
            'message' => 'WFH requests retrieved',
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'date' => 'required|date',
            'note' => 'nullable|string|max:255',
            'employee_id' => 'nullable|integer|exists:employees,id',
            'type' => 'nullable|string',
        ]);

        $employeeId = $validated['employee_id'] ?? $user->employee_id;

        if (! $user->hasPermission('wfh.view_all')) {
            if (! $user->employee_id || (int) $employeeId !== (int) $user->employee_id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        }

        if (! $employeeId) {
            return response()->json([
                'success' => false,
                'message' => 'employee_id is required',
            ], 422);
        }

        $day = Holiday::updateOrCreate(
            [
                'date' => $validated['date'],
                'type' => Holiday::TYPE_WORK_FROM_HOME,
                'employee_id' => $employeeId,
                'team_id' => null,
            ],
            [
                'name' => $validated['note'] ?? 'Work from home',
            ]
        );

        $day->load(['team', 'employee']);

        return response()->json([
            'success' => true,
            'data' => new HolidayResource($day),
            'message' => 'WFH request saved',
        ], 201);
    }

    public function destroy(Request $request, Holiday $holiday)
    {
        if ($holiday->type !== Holiday::TYPE_WORK_FROM_HOME) {
            return response()->json([
                'success' => false,
                'message' => 'Not a work-from-home entry',
            ], 404);
        }

        $user = $request->user();

        if ($user->hasPermission('wfh.view_all') && ! $user->isEmployee()) {
            // admin/hr can delete any
        } elseif ($user->employee_id) {
            if ((int) $holiday->employee_id !== (int) $user->employee_id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        } else {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $holiday->delete();

        return response()->json([
            'success' => true,
            'message' => 'WFH request removed',
        ]);
    }
}
