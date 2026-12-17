<?php

declare(strict_types=1);

use App\Receipts\ReceiptPrompt;

it('keeps receipt instructions compact and includes the available categories', function (): void {
    $instructions = (new ReceiptPrompt)->instructions(['Mercado', 'Transporte']);

    expect(strlen($instructions))->toBeLessThan(850)
        ->and($instructions)->toContain('Mercado, Transporte', 'VES', 'USD', 'IVA');
});

it('keeps Gemini schema and OpenAI strict JSON schema properties aligned with five item fields', function (): void {
    $prompt = new ReceiptPrompt;
    $geminiSchema = $prompt->schema();
    $openAiSchema = $prompt->jsonSchema();

    $geminiKeys = array_keys($geminiSchema['properties']);
    $openAiKeys = array_keys($openAiSchema['properties']);
    $expectedItemKeys = ['description', 'quantity', 'unit_price', 'discount', 'line_total'];

    expect($openAiKeys)->toBe($geminiKeys)
        ->and($openAiSchema['required'])->toBe($openAiKeys)
        ->and($openAiSchema['additionalProperties'])->toBeFalse()
        ->and(array_keys($geminiSchema['properties']['items']['items']['properties']))
        ->toBe($expectedItemKeys)
        ->and(array_keys($openAiSchema['properties']['items']['items']['properties']))
        ->toBe($expectedItemKeys)
        ->and($openAiSchema['properties']['items']['items']['required'])
        ->toBe($expectedItemKeys)
        ->and($prompt->instructions(['Mercado']))
        ->toContain('quantity', 'unit_price', 'discount', 'line_total', 'per-unit discount, multiply it by quantity');
});
