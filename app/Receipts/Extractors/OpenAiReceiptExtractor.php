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

final readonly class OpenAiReceiptExtractor implements ReceiptExtractor
{
    public function __construct(
        private Factory $http,
        private Repository $config,
        private LoggerInterface $logger,
        private ReceiptPrompt $prompt,
    ) {}

    public function extract(ReceiptImageData $image): ReceiptData
    {
        $apiKey = $this->config->get('services.openai.key');
        $model = (string) $this->config->get('services.openai.model');

        if (!is_string($apiKey) || trim($apiKey) === '') {
            $this->logger->warning('OpenAI receipt extraction aborted because API key is missing.', [
                'reason' => 'missing_api_key',
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        $baseUrl = rtrim((string) $this->config->get('services.openai.url'), '/');
        $endpoint = sprintf('%s/chat/completions', $baseUrl);

        try {
            $response = $this->http
                ->timeout((int) $this->config->get('services.openai.timeout'))
                ->connectTimeout((int) $this->config->get('services.openai.connect_timeout'))
                ->withToken($apiKey)
                ->acceptJson()
                ->post($endpoint, [
                    'model' => $model,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => $this->prompt->instructions($image->categoryNames),
                                ],
                                [
                                    'type' => 'image_url',
                                    'image_url' => [
                                        'url' => sprintf('data:%s;base64,%s', $image->mimeType, base64_encode($image->contents)),
                                        'detail' => 'high',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => [
                            'name' => 'receipt_extraction',
                            'strict' => true,
                            'schema' => $this->prompt->jsonSchema(),
                        ],
                    ],
                ]);
        } catch (ConnectionException) {
            $this->logger->warning('OpenAI receipt extraction failed to connect.', [
                'reason' => 'connection_failed',
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        if (!$response->successful()) {
            $this->logger->warning('OpenAI receipt extraction returned an error response.', [
                'reason' => 'http_error',
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        $text = $response->json('choices.0.message.content');

        if (!is_string($text)) {
            $this->logger->warning('OpenAI receipt extraction returned no message content.', [
                'reason' => 'missing_text',
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        $decoded = json_decode($text, true);

        if (!is_array($decoded)) {
            $this->logger->warning('OpenAI receipt extraction returned invalid JSON.', [
                'reason' => 'invalid_json',
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new ReceiptUnreadableException('Receipt could not be read.');
        }

        return ReceiptData::fromExtraction($decoded);
    }
}
