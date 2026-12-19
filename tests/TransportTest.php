<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\Client;
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Http\Psr18Transport;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class TransportTest extends TestCase
{
    public static function interrupted(): iterable
    {
        yield [401, [], null];
        yield [302, [], null];
        yield [429, ['Retry-After' => '60'], 60];
        yield [503, ['Retry-After' => '60'], 60];
        yield [503, ['Retry-After' => ['60', '0']], null];
    }

    #[DataProvider('interrupted')]
    public function testPsr18BrokenBodyRespectsHttpStatusAndDelay(int $status, array $headers, ?int $seconds): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('read')->willThrowException(new \RuntimeException('private'));
        $stream->method('getContents')->willThrowException(new \RuntimeException('private'));
        $stream->expects(self::once())->method('close');
        $response = new Response($status, $headers + ['X-Request-Id' => 'partial'], $stream);
        $transport = $this->createMock(ClientInterface::class);
        $transport->expects(self::once())->method('sendRequest')->willReturn($response);
        $factory = new HttpFactory();
        $http = new Psr18Transport($transport, $factory, $factory);
        $client = new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0);
        try {
            $client->rates->list();
            self::fail('Expected an HTTP error.');
        } catch (AvatcadoException $error) {
            self::assertSame($status, $error->statusCode);
            self::assertSame('partial', $error->requestId);
            self::assertSame($seconds, $error->rateLimit->retryAfter);
            self::assertNull($error->getPrevious());
        }
    }

    public function testPsr18EarlyEofWithCompleteJsonDoesNotAuthorizeAnotherWrite(): void
    {
        $body = '{"error":{"code":"burst_limit_exceeded","message":"wait"},"meta":{"request_id":"first"}}';
        $response = new Response(429, ['Content-Length' => (string) (strlen($body) + 1)], $body);
        $transport = $this->createMock(ClientInterface::class);
        $transport->expects(self::once())->method('sendRequest')->willReturn($response);
        $factory = new HttpFactory();
        $http = new Psr18Transport($transport, $factory, $factory);
        $client = new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0);
        $this->expectException(\Avatcado\Exception\RateLimitException::class);
        $client->webhooks->test();
    }

    public function testPsr18CapsSuccessfulBodyAndClosesStream(): void
    {
        $body = '{"data":[],"meta":{"request_id":"large"}}' . str_repeat(' ', 8 * 1024 * 1024);
        $response = new Response(200, [], $body);
        $transport = $this->createMock(ClientInterface::class);
        $transport->expects(self::once())->method('sendRequest')->willReturn($response);
        $factory = new HttpFactory();
        $http = new Psr18Transport($transport, $factory, $factory);
        $this->expectException(UnexpectedResponseException::class);
        try {
            (new Client(Contract::KEY, $http, maxRetries: 1))->rates->list();
        } finally {
            self::assertFalse($response->getBody()->isReadable());
        }
    }

    public function testPsr18HeadersBodyAndStreamCleanup(): void
    {
        $transport = new class implements ClientInterface {
            public RequestInterface $request;
            public ResponseInterface $response;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                return $this->response = new Response(
                    200,
                    ['x-burst-remaining' => '0'],
                    '{"data":{"url":"https://example.test","enabled":false,"created_at":"2026",'
                    . '"signing_secret":"synthetic"},"meta":{"request_id":"example"}}',
                );
            }
        };
        $factory = new HttpFactory();
        $http = new Psr18Transport($transport, $factory, $factory);
        $client = new Client(Contract::KEY, $http, 'https://proxy.example.test/service');
        $config = $client->webhooks->setConfig('https://example.test', false);

        self::assertSame('PUT', $transport->request->getMethod());
        $target = 'https://proxy.example.test/service/v1/webhooks/config';
        self::assertSame($target, (string) $transport->request->getUri());
        self::assertSame('Bearer ' . Contract::KEY, $transport->request->getHeaderLine('Authorization'));
        self::assertSame('{"url":"https://example.test","enabled":false}', (string) $transport->request->getBody());
        self::assertSame(0, $config->rateLimit->burstRemaining);
        self::assertFalse($config->data->enabled);
        self::assertFalse($transport->response->getBody()->isReadable());
        self::assertStringNotContainsString('synthetic', print_r($config, true));
    }

    public function testPsr18ExceptionNeverLeaksUnderlyingRequest(): void
    {
        $transport = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new \RuntimeException('Unexpected key ' . $request->getHeaderLine('Authorization'));
            }
        };
        $factory = new HttpFactory();
        $client = new Client(Contract::KEY, new Psr18Transport($transport, $factory, $factory));
        $this->expectException(NetworkException::class);
        $client->rates->list();
    }
}
