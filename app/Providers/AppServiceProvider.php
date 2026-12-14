<?php

declare(strict_types=1);

namespace App\Providers;

use App\Receipts\Extractors\GeminiReceiptExtractor;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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
