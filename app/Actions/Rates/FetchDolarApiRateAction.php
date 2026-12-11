<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Psr\Log\LoggerInterface;

final readonly class FetchDolarApiRateAction
{
    public function __construct(
        private Factory $http,
        private Repository $config,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(): ?string
    {
        $url = (string) $this->config->get('services.dolarapi.url');

        try {
            $response = $this->http
                ->timeout((int) $this->config->get('services.dolarapi.timeout'))
                ->connectTimeout((int) $this->config->get('services.dolarapi.connect_timeout'))
                ->get($url);
        } catch (ConnectionException $e) {
            $this->logger->warning('DolarApi rate fetch failed to connect.', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (!$response->successful()) {
            $this->logger->warning('DolarApi rate fetch returned a non-successful response.', [
                'url' => $url,
                'status' => $response->status(),
            ]);

            return null;
        }

        $promedio = $response->json('promedio');

        if (!is_numeric($promedio) || (float) $promedio <= 0) {
            $this->logger->warning('DolarApi rate payload has an invalid average.', [
                'url' => $url,
                'value' => $promedio,
            ]);

            return null;
        }

        return bcadd(sprintf('%.8F', (float) $promedio), '0.00005', 4);
    }
}
