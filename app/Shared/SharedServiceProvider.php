<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Controllers\HealthController;
use App\Shared\Money\Money;
use App\Shared\Sequences\SequenceGenerator;
use App\Shared\Support\BusinessTime;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the shared kernel: value helpers, cross-cutting services,
 * Blade directives and the health-check route.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BusinessTime::class, fn (): BusinessTime => new BusinessTime(
            (string) config('shop.display_timezone'),
        ));

        $this->app->singleton(SequenceGenerator::class, fn (Application $app): SequenceGenerator => new SequenceGenerator(
            $app->make('db')->connection(),
            $app->make(BusinessTime::class),
        ));

        // Not a singleton: it captures the current request.
        $this->app->bind(AuditLogger::class, fn (Application $app): AuditLogger => new AuditLogger(
            $app->make('db')->connection(),
            $app->make(BusinessTime::class),
            $app->bound('request') ? $app->make('request') : null,
        ));
    }

    public function boot(): void
    {
        // Fail loudly in development instead of hiding N+1 queries and typos.
        Model::shouldBeStrict(! $this->app->isProduction());

        Route::middleware('throttle:60,1')->get('/health', HealthController::class)->name('health');

        $this->registerBladeDirectives();
    }

    private function registerBladeDirectives(): void
    {
        // @money($value) accepts a Money object, an integer amount or a DECIMAL string.
        Blade::directive('money', fn (string $expression): string => '<?php echo e(\\'.self::class."::money({$expression})); ?>");

        // @datetime($utcMoment) and @date($utcMoment) render in the shop's time zone.
        Blade::directive('datetime', fn (string $expression): string => '<?php echo e(app(\\'.BusinessTime::class."::class)->formatDateTime({$expression})); ?>");
        Blade::directive('date', fn (string $expression): string => '<?php echo e(app(\\'.BusinessTime::class."::class)->formatDate({$expression})); ?>");
    }

    public static function money(Money|int|string|null $value): string
    {
        return match (true) {
            $value instanceof Money => $value->format(),
            is_int($value) => Money::of($value)->format(),
            default => Money::fromDecimal($value)->format(),
        };
    }
}
