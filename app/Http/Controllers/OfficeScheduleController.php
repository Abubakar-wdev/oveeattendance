<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateOfficeSchedulesRequest;
use App\Http\Resources\OfficeScheduleResource;
use App\Models\Team;
use App\Services\OfficeScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfficeScheduleController extends Controller
{
    public function index(Request $request, OfficeScheduleService $service): JsonResponse
    {
        $teamId = $this->resolveTeamId($request);

        return response()->json([
            'success' => true,
            'data' => OfficeScheduleResource::collection($service->allOrdered($teamId)),
            'meta' => [
                'team_id' => $teamId,
                'team_name' => $teamId ? Team::find($teamId)?->name : 'Company default',
            ],
            'message' => 'Weekly office hours',
        ]);
    }

    public function update(UpdateOfficeSchedulesRequest $request, OfficeScheduleService $service): JsonResponse
    {
        $teamId = $this->resolveTeamId($request);
        $saved = $service->upsertMany($request->validated('schedules'), $teamId);

        return response()->json([
            'success' => true,
            'data' => OfficeScheduleResource::collection($saved),
            'meta' => [
                'team_id' => $teamId,
                'team_name' => $teamId ? Team::find($teamId)?->name : 'Company default',
            ],
            'message' => 'Office hours updated',
        ]);
    }

    private function resolveTeamId(Request $request): ?int
    {
        $raw = $request->input('team_id', $request->query('team_id'));

        if ($raw === null || $raw === '' || $raw === 'company') {
            return null;
        }

        return (int) $raw;
    }
}
