<?php

namespace App\Tests\Communication;

use App\Communication\Infrastructure\Mercure\MercureCircuitBreaker;
use App\Communication\Infrastructure\Mercure\ResilientMercureHub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mercure\Exception\RuntimeException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class ResilientMercureHubTest extends TestCase
{
    public function testClientErrorDoesNotOpenTheCircuit(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(400);
        $response->method('getContent')->with(false)->willReturn('topic resolves into the reserved namespace');

        $httpException = $this->createMock(HttpExceptionInterface::class);
        $httpException->method('getResponse')->willReturn($response);

        $inner = $this->createMock(HubInterface::class);
        $inner->expects(self::exactly(2))->method('publish')->willThrowException(
            new RuntimeException('Failed to send an update.', 0, $httpException)
        );

        $hub = new ResilientMercureHub($inner, new MercureCircuitBreaker(new ArrayAdapter(), 60), new NullLogger());
        $update = new Update('https://example.test/instances/dentalsoft/users/1/notifications', '{}', true);

        self::assertSame('', $hub->publish($update));
        self::assertSame('', $hub->publish($update));
    }
}
