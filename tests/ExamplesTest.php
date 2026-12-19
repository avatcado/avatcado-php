<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\Client;
use Avatcado\Example\Checkout;
use Avatcado\Example\Decision;
use Avatcado\Example\Inbox;
use Avatcado\Exception\AuthenticationException;
use Avatcado\Exception\WebhookVerificationException;
use Avatcado\Testing\FakeTransport;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExamplesTest extends TestCase
{
    public static function scenarios(): iterable
    {
        yield 'valid' => ['valid', 'simulated_positive'];
        yield 'valid without a public company' => ['missing-details', 'simulated_positive'];
        yield 'not registered' => ['not-registered', 'simulated_negative'];
        yield 'invalid' => ['invalid', 'simulated_negative'];
        yield 'bad format' => ['malformed', 'format'];
        yield 'outage' => ['unavailable', 'pending'];
        yield 'old answer' => ['stale', 'simulated_positive'];
        yield 'national fallback' => ['fallback', 'simulated_positive'];
        yield 'monthly quota' => ['quota', 'pending'];
    }

    #[DataProvider('scenarios')]
    public function testCheckoutDoesNotMistakeFailureForInvalidity(string $id, string $expected): void
    {
        $case = array_column(Contract::corpus()['cases'], null, 'id')[$id];
        $fixture = $case['response'];
        $http = (new FakeTransport())->respond($fixture['status'], $fixture['body'], $fixture['headers']);
        $checkout = new Checkout(new Client(Contract::KEY, $http));
        $number = $fixture['body']['data']['vat_number'] ?? 'DE111111111';
        self::assertSame(Decision::from($expected), $checkout->check($number));
    }

    public function testCheckoutRequiresMatchingPrimarySourceAndNumber(): void
    {
        $body = array_column(Contract::corpus()['cases'], null, 'id')['valid']['response']['body'];
        unset($body['meta']['mode']);
        $body['meta']['source'] = 'vies';
        $http = (new FakeTransport())->respond(200, $body)->respond(200, $body);
        $body['data']['valid'] = false;
        $http->respond(200, $body);
        $body['meta']['source'] = 'other';
        $http->respond(200, $body);
        $checkout = new Checkout(new Client('avat_live_fixture', $http));
        self::assertSame(Decision::Review, $checkout->check('DE222222222'));
        self::assertSame(Decision::Confirmed, $checkout->check('DE111111111'));
        self::assertSame(Decision::Unregistered, $checkout->check('DE111111111'));
        self::assertSame(Decision::Review, $checkout->check('DE111111111'));
    }

    public function testCheckoutLeavesCredentialErrorsVisibleToTheOperator(): void
    {
        $client = new Client(Contract::KEY, (new FakeTransport())->error(401, 'unauthorized'));
        $this->expectException(AuthenticationException::class);
        (new Checkout($client))->check('DE111111111');
    }

    public function testInboxUsesSignedJobIdentifiersForReplayProtection(): void
    {
        $database = new PDO('sqlite::memory:');
        $corpus = Contract::corpus();
        $inbox = new Inbox($database, $corpus['webhook_secret']);
        foreach ($corpus['cases'] as $case) {
            foreach ($case['callbacks'] ?? [] as $delivery) {
                $body = $delivery['body'];
                $headers = $delivery['headers'];
                self::assertSame(
                    $headers['x-avatcado-event'] !== 'test',
                    $inbox->receive($body, $headers, now: 1768478400),
                );
                $headers['x-avatcado-delivery-id'] = $headers['x-vatly-delivery-id'] = 'another-delivery';
                self::assertFalse($inbox->receive($body, $headers, now: 1768478400));
            }
        }
        self::assertSame(3, $database->query('SELECT COUNT(*) FROM outcomes')->fetchColumn());
        self::assertSame(1, $database->query("SELECT COUNT(*) FROM outcomes WHERE outcome = 'failed'")->fetchColumn());
    }

    public function testUnauthenticatedDeliveryCannotCreateRows(): void
    {
        $database = new PDO('sqlite::memory:');
        $inbox = new Inbox($database, 'synthetic');
        try {
            $inbox->receive('{}', []);
            self::fail('Expected invalid signature.');
        } catch (WebhookVerificationException) {
            self::assertSame(0, $database->query('SELECT COUNT(*) FROM outcomes')->fetchColumn());
        }
    }
}
