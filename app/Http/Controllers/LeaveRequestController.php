<?php

namespace App\Http\Controllers;

use App\Http\Resources\LeaveRequestResource;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\LeaveRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeaveRequestController extends Controller
{
    public function __construct(
        protected LeaveRequestService $leaveService,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $scope = $request->query('scope', 'auto');

        $query = LeaveRequest::query()
            ->with(['employee.team', 'team', 'teamLeadReviewer', 'superAdminReviewer'])
            ->latest();

        if ($scope === 'my' || ($scope === 'auto' && $user->employee_id && ! $this->leaveService->canFinalApprove($user) && ! $this->leaveService->userCanRecommendLeaves($user))) {
            if (! $user->employee_id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
            $query->where('employee_id', $user->employee_id);
        } elseif ($scope === 'team_lead' || ($scope === 'auto' && $this->leaveService->userCanRecommendLeaves($user) && ! $this->leaveService->canFinalApprove($user))) {
            $teamIds = $this->leaveService->teamIdsForRecommender($user);
            if ($teamIds === []) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
            $query->whereIn('team_id', $teamIds);
        } elseif ($scope === 'super_admin' || ($scope === 'auto' && $this->leaveService->canFinalApprove($user))) {
            if (! $this->leaveService->canFinalApprove($user)) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        } else {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $leaves = $query->get();

        return response()->json([
            'success' => true,
            'data' => LeaveRequestResource::collection($leaves),
            'meta' => [
                'can_recommend_leaves' => $this->leaveService->userCanRecommendLeaves($user),
                'can_final_approve_leaves' => $this->leaveService->canFinalApprove($user),
                'is_team_lead' => $this->leaveService->userCanRecommendLeaves($user),
                'is_super_admin' => $user->isSuperAdmin(),
                'pending_team_lead_count' => $this->countPendingForUser($user, LeaveRequest::STATUS_PENDING_TEAM_LEAD),
                'pending_super_admin_count' => $this->leaveService->canFinalApprove($user)
                    ? LeaveRequest::pendingSuperAdmin()->count()
                    : 0,
            ],
            'message' => 'Leave requests retrieved',
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        if (! $user->employee_id) {
            return response()->json([
                'success' => false,
                'message' => 'Only employees linked to a profile can apply for leave',
            ], 403);
        }

        $validated = $request->validate([
            'leave_type' => ['required', 'string', Rule::in(LeaveRequest::leaveTypes())],
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:2000',
        ]);

        $employee = Employee::with('team')->findOrFail($user->employee_id);

        if ($this->leaveService->hasOverlappingLeave(
            $employee,
            $validated['start_date'],
            $validated['end_date']
        )) {
            return response()->json([
                'success' => false,
                'message' => 'You already have a leave request overlapping these dates',
            ], 422);
        }

        $status = $this->leaveService->initialStatusForEmployee($employee);

        $leave = LeaveRequest::create([
            'employee_id' => $employee->id,
            'team_id' => $employee->team_id,
            'leave_type' => $validated['leave_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'reason' => $validated['reason'],
            'status' => $status,
        ]);

        $leave->load(['employee.team', 'team']);

        $message = $status === LeaveRequest::STATUS_PENDING_TEAM_LEAD
            ? 'Leave request sent to your team lead for recommendation'
            : 'Leave request sent to super admin for approval (no team lead recommender configured)';

        return response()->json([
            'success' => true,
            'data' => new LeaveRequestResource($leave),
            'message' => $message,
        ], 201);
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest)
    {
        $user = $request->user();

        if (! $user->employee_id || (int) $leaveRequest->employee_id !== (int) $user->employee_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($leaveRequest->status !== LeaveRequest::STATUS_PENDING_TEAM_LEAD) {
            return response()->json([
                'success' => false,
                'message' => 'Only pending requests can be cancelled before team lead review',
            ], 422);
        }

        $leaveRequest->delete();

        return response()->json([
            'success' => true,
            'message' => 'Leave request cancelled',
        ]);
    }

    public function teamLeadApprove(Request $request, LeaveRequest $leaveRequest)
    {
        $user = $request->user();

        if (! $this->leaveService->canRecommendLeave($user, $leaveRequest)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($leaveRequest->status !== LeaveRequest::STATUS_PENDING_TEAM_LEAD) {
            return response()->json([
                'success' => false,
                'message' => 'This request is not awaiting team lead recommendation',
            ], 422);
        }

        $validated = $request->validate([
            'comment' => 'nullable|string|max:1000',
        ]);

        $leaveRequest->update([
            'status' => LeaveRequest::STATUS_PENDING_SUPER_ADMIN,
            'team_lead_reviewed_by' => $user->id,
            'team_lead_reviewed_at' => now(),
            'team_lead_comment' => $validated['comment'] ?? null,
        ]);

        $leaveRequest->load(['employee.team', 'team', 'teamLeadReviewer']);

        return response()->json([
            'success' => true,
            'data' => new LeaveRequestResource($leaveRequest),
            'message' => 'Leave recommended and forwarded to super admin for final approval',
        ]);
    }

    public function teamLeadReject(Request $request, LeaveRequest $leaveRequest)
    {
        $user = $request->user();

        if (! $this->leaveService->canRecommendLeave($user, $leaveRequest)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($leaveRequest->status !== LeaveRequest::STATUS_PENDING_TEAM_LEAD) {
            return response()->json([
                'success' => false,
                'message' => 'This request is not awaiting team lead recommendation',
            ], 422);
        }

        $validated = $request->validate([
            'comment' => 'nullable|string|max:1000',
        ]);

        $leaveRequest->update([
            'status' => LeaveRequest::STATUS_REJECTED,
            'rejected_by_stage' => 'team_lead',
            'team_lead_reviewed_by' => $user->id,
            'team_lead_reviewed_at' => now(),
            'team_lead_comment' => $validated['comment'] ?? null,
        ]);

        $leaveRequest->load(['employee.team', 'team', 'teamLeadReviewer']);

        return response()->json([
            'success' => true,
            'data' => new LeaveRequestResource($leaveRequest),
            'message' => 'Leave request rejected',
        ]);
    }

    public function superAdminApprove(Request $request, LeaveRequest $leaveRequest)
    {
        $user = $request->user();

        if (! $this->leaveService->canFinalApprove($user)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($leaveRequest->status !== LeaveRequest::STATUS_PENDING_SUPER_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'This request is not awaiting final approval',
            ], 422);
        }

        $validated = $request->validate([
            'comment' => 'nullable|string|max:1000',
        ]);

        $leaveRequest->update([
            'status' => LeaveRequest::STATUS_APPROVED,
            'super_admin_reviewed_by' => $user->id,
            'super_admin_reviewed_at' => now(),
            'super_admin_comment' => $validated['comment'] ?? null,
        ]);

        $leaveRequest->load(['employee.team', 'team', 'superAdminReviewer']);

        return response()->json([
            'success' => true,
            'data' => new LeaveRequestResource($leaveRequest),
            'message' => 'Leave request approved',
        ]);
    }

    public function superAdminReject(Request $request, LeaveRequest $leaveRequest)
    {
        $user = $request->user();

        if (! $this->leaveService->canFinalApprove($user)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($leaveRequest->status !== LeaveRequest::STATUS_PENDING_SUPER_ADMIN) {
            return response()->json([
                'success' => false,
                'message' => 'This request is not awaiting final approval',
            ], 422);
        }

        $validated = $request->validate([
            'comment' => 'nullable|string|max:1000',
        ]);

        $leaveRequest->update([
            'status' => LeaveRequest::STATUS_REJECTED,
            'rejected_by_stage' => 'super_admin',
            'super_admin_reviewed_by' => $user->id,
            'super_admin_reviewed_at' => now(),
            'super_admin_comment' => $validated['comment'] ?? null,
        ]);

        $leaveRequest->load(['employee.team', 'team', 'superAdminReviewer']);

        return response()->json([
            'success' => true,
            'data' => new LeaveRequestResource($leaveRequest),
            'message' => 'Leave request rejected',
        ]);
    }

    private function countPendingForUser($user, string $status): int
    {
        if ($this->leaveService->canFinalApprove($user) && $status === LeaveRequest::STATUS_PENDING_SUPER_ADMIN) {
            return LeaveRequest::pendingSuperAdmin()->count();
        }

        if ($status === LeaveRequest::STATUS_PENDING_TEAM_LEAD) {
            $teamIds = $this->leaveService->teamIdsForRecommender($user);
            if ($teamIds === []) {
                return 0;
            }

            return LeaveRequest::pendingTeamLead()
                ->whereIn('team_id', $teamIds)
                ->count();
        }

        return 0;
    }
}
