<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Receipts\Extractors\GeminiReceiptExtractor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();

    Config::set('services.gemini', [
        'key' => 'test-gemini-secret-key',
        'model' => 'gemini-3.1-flash-lite',
        'url' => 'https://generativelanguage.googleapis.com/v1beta',
        'timeout' => 20,
        'connect_timeout' => 5,
    ]);
});

it('extracts receipt data from a valid Gemini response and sends key only in header', function (): void {
    $payload = json_encode([
        'total' => 12.0,
        'currency' => 'USD',
        'spent_on' => '2026-12-14',
        'merchant' => 'Automercados Plaza',
        'category' => 'Mercado',
        'payment_method' => 'card',
        'items' => [
            [
                'description' => 'Harina PAN',
                'quantity' => 2,
                'unit_price' => 5.0,
                'discount' => 1.0,
                'line_total' => 9.0,
            ],
            [
                'description' => 'Queso blanco',
                'quantity' => 0.5,
                'unit_price' => 6.0,
                'discount' => null,
                'line_total' => 3.0,
            ],
        ],
        'confidence' => 'high',
    ], JSON_THROW_ON_ERROR);

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => $payload],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $image = new ReceiptImageData(
        contents: 'fake-jpeg-bytes',
        mimeType: 'image/jpeg',
        categoryNames: ['Mercado', 'Transporte'],
    );

    $receipt = resolve(GeminiReceiptExtractor::class)->extract($image);

    expect($receipt->total)->toBe('12')
        ->and($receipt->currency)->toBe(Currency::Usd)
        ->and($receipt->spentOn?->format('Y-m-d'))->toBe('2026-12-14')
        ->and($receipt->merchant)->toBe('Automercados Plaza')
        ->and($receipt->category)->toBe('Mercado')
        ->and($receipt->paymentMethod)->toBe(PaymentMethod::Card)
        ->and($receipt->items)->toEqual([
            new ReceiptItemData('Harina PAN', '2', '5', '1', '9'),
            new ReceiptItemData('Queso blanco', '0.5', '6', null, '3'),
        ])
        ->and($receipt->lowConfidence)->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        $url = $request->url();
        $data = $request->data();

        return $url === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent'
            && !str_contains($url, 'key=')
            && $request->hasHeader('x-goog-api-key', 'test-gemini-secret-key')
            && $data['contents'][0]['parts'][1]['inline_data']['mime_type'] === 'image/jpeg'
            && $data['contents'][0]['parts'][1]['inline_data']['data'] === base64_encode('fake-jpeg-bytes')
            && $data['generationConfig']['responseMimeType'] === 'application/json'
            && is_array($data['generationConfig']['responseSchema']);
    });
});

it('throws ReceiptUnreadableException without leaking provider message on 5xx', function (): void {
    Log::spy();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'error' => ['message' => 'Internal Gemini quota secret detail'],
        ], 503),
    ]);

    $image = new ReceiptImageData('secret-image-bytes', 'image/jpeg', ['Mercado']);

    try {
        resolve(GeminiReceiptExtractor::class)->extract($image);
        $this->fail('Expected ReceiptUnreadableException to be thrown.');
    } catch (ReceiptUnreadableException $exception) {
        expect($exception->getMessage())->not->toContain('Internal Gemini quota secret detail');
    }

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            $serialized = json_encode($context);

            return $context['status'] === 503
                && is_string($serialized)
                && !str_contains($serialized, 'Internal Gemini quota secret detail')
                && !str_contains($serialized, 'secret-image-bytes');
        });
});

it('throws ReceiptUnreadableException when the connection fails', function (): void {
    Log::spy();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::failedConnection('Connection timed out to Gemini'),
    ]);

    $image = new ReceiptImageData('secret-image-bytes', 'image/jpeg', ['Mercado']);

    try {
        resolve(GeminiReceiptExtractor::class)->extract($image);
        $this->fail('Expected ReceiptUnreadableException to be thrown.');
    } catch (ReceiptUnreadableException $exception) {
        expect($exception->getMessage())->not->toContain('Connection timed out to Gemini');
    }

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'connection_failed');
});

it('throws ReceiptUnreadableException when Gemini returns invalid or missing JSON text', function (array $responseBody, string $expectedReason): void {
    Log::spy();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response($responseBody),
    ]);

    $image = new ReceiptImageData('secret-image-bytes', 'image/jpeg', ['Mercado']);

    expect(fn (): ReceiptData => resolve(GeminiReceiptExtractor::class)->extract($image))
        ->toThrow(ReceiptUnreadableException::class);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context) use ($expectedReason): bool {
            $serialized = json_encode($context);

            return $context['reason'] === $expectedReason
                && is_string($serialized)
                && !str_contains($serialized, 'secret-image-bytes')
                && !str_contains($serialized, 'not-valid-json');
        });
})->with([
    'missing text candidate' => [['candidates' => []], 'missing_text'],
    'non-json text' => [
        ['candidates' => [['content' => ['parts' => [['text' => 'not-valid-json']]]]]],
        'invalid_json',
    ],
]);

it('throws ReceiptUnreadableException without calling HTTP when API key is missing', function (): void {
    Log::spy();
    Config::set('services.gemini.key', '');
    Http::fake();

    $image = new ReceiptImageData('fake-bytes', 'image/jpeg', ['Mercado']);

    expect(fn (): ReceiptData => resolve(GeminiReceiptExtractor::class)->extract($image))
        ->toThrow(ReceiptUnreadableException::class);

    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->once();
});
