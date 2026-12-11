<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Admin\Contracts\AdminDirectory;
use App\Modules\Admin\DTOs\AdminData;
use App\Modules\Admin\Enums\AdminStatus;
use App\Modules\Auth\Enums\AuthGuard;
use App\Modules\Auth\Models\AuthLoginLog;
use App\Shared\Support\BusinessTime;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminAuthService
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(
        private readonly AdminDirectory $admins,
        private readonly RateLimiter $limiter,
        private readonly BusinessTime $time,
    ) {}

    public function login(
        string $identifier,
        string $password,
        bool $remember,
        Request $request,
    ): AdminData {
        $trimmed = trim($identifier);
        $throttleKey = $this->throttleKey($trimmed, $request);

        if ($this->limiter->tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = $this->limiter->availableIn($throttleKey);
            $this->logAttempt(null, $trimmed, false, 'THROTTLED', $request);

            throw ValidationException::withMessages([
                'identifier' => trans('auth.throttle', ['seconds' => $seconds]),
            ]);
        }

        $admin = $this->admins->findByIdentifier($trimmed);

        $field = filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false ? 'email' : 'phone';
        $credentials = [
            $field => $field === 'email' ? mb_strtolower($trimmed) : $trimmed,
            'password' => $password,
        ];

        if ($admin !== null && $admin->status !== AdminStatus::ACTIVE) {
            $this->limiter->hit($throttleKey, self::DECAY_SECONDS);
            $this->logAttempt($admin->id, $trimmed, false, 'DISABLED', $request);

            // The lock is only disclosed to someone who proves they know the password.
            $message = Auth::guard('admin')->validate($credentials)
                ? 'Tài khoản quản trị của bạn đã bị khóa.'
                : trans('auth.failed');

            throw ValidationException::withMessages(['identifier' => $message]);
        }

        if (! Auth::guard('admin')->attempt($credentials, $remember)) {
            $this->limiter->hit($throttleKey, self::DECAY_SECONDS);
            $this->logAttempt($admin?->id, $trimmed, false, 'INVALID_CREDENTIALS', $request);

            throw ValidationException::withMessages([
                'identifier' => trans('auth.failed'),
            ]);
        }

        $this->limiter->clear($throttleKey);
        $request->session()->regenerate();

        $adminId = (int) Auth::guard('admin')->id();
        $this->admins->recordLogin($adminId, $request->ip());
        $this->logAttempt($adminId, $trimmed, true, null, $request);

        return $this->admins->find($adminId) ?? $admin;
    }

    public function logout(Request $request): void
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function sendResetLink(string $email): string
    {
        return Password::broker('admins')->sendResetLink(['email' => mb_strtolower(trim($email))]);
    }

    /**
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $credentials
     */
    public function resetPassword(array $credentials): string
    {
        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        return Password::broker('admins')->reset(
            $credentials,
            function ($user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'password_changed_at' => $this->time->now(),
                    'remember_token' => Str::random(60),
                ])->save();
            },
        );
    }

    private function throttleKey(string $identifier, Request $request): string
    {
        return 'admin-login:'.Str::transliterate(Str::lower($identifier)).'|'.$request->ip();
    }

    private function logAttempt(
        ?int $userId,
        string $identifier,
        bool $succeeded,
        ?string $failureReason,
        Request $request,
    ): void {
        AuthLoginLog::query()->create([
            'guard' => AuthGuard::ADMIN,
            'user_id' => $userId,
            'identifier' => mb_substr($identifier, 0, 191),
            'succeeded' => $succeeded,
            'failure_reason' => $failureReason,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'created_at' => $this->time->now(),
        ]);
    }
}
