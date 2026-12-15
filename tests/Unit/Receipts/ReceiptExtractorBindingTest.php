<?php

declare(strict_types=1);

use App\Receipts\Extractors\GeminiReceiptExtractor;
use App\Receipts\Extractors\OpenAiReceiptExtractor;
use App\Receipts\ReceiptExtractor;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

uses(TestCase::class);

it('resolves GeminiReceiptExtractor when provider is gemini', function (): void {
    Config::set('locha.receipts.provider', 'gemini');

    expect(resolve(ReceiptExtractor::class))->toBeInstanceOf(GeminiReceiptExtractor::class);
});

it('resolves OpenAiReceiptExtractor when provider is openai', function (): void {
    Config::set('locha.receipts.provider', 'openai');

    expect(resolve(ReceiptExtractor::class))->toBeInstanceOf(OpenAiReceiptExtractor::class);
});

it('throws InvalidArgumentException when provider is unknown', function (): void {
    Config::set('locha.receipts.provider', 'unknown-provider');

    expect(fn (): ReceiptExtractor => resolve(ReceiptExtractor::class))
        ->toThrow(InvalidArgumentException::class);
});
