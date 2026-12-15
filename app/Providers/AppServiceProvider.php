<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Expense;
use App\Receipts\Extractors\GeminiReceiptExtractor;
use App\Receipts\Extractors\OpenAiReceiptExtractor;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(function (Application $app): ReceiptExtractor {
            $provider = $app->make(Repository::class)->get('locha.receipts.provider');

            return match ($provider) {
                'gemini' => $app->make(GeminiReceiptExtractor::class),
                'openai' => $app->make(OpenAiReceiptExtractor::class),
                default => throw new InvalidArgumentException(sprintf(
                    'Unsupported receipt extractor provider [%s].',
                    is_scalar($provider) ? (string) $provider : get_debug_type($provider),
                )),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Configure application rate limiters.
     */
    protected function configureRateLimiting(): void
    {
        // shortcut: rolling 24h window, not calendar day; rejected uploads also consume quota.
        RateLimiter::for('receipt-scans', function (Request $request): Limit {
            $user = $request->user();

            if ($user === null || !$user->can('scanReceipt', Expense::class)) {
                return Limit::none();
            }

            $dailyLimit = (int) $this->app->make(Repository::class)->get('locha.receipts.daily_limit');
            $userId = $user->getAuthIdentifier();
            $key = is_scalar($userId) ? (string) $userId : (string) $request->ip();

            return Limit::perDay($dailyLimit)
                ->by($key)
                ->response(fn (Request $request, array $headers): JsonResponse => response()->json([
                    'message' => 'Llegaste al límite de escaneos de hoy',
                ], 429, $headers));
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
