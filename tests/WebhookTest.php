<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\Exception\WebhookVerificationException;
use Avatcado\Webhook\UnknownEvent;
use Avatcado\Webhook\Verifier;
use Avatcado\Webhook\WebhookTest as TestEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const BODY = "{ \"event\":\"test\", \"created_at\":\"2026-01-15\", \"data\":{\"message\":\"héllo\"} }\n";
    private const SECRET = 'local-synthetic-key';

    private static function signature(string $body = self::BODY, string $ts = '1000'): array
    {
        return [
            'X-Avatcado-Timestamp' => $ts,
            'X-Avatcado-Signature' => 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, self::SECRET),
        ];
    }

    public function testRawBodyAndFrameworkHeaderLists(): void
    {
        $headers = array_map(fn ($value) => [$value], self::signature());
        $event = Verifier::verify(self::BODY, $headers, self::SECRET, now: 1300);
        self::assertInstanceOf(TestEvent::class, $event);
        self::assertSame('héllo', $event->data->message);
        self::assertNull($event->deliveryId);
    }

    public function testLegacyOnlyAndUnknownSignedEvents(): void
    {
        $body = '{"event":"future","created_at":"2026","data":{"added":true}}';
        $headers = self::signature($body);
        $legacy = [
            'X-Vatly-Signature' => $headers['X-Avatcado-Signature'],
            'X-Vatly-Timestamp' => '1000',
        ];
        $event = Verifier::verify($body, $legacy, self::SECRET, now: 1000);
        self::assertInstanceOf(UnknownEvent::class, $event);
        self::assertTrue($event->data['added']);
    }

    public static function invalid(): iterable
    {
        $headers = self::signature();
        yield 'changed whitespace' => [trim(self::BODY), $headers];
        yield 'bad key' => [self::BODY, $headers, 1000, 'incorrect'];
        yield 'expired' => [self::BODY, $headers, 1301];
        yield 'future' => [self::BODY, $headers, 699];
        yield 'header spoofing' => [self::BODY, $headers + ['X-Avatcado-Event' => 'validation.failed']];
        yield 'missing signature' => [self::BODY, []];
        yield 'duplicates' => [self::BODY, $headers + ['x-avatcado-timestamp' => '1000']];
        yield 'conflict' => [self::BODY, $headers + ['X-Vatly-Timestamp' => '999']];
        yield 'partial legacy' => [self::BODY, $headers + ['X-Vatly-Timestamp' => '1000']];
        yield 'partial legacy event' => [self::BODY, $headers + ['X-Vatly-Event' => 'validation.failed']];
        yield 'mixed pair' => [self::BODY, [
            'X-Vatly-Signature' => $headers['X-Avatcado-Signature'],
            'X-Avatcado-Timestamp' => '1000',
        ]];
        foreach (['01000', '-1', '+1000', '1000.0', '1000 ', '1000,1000', '1000e0'] as $timestamp) {
            yield $timestamp => [self::BODY, self::signature(ts: $timestamp)];
        }
        foreach ([['1000', '1000'], [], null, 1000] as $timestamp) {
            yield [self::BODY, ['X-Avatcado-Timestamp' => $timestamp] + $headers];
        }
        foreach (['', '{}', '[]', '{"event":"test","created_at":"2026","data":{}}'] as $body) {
            yield [$body, self::signature($body)];
        }
    }

    #[DataProvider('invalid')]
    public function testInvalidCallbacks(
        string $body,
        array $headers,
        int $now = 1000,
        string $key = self::SECRET,
    ): void {
        try {
            Verifier::verify($body, $headers, $key, now: $now);
            self::fail('An invalid callback must fail closed.');
        } catch (WebhookVerificationException $error) {
            self::assertStringNotContainsString('héllo', (string) $error);
            self::assertStringNotContainsString('sha256=', (string) $error);
            self::assertStringNotContainsString(self::SECRET, (string) $error);
        }
    }

    public function testZeroToleranceRequiresTheCurrentSecond(): void
    {
        $this->expectException(WebhookVerificationException::class);
        Verifier::verify(self::BODY, self::signature(), self::SECRET, tolerance: 0, now: 1001);
    }

    public function testToleranceCannotExtendTheFiveMinuteWindow(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Verifier::verify(self::BODY, self::signature(), self::SECRET, tolerance: 301, now: 1301);
    }

    public function testOversizedSignedBodyIsRejected(): void
    {
        $body = self::BODY . str_repeat(' ', 2 * 1024 * 1024);
        $this->expectException(WebhookVerificationException::class);
        Verifier::verify($body, self::signature($body), self::SECRET, now: 1000);
    }
}
