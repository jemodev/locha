<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Receipts\Extractors\OpenAiReceiptExtractor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();

    Config::set('services.openai', [
        'key' => 'test-openai-secret-key',
        'model' => 'gpt-4.1-nano',
        'url' => 'https://api.openai.com/v1',
        'timeout' => 20,
        'connect_timeout' => 5,
    ]);
});

it('extracts receipt data from a valid OpenAI-compatible response and sends bearer token', function (): void {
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
        'api.openai.com/*' => Http::response([
            'choices' => [
                [
                    'message' => [
                        'content' => $payload,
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

    $receipt = resolve(OpenAiReceiptExtractor::class)->extract($image);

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

        return $url === 'https://api.openai.com/v1/chat/completions'
            && !str_contains($url, 'key=')
            && $request->hasHeader('Authorization', 'Bearer test-openai-secret-key')
            && $data['model'] === 'gpt-4.1-nano'
            && $data['messages'][0]['content'][1]['image_url']['url'] === 'data:image/jpeg;base64,'.base64_encode('fake-jpeg-bytes')
            && $data['messages'][0]['content'][1]['image_url']['detail'] === 'high'
            && $data['response_format']['type'] === 'json_schema'
            && $data['response_format']['json_schema']['strict'] === true
            && $data['response_format']['json_schema']['schema']['additionalProperties'] === false;
    });
});

it('throws ReceiptUnreadableException without leaking provider message on 5xx', function (): void {
    Log::spy();
    Http::fake([
        'api.openai.com/*' => Http::response([
            'error' => ['message' => 'Internal OpenAI quota secret detail'],
        ], 503),
    ]);

    $image = new ReceiptImageData('secret-image-bytes', 'image/jpeg', ['Mercado']);

    try {
        resolve(OpenAiReceiptExtractor::class)->extract($image);
        $this->fail('Expected ReceiptUnreadableException to be thrown.');
    } catch (ReceiptUnreadableException $exception) {
        expect($exception->getMessage())->not->toContain('Internal OpenAI quota secret detail');
    }

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            $serialized = json_encode($context);

            return $context['status'] === 503
                && is_string($serialized)
                && !str_contains($serialized, 'Internal OpenAI quota secret detail')
                && !str_contains($serialized, 'secret-image-bytes');
        });
});

it('throws ReceiptUnreadableException when the connection fails', function (): void {
    Log::spy();
    Http::fake([
        'api.openai.com/*' => Http::failedConnection('Connection timed out to OpenAI'),
    ]);

    $image = new ReceiptImageData('secret-image-bytes', 'image/jpeg', ['Mercado']);

    try {
        resolve(OpenAiReceiptExtractor::class)->extract($image);
        $this->fail('Expected ReceiptUnreadableException to be thrown.');
    } catch (ReceiptUnreadableException $exception) {
        expect($exception->getMessage())->not->toContain('Connection timed out to OpenAI');
    }

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'connection_failed');
});

it('throws ReceiptUnreadableException when response has missing or invalid JSON content', function (array $responseBody, string $expectedReason): void {
    Log::spy();
    Http::fake([
        'api.openai.com/*' => Http::response($responseBody),
    ]);

    $image = new ReceiptImageData('secret-image-bytes', 'image/jpeg', ['Mercado']);

    expect(fn (): ReceiptData => resolve(OpenAiReceiptExtractor::class)->extract($image))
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
    'missing content' => [['choices' => []], 'missing_text'],
    'non-json content' => [
        ['choices' => [['message' => ['content' => 'not-valid-json']]]],
        'invalid_json',
    ],
]);

it('throws ReceiptUnreadableException without calling HTTP when API key is missing', function (): void {
    Log::spy();
    Config::set('services.openai.key', '');
    Http::fake();

    $image = new ReceiptImageData('fake-bytes', 'image/jpeg', ['Mercado']);

    expect(fn (): ReceiptData => resolve(OpenAiReceiptExtractor::class)->extract($image))
        ->toThrow(ReceiptUnreadableException::class);

    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->once();
});
