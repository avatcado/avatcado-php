<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\Client;
use Avatcado\Exception\CancelledException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Model\BatchFailure;
use Avatcado\Testing\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private static function fixture(string $name): array
    {
        $cases = array_column(Contract::corpus()['cases'], null, 'id');
        return $cases[$name]['response']['body'];
    }

    public static function invalidConfiguration(): iterable
    {
        foreach (['', "key\nsecret", "a b", "a\r\nX-Header: extra"] as $key) {
            yield [['apiKey' => $key]];
        }
        $urls = ['', 'file:///path', 'http://example.test', 'https://user@host', 'https://x#a', 'https://x?y'];
        foreach ($urls as $url) {
            yield [['baseUrl' => $url]];
        }
        foreach ([INF, NAN, 0, -1.0] as $duration) {
            yield [['timeout' => $duration]];
            yield [['totalTimeout' => $duration]];
        }
        yield [['maxRetryDelay' => -1]];
        yield [['maxRetries' => -1]];
        yield [['maxRetries' => 11]];
    }

    #[DataProvider('invalidConfiguration')]
    public function testInvalidConfigurationFailsBeforeDispatch(array $options): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Client(...($options + ['apiKey' => Contract::KEY]));
    }

    public static function invalidParameters(): iterable
    {
        yield [fn ($client) => $client->rates->get('../webhooks/config')];
        yield [fn ($client) => $client->rates->list("trace\r\nextra")];
        yield [fn ($client) => $client->vat->validateBatch([])];
        yield [fn ($client) => $client->vat->validateBatch(['one' => 'NL'])];
        yield [fn ($client) => $client->vat->validateBatch([42])];
        yield [fn ($client) => $client->vat->validateBatch(array_fill(0, 51, 'DE123'))];
        yield [fn ($client) => $client->asyncVat->validateBatch(array_fill(0, 1001, 'DE123'))];
        yield [fn ($client) => $client->webhooks->setConfig('http://insecure.example.test')];
        yield [fn ($client) => $client->webhooks->listDeliveries(limit: 0)];
        yield [fn ($client) => $client->webhooks->listDeliveries(limit: 51)];
        yield [fn ($client) => $client->webhooks->listDeliveries(status: 'other')];
        yield [fn ($client) => $client->webhooks->listDeliveries(cursor: 'invalid')];
        yield [fn ($client) => $client->webhooks->replayDelivery('../config')];
    }

    #[DataProvider('invalidParameters')]
    public function testInvalidParametersFailBeforeDispatch(callable $call): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $call(new Client(Contract::KEY, new FakeTransport()));
    }

    public function testParameterEscapingAndExplicitFalse(): void
    {
        $http = (new FakeTransport())->vat('DE111111111');
        $client = new Client(Contract::KEY, $http, 'https://proxy.example.test/subpath/');
        $client->vat->validate('DE 11&x=3', 'NL+01?', false, false);
        self::assertSame(
            'https://proxy.example.test/subpath/v1/validate?vat_number=DE%2011%26x%3D3'
            . '&requester_vat_number=NL%2B01%3F&cache=false&fallback=false',
            $http->requests()[0]->url,
        );
    }

    public function testMissingFieldsAndFutureMetadata(): void
    {
        $body = self::fixture('valid');
        unset($body['data']['company']);
        $body['meta'] = ['request_id' => 'older', 'future' => ['a' => [1, null, false]]];
        $http = (new FakeTransport())->respond(200, $body);
        $result = (new Client(Contract::KEY, $http))->vat->validate('DE111111111');
        self::assertNull($result->meta->source);
        self::assertNull($result->meta->stale);
        self::assertNull($result->data->company);
        self::assertNull($result->data->consultationNumber);
        self::assertSame($body, $result->raw());
    }

    public function testInvalidIsDifferentFromMissingOrUnparseable(): void
    {
        foreach (['false', 0, null, []] as $value) {
            $body = self::fixture('invalid');
            $body['data']['valid'] = $value;
            $http = (new FakeTransport())->respond(200, $body);
            try {
                (new Client(Contract::KEY, $http))->vat->validate('DE000000000');
                self::fail('Expected a parse error.');
            } catch (UnexpectedResponseException $error) {
                self::assertSame('parse_error', $error->errorCode);
            }
        }
    }

    public function testBatchItemMayHaveOnlyMetaNumber(): void
    {
        $body = self::fixture('batch-mixed');
        unset($body['data']['results'][2]['error']['vat_number']);
        $http = (new FakeTransport())->respond(200, $body);
        $result = (new Client(Contract::KEY, $http))->vat->validateBatch(['a', 'b', 'c', 'd']);
        $item = $result->data->results[2];
        self::assertInstanceOf(BatchFailure::class, $item);
        self::assertSame('DE999999999', $item->error->vatNumber);
    }

    public function testInconsistentBatchSummaryFailsClosed(): void
    {
        $body = self::fixture('batch-mixed');
        $body['data']['summary']['succeeded'] = 1;
        $http = (new FakeTransport())->respond(200, $body);
        $this->expectException(UnexpectedResponseException::class);
        (new Client(Contract::KEY, $http))->vat->validateBatch(['a', 'b', 'c', 'd']);
    }

    public function testMissingQueuedBatchIdFailsClosed(): void
    {
        $body = self::fixture('async-batch');
        $body['data']['batch_id'] = null;
        $http = (new FakeTransport())->respond(202, $body);
        $this->expectException(UnexpectedResponseException::class);
        (new Client(Contract::KEY, $http))->asyncVat->validateBatch(['a', 'b', 'c']);
    }

    public function testReceiverFailureAndCursor(): void
    {
        $body = self::fixture('deliveries');
        $body['data']['has_more'] = true;
        $body['data']['deliveries'][0]['duration_ms'] = null;
        $body['data']['deliveries'][0]['response_status'] = null;
        $body['data']['deliveries'][0]['success'] = false;
        $http = (new FakeTransport())->respond(200, $body)->respond(200, [
            'data' => ['success' => false, 'status_code' => null, 'duration_ms' => 1000],
            'meta' => ['request_id' => 'test'],
        ]);
        $client = new Client(Contract::KEY, $http);
        $page = $client->webhooks->listDeliveries()->data;
        self::assertSame($page->deliveries[0]->id, $page->nextCursor);
        self::assertNull($page->deliveries[0]->responseStatus);
        self::assertFalse($client->webhooks->test()->data->success);
    }

    public function testCancellationDuringRetryWait(): void
    {
        $http = (new FakeTransport())->error(503, 'upstream_unavailable');
        $start = hrtime(true);
        $client = new Client(
            Contract::KEY,
            $http,
            maxRetries: 1,
            cancelled: static fn () => hrtime(true) - $start > 10_000_000,
        );
        try {
            $client->rates->list();
            self::fail('Expected cancellation.');
        } catch (CancelledException) {
            self::assertCount(1, $http->requests());
        }
    }

    public function testRespectRetryAfterDateAndMaximum(): void
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T', time() + 120);
        $http = (new FakeTransport())->respond(503, 'overloaded', ['Retry-After' => $date]);
        try {
            (new Client(Contract::KEY, $http, maxRetries: 2, maxRetryDelay: 1))->rates->list();
            self::fail('Expected outage.');
        } catch (UpstreamException $error) {
            self::assertGreaterThan(110, $error->rateLimit->retryAfter);
        }
    }

    public function testNeverShortenAnOversizedRetryAfterValue(): void
    {
        $http = (new FakeTransport())->respond(429, ['error' => ['code' => 'burst_limit_exceeded']], [
            'Retry-After' => '99999999999999999999999999999999999',
        ]);
        $this->expectException(RateLimitException::class);
        (new Client(Contract::KEY, $http, maxRetries: 2, maxRetryDelay: 0))->rates->list();
    }
}
