<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PasswordResetService;
use App\Services\TeamLeadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        protected TeamLeadService $teamLeadService,
    ) {}

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (! Auth::attempt($credentials)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials',
            ], 401);
        }

        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();

            return response()->json([
                'success' => false,
                'message' => 'Account is deactivated',
            ], 403);
        }

        if ($user->employee_id) {
            $this->teamLeadService->syncUserRoleForEmployee((int) $user->employee_id);
            $user->refresh();
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user->toAuthArray(),
                'token' => $token,
            ],
            'message' => $user->must_change_password
                ? 'Login successful — please set a new password'
                : 'Login successful',
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        if ($user->employee_id) {
            $this->teamLeadService->syncUserRoleForEmployee((int) $user->employee_id);
            $user->refresh();
        }

        return response()->json([
            'success' => true,
            'data' => $user->toAuthArray(),
            'message' => 'Current user',
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Current password is incorrect',
            ], 422);
        }

        $user->password = Hash::make($validated['password']);
        $user->must_change_password = false;
        $user->save();

        return response()->json([
            'success' => true,
            'data' => $user->fresh(['employee.team', 'roleRecord'])->toAuthArray(),
            'message' => 'Password updated successfully',
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout successful',
        ]);
    }

    public function forgotPassword(Request $request, PasswordResetService $passwordReset)
    {
        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $email = Str::lower($validated['email']);

        $user = User::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        $debugOtp = null;

        if ($user) {
            try {
                $debugOtp = $passwordReset->sendOtp($user);
                Log::info('Password reset OTP requested', ['email' => $user->email]);
            } catch (\Throwable $e) {
                Log::error('Password reset OTP delivery failed', [
                    'email' => $user->email,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Unable to send verification email. Please try again later.',
                ], 503);
            }
        } else {
            Log::info('Password reset requested for unknown or inactive email', [
                'email' => $email,
            ]);
        }

        $data = [
            'message' => 'If an account exists for this email, a verification code has been sent.',
            'expires_minutes' => config('password_reset.otp_ttl_minutes', 15),
        ];

        if ($debugOtp !== null) {
            $data['debug_otp'] = $debugOtp;
        }

        return response()->json([
            'success' => true,
            'data' => $data,
            'message' => $data['message'],
        ]);
    }

    public function resetPassword(Request $request, PasswordResetService $passwordReset)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'otp' => ['required', 'string', 'regex:/^\d{'.config('password_reset.otp_length', 6).'}$/'],
            'password' => 'required|string|min:6|confirmed',
        ]);

        try {
            $passwordReset->resetWithOtp(
                Str::lower($validated['email']),
                $validated['otp'],
                $validated['password']
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. You can sign in with your new password.',
        ]);
    }
}
