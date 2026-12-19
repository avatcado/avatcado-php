<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\Client;
use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\CancelledException;
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\TimeoutException;
use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Http\Request;
use Avatcado\Http\Response;
use Avatcado\Http\Transport;
use Avatcado\Model\RateLimit;
use Avatcado\Testing\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReliabilityTest extends TestCase
{
    private const BURST = '{"error":{"code":"burst_limit_exceeded","message":"wait"},"meta":{"request_id":"r"}}';

    public static function ambiguousRefusals(): iterable
    {
        $body = self::BURST;
        yield 'duplicate code' => [str_replace('"code":', '"code":"rate_limit_exceeded","code":', $body)];
        yield 'escaped duplicate code' => [str_replace('"code":', '"code":"rate_limit_exceeded","co\u0064e":', $body)];
        yield 'duplicate envelope' => ['{"error":{},' . substr($body, 1)];
        yield 'invalid UTF-8' => [str_replace('wait', "\xff", $body)];
        yield 'truncated JSON' => [substr($body, 0, -1)];
        yield 'extra document' => [$body . '{}'];
        yield 'premature EOF' => [$body, ['Content-Length' => (string) (strlen($body) + 10)]];
        yield 'wrong length' => [$body, ['Content-Length' => '1']];
        yield 'invalid length' => [$body, ['Content-Length' => 'unknown']];
        yield 'ambiguous framing' => [
            $body,
            ['Content-Length' => (string) strlen($body), 'Transfer-Encoding' => 'chunked'],
        ];
        yield 'conflicting lengths' => [
            $body,
            ['Content-Length' => '1', 'content-length' => (string) strlen($body)],
        ];
        yield 'combined IDs' => [
            str_replace('"r"', '"left, right"', $body),
            ['X-Request-Id' => 'left, right'],
        ];
        yield 'conflicting IDs' => [$body, ['X-Request-Id' => 'other', 'x-request-id' => 'r']];
    }

    #[DataProvider('ambiguousRefusals')]
    public function testIncompleteRefusalNeverResubmits(string $body, array $headers = []): void
    {
        $http = (new FakeTransport())->respond(429, $body, $headers)->error(403, 'forbidden');
        try {
            (new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0))
                ->asyncVat->validate('DE111111111');
            self::fail('Expected a refusal.');
        } catch (AvatcadoException $error) {
            self::assertCount(1, $http->requests());
            self::assertInstanceOf(RateLimitException::class, $error);
            self::assertFalse($error->confirmedBurst);
        }
    }

    public function testCorrectLengthAllowsAConfirmedBurstRetry(): void
    {
        $http = (new FakeTransport())
            ->respond(429, self::BURST, ['Content-Length' => (string) strlen(self::BURST)])
            ->error(403, 'forbidden');
        $this->expectException(\Avatcado\Exception\ForbiddenException::class);
        (new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0))->webhooks->test();
    }

    public static function interruptedReads(): iterable
    {
        foreach ([TimeoutException::class, NetworkException::class] as $type) {
            yield [$type, 503, -1];
            foreach ([401, 403, 429, 503] as $status) {
                yield [$type, $status, $status === 503 ? 60 : 0];
            }
        }
    }

    #[DataProvider('interruptedReads')]
    public function testTransportFailurePreservesRefusalAndRetryDelay(string $type, int $status, int $delay): void
    {
        $limits = new RateLimit(retryAfter: $delay);
        $http = (new FakeTransport())->fail(new $type('private', $status, 'private', $limits))
            ->error(403, 'forbidden');
        try {
            (new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0))->rates->list();
            self::fail('Expected an interrupted read.');
        } catch (AvatcadoException $error) {
            self::assertCount(1, $http->requests());
            self::assertInstanceOf($type, $error);
            self::assertSame($status, $error->statusCode);
            self::assertSame($limits->retryAfter, $error->rateLimit->retryAfter);
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString('private', (string) $error);
        }
    }

    public function testRetryableTransportTimeoutCanRecoverOnGet(): void
    {
        $http = (new FakeTransport())
            ->fail(new TimeoutException('timeout', 503, rateLimit: new RateLimit(retryAfter: 0)))
            ->vat('DE111111111');
        $client = new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0);
        self::assertTrue($client->vat->validate('DE111111111')->data->valid);
        $http->assertDone();
    }

    public static function writes(): iterable
    {
        yield 'queued work' => [fn (Client $client) => $client->asyncVat->validate('DE111111111')];
        yield 'queued batch' => [fn (Client $client) => $client->asyncVat->validateBatch(['DE111111111'])];
        yield 'synchronous batch' => [fn (Client $client) => $client->vat->validateBatch(['DE111111111'])];
        yield 'config' => [fn (Client $client) => $client->webhooks->setConfig('https://hooks.example.test')];
        yield 'delete' => [fn (Client $client) => $client->webhooks->deleteConfig()];
        yield 'test' => [fn (Client $client) => $client->webhooks->test()];
        yield 'replay' => [fn (Client $client) => $client->webhooks->replayDelivery(
            '00000000-0000-4000-8000-000000000001',
        )];
    }

    #[DataProvider('writes')]
    public function testAmbiguousOutcomeNeverResubmitsWork(callable $call): void
    {
        foreach (
            [
            (new FakeTransport())->fail(),
            (new FakeTransport())->fail(new TimeoutException('timeout')),
            (new FakeTransport())->error(503, 'upstream_unavailable'),
            (new FakeTransport())->error(503, 'burst_limit_exceeded'),
            (new FakeTransport())->respond(429, 'malformed'),
            (new FakeTransport())->respond(429, ['error' => ['code' => 'burst_limit_exceeded']]),
            (new FakeTransport())->respond(429, [
                'error' => ['code' => 'burst_limit_exceeded', 'message' => 'Retry later'],
                'meta' => ['request_id' => 'offline'],
                'data' => ['accepted' => true],
            ]),
            (new FakeTransport())->respond(429, [
                'error' => ['code' => 'burst_limit_exceeded', 'message' => 'Retry later'],
                'meta' => ['request_id' => 'offline'],
            ], ['Retry-After' => '1, 0']),
            (new FakeTransport())->error(429, 'rate_limit_exceeded'),
            ] as $http
        ) {
            try {
                $call(new Client(Contract::KEY, $http, maxRetries: 2, maxRetryDelay: 0));
                self::fail('Expected failure.');
            } catch (AvatcadoException $error) {
                self::assertCount(1, $http->requests());
            }
        }
    }

    #[DataProvider('writes')]
    public function testExplicitPreDispatchBurstMayRetryWhenOptedIn(callable $call): void
    {
        $http = (new FakeTransport())->error(429, 'burst_limit_exceeded')->error(503, 'upstream_unavailable');
        $this->expectException(UpstreamException::class);
        try {
            $call(new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0));
        } finally {
            $http->assertDone();
            self::assertSame($http->requests()[0]->body, $http->requests()[1]->body);
        }
    }

    public function testGetRetriesKeepTheCallerTraceIdAndUseTheRemainingBudget(): void
    {
        $http = (new FakeTransport())->fail()->error(503, 'upstream_unavailable')->vat('DE000000000', false);
        $client = new Client(Contract::KEY, $http, maxRetries: 2, totalTimeout: 4.0, maxRetryDelay: 0);
        self::assertFalse($client->vat->validate('DE000000000', requestId: 'trace-123')->data->valid);
        $http->assertDone();
        foreach ($http->requests() as $request) {
            self::assertSame('trace-123', $request->headers['X-Request-Id']);
            self::assertLessThanOrEqual(4.0, $request->timeout);
        }
    }

    public function testNoRetriesByDefault(): void
    {
        $http = (new FakeTransport())->error(503, 'upstream_unavailable');
        $this->expectException(UpstreamException::class);
        (new Client(Contract::KEY, $http))->vat->validate('DE999999999');
    }

    public static function invalidDelays(): iterable
    {
        yield [['Retry-After' => '']];
        yield [['Retry-After' => '0.5']];
        yield [['Retry-After' => '1, 0']];
        yield [['Retry-After' => '120', 'retry-after' => '0']];
        yield [['Retry-After' => 'tomorrow']];
        yield [['Retry-After' => str_repeat('9', 90)]];
        yield [['Retry-After' => gmdate('D, d M Y H:i:s \G\M\T', time() + 120)]];
    }

    #[DataProvider('invalidDelays')]
    public function testNoRetryWithInvalidOrExcessiveDelay(array $headers): void
    {
        $http = (new FakeTransport())->respond(503, '', $headers)->vat('DE111111111');
        try {
            (new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0))->vat->validate('DE111111111');
            self::fail('An explicit delay was ignored.');
        } catch (UpstreamException $error) {
            self::assertSame(503, $error->statusCode);
            self::assertCount(1, $http->requests());
        }
    }

    public function testAnElapsedHttpDateAllowsARetry(): void
    {
        $headers = ['Retry-After' => gmdate('D, d M Y H:i:s \G\M\T', time() - 120)];
        $http = (new FakeTransport())->respond(503, '', $headers)->vat('DE111111111');
        $client = new Client(Contract::KEY, $http, maxRetries: 1, maxRetryDelay: 0);
        self::assertTrue($client->vat->validate('DE111111111')->data->valid);
        $http->assertDone();
    }

    public function testRateLimitBeyondBudgetIsReturnedWithoutSleeping(): void
    {
        $http = (new FakeTransport())->respond(429, ['error' => ['code' => 'burst_limit_exceeded']], [
            'Retry-After' => '30',
            'X-RateLimit-Limit' => '500',
            'X-RateLimit-Remaining' => '123',
            'X-RateLimit-Reset' => '2026-03-01T00:00:00Z',
            'X-Burst-Limit' => '10',
            'X-Burst-Remaining' => '0',
            'X-Request-Id' => 'gateway-id',
        ]);
        try {
            (new Client(Contract::KEY, $http, totalTimeout: 1, maxRetries: 1))->rates->list();
            self::fail('Expected a burst error.');
        } catch (RateLimitException $error) {
            self::assertSame('gateway-id', $error->requestId);
            self::assertSame(30, $error->rateLimit->retryAfter);
            self::assertSame(500, $error->rateLimit->limit);
            self::assertSame(123, $error->rateLimit->remaining);
            self::assertSame('2026-03-01T00:00:00Z', $error->rateLimit->reset);
            self::assertSame(10, $error->rateLimit->burstLimit);
            self::assertSame(0, $error->rateLimit->burstRemaining);
        }
    }

    public function testCancellationPreventsSendingTheRequest(): void
    {
        $client = new Client(Contract::KEY, new FakeTransport(), cancelled: static fn () => true);
        $this->expectException(CancelledException::class);
        $client->rates->list();
    }

    public function testLateTransportResponseCannotExceedTheDeadlineSilently(): void
    {
        $http = new class implements Transport {
            public function send(Request $request): Response
            {
                usleep(3000);
                return new Response(200, '{"data":[],"meta":{"request_id":"late"}}');
            }
        };
        $this->expectException(TimeoutException::class);
        (new Client(Contract::KEY, $http, totalTimeout: 0.001))->rates->list();
    }

    public function testSensitiveDataStaysOutOfExceptionsAndDebugOutput(): void
    {
        $http = (new FakeTransport())->respond(429, [
            'error' => [
                'code' => 'avat_live_private',
                'message' => 'DE123456789',
                'docs_url' => 'https://docs.avatcado.com/errors/avat_live_private',
                'upgrade_url' => 'https://www.avatcado.com/dashboard/billing?ref=avat_live_private',
            ],
        ]);
        $client = new Client('avat_live_private', $http);
        try {
            $client->vat->validate('DE123456789');
            self::fail('Expected an error.');
        } catch (RateLimitException $error) {
            self::assertNull($error->docsUrl);
            self::assertNull($error->upgradeUrl);
            $objects = [$error, $client, $http, $http->requests()];
            $log = (string) $error . print_r($objects, true) . json_encode($objects, JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('avat_live_private', $log);
            self::assertStringNotContainsString('DE123456789', $log);
        }
    }

    public function testExceptionStringDoesNotExposeThirdPartyStackArguments(): void
    {
        $client = new Client(Contract::KEY, (new FakeTransport())->error(503, 'upstream_unavailable'));
        $framework = static fn (string $number) => $client->vat->validate($number);
        try {
            $framework('DE123456789');
            self::fail('Expected an outage.');
        } catch (UpstreamException $error) {
            self::assertStringNotContainsString('DE123456789', (string) $error);
            self::assertStringContainsString($error->getMessage(), (string) $error);
        }
    }

    public function testTransportExceptionIsSanitized(): void
    {
        $http = new class implements Transport {
            public function send(Request $request): Response
            {
                throw new \RuntimeException('DE123456789 ' . $request->headers['Authorization']);
            }
        };
        try {
            (new Client(Contract::KEY, $http))->vat->validate('DE123456789');
            self::fail('Expected a transport error.');
        } catch (NetworkException $error) {
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString(Contract::KEY, (string) $error);
            self::assertStringNotContainsString('DE123456789', (string) $error);
        }
    }

    public static function malformed(): iterable
    {
        yield ['[]'];
        yield [''];
        yield ['null'];
        yield ['not JSON'];
        yield ['{"data":[],"meta":{}}'];
        yield ['{"data":[],"meta":{"request_id":123}}'];
        yield ['{"data":[],"data":[],"meta":{"request_id":"x"}}'];
        yield ['{"data":[],"meta":{"request_id":"x","request\u005fid":"y"}}'];
        yield ['{"data":{},"meta":{"request_id":"x"}}'];
        yield ['{"data":[],"meta":{"request_id":"x"},"error":{}}'];
    }

    #[DataProvider('malformed')]
    public function testMalformedResponse(string $body): void
    {
        $http = (new FakeTransport())->respond(200, $body, ['X-Request-Id' => 'trace']);
        try {
            (new Client(Contract::KEY, $http))->rates->list();
            self::fail('Expected a parse error.');
        } catch (UnexpectedResponseException $error) {
            self::assertSame(200, $error->statusCode);
            self::assertSame('trace', $error->requestId);
        }
    }
}
