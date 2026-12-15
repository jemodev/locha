<?php

declare(strict_types=1);

use App\Receipts\ReceiptPrompt;

it('keeps Gemini schema and OpenAI strict JSON schema properties aligned', function (): void {
    $prompt = new ReceiptPrompt;
    $geminiSchema = $prompt->schema();
    $openAiSchema = $prompt->jsonSchema();

    $geminiKeys = array_keys($geminiSchema['properties']);
    $openAiKeys = array_keys($openAiSchema['properties']);

    expect($openAiKeys)->toBe($geminiKeys)
        ->and($openAiSchema['required'])->toBe($openAiKeys)
        ->and($openAiSchema['additionalProperties'])->toBeFalse()
        ->and(array_keys($openAiSchema['properties']['items']['items']['properties']))
        ->toBe(array_keys($geminiSchema['properties']['items']['items']['properties']))
        ->and($openAiSchema['properties']['items']['items']['required'])
        ->toBe(array_keys($openAiSchema['properties']['items']['items']['properties']));
});
