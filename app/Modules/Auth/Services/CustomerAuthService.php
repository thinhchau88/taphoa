<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Enums\AuthGuard;
use App\Modules\Auth\Models\AuthLoginLog;
use App\Modules\Customer\Contracts\CustomerAccountService;
use App\Modules\Customer\Contracts\CustomerDirectory;
use App\Modules\Customer\DTOs\CustomerData;
use App\Modules\Customer\Enums\CustomerStatus;
use App\Shared\Support\BusinessTime;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CustomerAuthService
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function __construct(
        private readonly CustomerAccountService $accounts,
        private readonly CustomerDirectory $customers,
        private readonly RateLimiter $limiter,
        private readonly BusinessTime $time,
    ) {}

    public function register(
        string $name,
        string $phone,
        ?string $email,
        string $password,
        Request $request,
    ): CustomerData {
        $customer = $this->accounts->register($name, $phone, $email, $password);

        Auth::guard('customer')->loginUsingId($customer->id);
        $request->session()->regenerate();
        $this->customers->recordLogin($customer->id);

        $this->logAttempt(
            userId: $customer->id,
            identifier: $phone,
            succeeded: true,
            failureReason: null,
            request: $request,
        );

        return $customer;
    }

    public function login(
        string $identifier,
        string $password,
        bool $remember,
        Request $request,
    ): CustomerData {
        $trimmed = trim($identifier);
        $throttleKey = $this->throttleKey($trimmed, $request);

        if ($this->limiter->tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = $this->limiter->availableIn($throttleKey);
            $this->logAttempt(null, $trimmed, false, 'THROTTLED', $request);

            throw ValidationException::withMessages([
                'identifier' => trans('auth.throttle', ['seconds' => $seconds]),
            ]);
        }

        $customer = $this->customers->findByIdentifier($trimmed);

        $field = filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false ? 'email' : 'phone';
        $credentials = [
            $field => $field === 'email' ? mb_strtolower($trimmed) : $trimmed,
            'password' => $password,
        ];

        if ($customer !== null && ($customer->status !== CustomerStatus::ACTIVE || $customer->isWalkIn)) {
            $this->limiter->hit($throttleKey, self::DECAY_SECONDS);
            $this->logAttempt($customer->id, $trimmed, false, 'LOCKED', $request);

            // The lock is only disclosed to someone who proves they know the password.
            $message = Auth::guard('customer')->validate($credentials)
                ? 'Tài khoản của bạn đã bị khóa.'
                : trans('auth.failed');

            throw ValidationException::withMessages(['identifier' => $message]);
        }

        if (! Auth::guard('customer')->attempt($credentials, $remember)) {
            $this->limiter->hit($throttleKey, self::DECAY_SECONDS);
            $this->logAttempt($customer?->id, $trimmed, false, 'INVALID_CREDENTIALS', $request);

            throw ValidationException::withMessages([
                'identifier' => trans('auth.failed'),
            ]);
        }

        $this->limiter->clear($throttleKey);
        $request->session()->regenerate();

        $customerId = (int) Auth::guard('customer')->id();
        $this->customers->recordLogin($customerId);
        $this->logAttempt($customerId, $trimmed, true, null, $request);

        return $this->customers->find($customerId) ?? $customer;
    }

    public function logout(Request $request): void
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function sendResetLink(string $email): string
    {
        return Password::broker('customers')->sendResetLink(['email' => mb_strtolower(trim($email))]);
    }

    /**
     * @param  array{token: string, email: string, password: string, password_confirmation: string}  $credentials
     */
    public function resetPassword(array $credentials): string
    {
        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        return Password::broker('customers')->reset(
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
        return 'customer-login:'.Str::transliterate(Str::lower($identifier)).'|'.$request->ip();
    }

    private function logAttempt(
        ?int $userId,
        string $identifier,
        bool $succeeded,
        ?string $failureReason,
        Request $request,
    ): void {
        AuthLoginLog::query()->create([
            'guard' => AuthGuard::CUSTOMER,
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
