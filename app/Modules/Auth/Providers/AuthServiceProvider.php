<?php

declare(strict_types=1);

namespace App\Modules\Auth\Providers;

use App\Shared\Contracts\AuthorizableAdmin;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

final class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        ResetPassword::createUrlUsing(function (mixed $notifiable, string $token): string {
            $email = method_exists($notifiable, 'getEmailForPasswordReset')
                ? $notifiable->getEmailForPasswordReset()
                : '';

            if ($notifiable instanceof AuthorizableAdmin) {
                return route('admin.password.reset', [
                    'token' => $token,
                    'email' => $email,
                ]);
            }

            return route('password.reset', [
                'token' => $token,
                'email' => $email,
            ]);
        });
    }
}
