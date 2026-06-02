<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTeamRequest;
use App\Http\Requests\UpdateTeamRequest;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use App\Services\TeamLeadService;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function __construct(
        protected TeamLeadService $teamLeadService,
    ) {}

    public function index(Request $request)
    {
        $teams = Team::query()
            ->with('teamLead')
            ->withCount('employees')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => TeamResource::collection($teams),
            'message' => 'Teams retrieved',
        ]);
    }

    public function store(StoreTeamRequest $request)
    {
        $data = $request->validated();
        $leadId = $data['team_lead_id'] ?? null;
        unset($data['team_lead_id']);

        $team = Team::create($data);

        if ($leadId) {
            $this->teamLeadService->assignTeamLead($team, (int) $leadId);
            $team->load('teamLead');
        }

        return response()->json([
            'success' => true,
            'data' => new TeamResource($team),
            'message' => 'Team created',
        ], 201);
    }

    public function update(UpdateTeamRequest $request, Team $team)
    {
        $data = $request->validated();

        if (array_key_exists('team_lead_id', $data)) {
            $leadId = $data['team_lead_id'] !== null ? (int) $data['team_lead_id'] : null;
            $this->teamLeadService->assignTeamLead($team, $leadId);
            unset($data['team_lead_id']);
        }

        if ($data !== []) {
            $team->update($data);
        }

        $team->load('teamLead')->loadCount('employees');

        return response()->json([
            'success' => true,
            'data' => new TeamResource($team),
            'message' => 'Team updated',
        ]);
    }

    public function destroy(Team $team)
    {
        $team->employees()->update(['team_id' => null]);
        $team->delete();

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Team deleted',
        ]);
    }
}
