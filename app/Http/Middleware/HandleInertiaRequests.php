<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\DataTransferObjects\Rates\RateQuoteData;
use App\Http\Resources\Rates\RateQuoteResource;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(private readonly ResolveTodayExchangeRateAction $resolveTodayRate) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            ...$this->activeRate($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => !$request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Shared so the layout header can show the active rate on every expense screen.
     * Other screens must not trigger a rate lookup against external services.
     *
     * @return array<string, Closure(): ?RateQuoteResource>
     */
    private function activeRate(Request $request): array
    {
        if ($request->user() === null || !$request->routeIs('expenses.*')) {
            return [];
        }

        return [
            'todayRate' => function (): ?RateQuoteResource {
                $quote = ($this->resolveTodayRate)();

                return $quote instanceof RateQuoteData ? new RateQuoteResource($quote) : null;
            },
        ];
    }
}
