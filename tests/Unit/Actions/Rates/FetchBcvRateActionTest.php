<?php

declare(strict_types=1);

use App\Actions\Rates\FetchBcvRateAction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

it('returns the official usd rate rounded to four decimals', function (): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::response(file_get_contents(base_path('tests/Fixtures/bcv.html'))),
    ]);

    $rate = resolve(FetchBcvRateAction::class)();

    expect($rate)->toBe('36.5000');
    Http::assertSent(fn (Request $request): bool => $request->url() === config('services.bcv.url'));
});

it('rounds the eight decimal rate half-up to four decimals', function (): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50005000</strong></div>'),
    ]);

    expect(resolve(FetchBcvRateAction::class)())->toBe('36.5001');
});

it('returns null and logs when the source responds 5xx', function (): void {
    Log::spy();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
    ]);

    expect(resolve(FetchBcvRateAction::class)())->toBeNull();
    Log::shouldHaveReceived('warning')->once();
});

it('returns null when the connection fails', function (): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::failedConnection(),
    ]);

    expect(resolve(FetchBcvRateAction::class)())->toBeNull();
});

it('returns null for a malformed body', function (string $body): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::response($body),
    ]);

    expect(resolve(FetchBcvRateAction::class)())->toBeNull();
})->with([
    'no dollar block' => ['<html><body>sin tasa</body></html>'],
    'empty value' => ['<div id="dolar"><strong></strong></div>'],
    'zero rate' => ['<div id="dolar"><strong>0,00000000</strong></div>'],
    'dot decimal' => ['<div id="dolar"><strong>36.50000000</strong></div>'],
    'unformatted thousands' => ['<div id="dolar"><strong>1234,50000000</strong></div>'],
]);
