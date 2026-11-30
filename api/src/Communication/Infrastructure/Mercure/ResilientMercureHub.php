<?php

namespace App\Communication\Infrastructure\Mercure;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\Jwt\TokenProviderInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

/**
 * Decorateur HubInterface : circuit breaker + publication best-effort.
 */
final class ResilientMercureHub implements HubInterface
{
    public function __construct(
        private readonly HubInterface $inner,
        private readonly MercureCircuitBreaker $circuitBreaker,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getUrl(): string
    {
        return $this->inner->getUrl();
    }

    public function getPublicUrl(): string
    {
        return $this->inner->getPublicUrl();
    }

    public function getProvider(): TokenProviderInterface
    {
        return $this->inner->getProvider();
    }

    public function getFactory(): ?TokenFactoryInterface
    {
        return $this->inner->getFactory();
    }

    public function publish(Update $update): string
    {
        if ($this->circuitBreaker->isOpen()) {
            $this->circuitBreaker->recordDropped();
            $this->logger->notice('Publication Mercure ignoree : circuit ouvert.', [
                'topics' => $update->getTopics(),
                'type' => $update->getType(),
                'circuit' => $this->circuitBreaker->status(),
            ]);

            return '';
        }

        try {
            $result = $this->inner->publish($update);
            $this->circuitBreaker->recordSuccess();

            return $result;
        } catch (\Throwable $exception) {
            $opensCircuit = $this->shouldOpenCircuit($exception);
            if ($opensCircuit) {
                $this->circuitBreaker->recordFailure();
            }

            $this->circuitBreaker->recordDropped();
            $this->logger->warning('Echec de publication Mercure.', [
                'exception' => $exception,
                'topics' => $update->getTopics(),
                'type' => $update->getType(),
                'circuit' => $this->circuitBreaker->status(),
                'opensCircuit' => $opensCircuit,
                ...$this->httpFailureContext($exception),
            ]);

            return '';
        }
    }

    /**
     * A 4xx is a rejected update (invalid topic, JWT). It will not recover by
     * dropping the next publications. Only hub outages open the circuit.
     */
    private function shouldOpenCircuit(\Throwable $exception): bool
    {
        $statusCode = $this->httpStatus($exception);
        if ($statusCode === null) {
            return true;
        }

        return $statusCode === 429 || $statusCode >= 500;
    }

    /**
     * @return array{statusCode?: int, hubResponse?: string}
     */
    private function httpFailureContext(\Throwable $exception): array
    {
        $http = $this->httpException($exception);
        if ($http === null) {
            return [];
        }

        $context = ['statusCode' => $http->getResponse()->getStatusCode()];

        try {
            $body = $http->getResponse()->getContent(false);
        } catch (\Throwable) {
            return $context;
        }

        if (is_string($body) && $body !== '') {
            $context['hubResponse'] = substr($body, 0, 500);
        }

        return $context;
    }

    private function httpStatus(\Throwable $exception): ?int
    {
        return $this->httpException($exception)?->getResponse()->getStatusCode();
    }

    private function httpException(\Throwable $exception): ?HttpExceptionInterface
    {
        $current = $exception;
        while ($current !== null) {
            if ($current instanceof HttpExceptionInterface) {
                return $current;
            }

            $current = $current->getPrevious();
        }

        return null;
    }
}
