<?php

declare(strict_types=1);

use App\Actions\Rates\FetchDolarApiRateAction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

it('returns the official average rate rounded to four decimals', function (): void {
    Http::fake([
        've.dolarapi.com/*' => Http::response(['promedio' => 36.5]),
    ]);

    $rate = resolve(FetchDolarApiRateAction::class)();

    expect($rate)->toBe('36.5000');
    Http::assertSent(fn (Request $request): bool => $request->url() === config('services.dolarapi.url'));
});

it('rounds the average half-up to four decimals', function (): void {
    Http::fake([
        've.dolarapi.com/*' => Http::response(['promedio' => 36.50005]),
    ]);

    expect(resolve(FetchDolarApiRateAction::class)())->toBe('36.5001');
});

it('returns null and logs when the source responds 5xx', function (): void {
    Log::spy();
    Http::fake([
        've.dolarapi.com/*' => Http::response('Service Unavailable', 503),
    ]);

    expect(resolve(FetchDolarApiRateAction::class)())->toBeNull();
    Log::shouldHaveReceived('warning')->once();
});

it('returns null when the connection fails', function (): void {
    Http::fake([
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);

    expect(resolve(FetchDolarApiRateAction::class)())->toBeNull();
});

it('returns null for a malformed payload', function (array $payload): void {
    Http::fake([
        've.dolarapi.com/*' => Http::response($payload),
    ]);

    expect(resolve(FetchDolarApiRateAction::class)())->toBeNull();
})->with([
    'missing average' => [[]],
    'non numeric average' => [['promedio' => 'abc']],
    'zero rate' => [['promedio' => 0]],
]);
