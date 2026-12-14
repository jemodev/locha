<?php

declare(strict_types=1);

namespace App\Receipts\Extractors;

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Receipts\ReceiptExtractor;
use App\Receipts\ReceiptPrompt;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Psr\Log\LoggerInterface;

final readonly class GeminiReceiptExtractor implements ReceiptExtractor
{
    public function __construct(
        private Factory $http,
        private Repository $config,
        private LoggerInterface $logger,
        private ReceiptPrompt $prompt,
    ) {}

    public function extract(ReceiptImageData $image): ReceiptData
    {
        $apiKey = $this->config->get('services.gemini.key');
        $model = (string) $this->config->get('services.gemini.model');

        if (!is_string($apiKey) || trim($apiKey) === '') {
            $this->logger->warning('Gemini receipt extraction aborted because API key is missing.', [
                'reason' => 'missing_api_key',
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        $baseUrl = rtrim((string) $this->config->get('services.gemini.url'), '/');
        $endpoint = sprintf('%s/models/%s:generateContent', $baseUrl, $model);

        try {
            $response = $this->http
                ->timeout((int) $this->config->get('services.gemini.timeout'))
                ->connectTimeout((int) $this->config->get('services.gemini.connect_timeout'))
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->post($endpoint, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $this->prompt->instructions($image->categoryNames)],
                                [
                                    'inline_data' => [
                                        'mime_type' => $image->mimeType,
                                        'data' => base64_encode($image->contents),
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->prompt->schema(),
                    ],
                ]);
        } catch (ConnectionException) {
            $this->logger->warning('Gemini receipt extraction failed to connect.', [
                'reason' => 'connection_failed',
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        if (!$response->successful()) {
            $this->logger->warning('Gemini receipt extraction returned an error response.', [
                'reason' => 'http_error',
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if (!is_string($text)) {
            $this->logger->warning('Gemini receipt extraction returned no text candidate.', [
                'reason' => 'missing_text',
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        $decoded = json_decode($text, true);

        if (!is_array($decoded)) {
            $this->logger->warning('Gemini receipt extraction returned invalid JSON.', [
                'reason' => 'invalid_json',
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        return ReceiptData::fromExtraction($decoded);
    }
}
