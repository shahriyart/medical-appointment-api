<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Models\User;
use App\Services\Auth\PhoneLogin;
use App\Services\Otp\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class OtpAuthController extends Controller
{
    public function send(SendOtpRequest $request, OtpService $otp): JsonResponse
    {
        $otp->send($request->validated('phone'));

        // پاسخ برای شماره‌ی ثبت‌شده و ثبت‌نشده یکسان است
        return response()->json([
            'message' => 'کد تأیید ارسال شد.',
            'expires_in' => config('otp.ttl_seconds'),
            'resend_in' => config('otp.resend_seconds'),
        ]);
    }

    public function verify(VerifyOtpRequest $request, OtpService $otp, PhoneLogin $login): JsonResponse
    {
        $phone = $request->validated('phone');

        if (! $otp->verify($phone, $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => 'کد نادرست یا منقضی شده است.']);
        }

        $user = $login->resolve($phone);
        $expiresAt = now()->addDays(config('otp.token_days'));
        $token = $user->createToken($request->validated('device_name') ?? 'mobile', ['*'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'is_new_user' => $user->wasRecentlyCreated,
            'user' => $this->userData($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userData($request->user())]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function userData(User $user): array
    {
        $patient = $user->role === 'patient' ? $user->patient()->first() : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'role' => $user->role,
            'profile_completed' => $user->role === 'patient'
                ? filled($patient?->first_name) && filled($patient?->last_name)
                : filled($user->name),
        ];
    }
}
