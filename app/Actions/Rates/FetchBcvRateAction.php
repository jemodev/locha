<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Psr\Log\LoggerInterface;

final readonly class FetchBcvRateAction
{
    public function __construct(
        private Factory $http,
        private Repository $config,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(): ?string
    {
        $url = (string) $this->config->get('services.bcv.url');

        try {
            $response = $this->http
                ->timeout((int) $this->config->get('services.bcv.timeout'))
                ->connectTimeout((int) $this->config->get('services.bcv.connect_timeout'))
                ->get($url);
        } catch (ConnectionException $e) {
            $this->logger->warning('BCV rate fetch failed to connect.', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (!$response->successful()) {
            $this->logger->warning('BCV rate fetch returned a non-successful response.', [
                'url' => $url,
                'status' => $response->status(),
            ]);

            return null;
        }

        if (preg_match('/<div[^>]*id="dolar"[^>]*>.*?<strong[^>]*>\s*(?<![\d.,])(\d{1,3}(?:\.\d{3})*,\d+)(?![\d.,])\s*<\/strong>/s', $response->body(), $matches) !== 1) {
            $this->logger->warning('BCV rate could not be parsed from the response.', ['url' => $url]);

            return null;
        }

        $rate = str_replace(',', '.', str_replace('.', '', $matches[1]));

        if (!is_numeric($rate) || bccomp($rate, '0', 8) <= 0) {
            $this->logger->warning('BCV rate parsed to a non-positive value.', [
                'url' => $url,
                'value' => $matches[1],
            ]);

            return null;
        }

        return bcadd($rate, '0.00005', 4);
    }
}
