<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\Client;
use Avatcado\RegistrationStatus;
use Avatcado\Testing\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegistrationTest extends TestCase
{
    public static function provenance(): iterable
    {
        yield 'live' => [[], 'registered'];
        yield 'eligible cache' => [
            ['source_status' => 'cached', 'cached' => true, 'cached_at' => '2026-01-15T00:00:00Z'],
            'registered',
        ];
        yield 'cache disabled' => [
            ['source_status' => 'cached', 'cached' => true, 'cached_at' => '2026-01-15T00:00:00Z'],
            'review',
            'avat_live_fixture',
            false,
        ];
        yield 'cache flag on live' => [['cached' => true], 'review'];
        yield 'cache time on live' => [['cached_at' => '2026-01-15T00:00:00Z'], 'review'];
        yield 'missing cache marker' => [['cached' => null], 'review'];
        yield 'missing stale marker' => [['stale' => null], 'review'];
        yield 'stale' => [['stale' => true], 'review'];
        yield 'fallback' => [['source_status' => 'fallback'], 'review'];
        yield 'degraded' => [['source_status' => 'degraded'], 'review'];
        yield 'unavailable' => [['source_status' => 'unavailable'], 'review'];
        yield 'national cache' => [['source' => 'national'], 'review'];
        yield 'unknown mode' => [['mode' => 'preview'], 'review'];
        yield 'missing id' => [['request_id' => ''], 'review'];
        yield 'source' => [['source' => 'test'], 'simulated'];
        yield 'mode' => [['mode' => 'test'], 'simulated'];
        yield 'test key' => [[], 'simulated', 'avat_test_fixture'];
        yield 'legacy test key' => [[], 'simulated', 'vtly_test_fixture'];
        yield 'legacy live key' => [[], 'registered', 'vtly_live_fixture'];
        yield 'unknown key' => [[], 'review', 'unknown'];
    }

    #[DataProvider('provenance')]
    public function testAnswersCannotProveRegistrationWithoutProvenance(
        array $overrides,
        string $expected,
        string $key = 'avat_live_fixture',
        bool $allowCache = true,
    ): void {
        $body = array_column(Contract::corpus()['cases'], null, 'id')['valid']['response']['body'];
        unset($body['meta']['mode']);
        $body['meta'] = $overrides + ['source' => 'vies'] + $body['meta'];
        $client = new Client($key, (new FakeTransport())->respond(200, $body));
        $response = $client->vat->validate('de 111.111-111');
        self::assertTrue($response->data->valid);
        $status = $client->registrationStatus('de 111.111-111', $response, $allowCache);
        self::assertSame(RegistrationStatus::from($expected), $status);
    }

    public static function sources(): iterable
    {
        yield 'Liechtenstein' => ['LI123456788', 'CH123456788', 'LI', 'bfs'];
        yield 'Switzerland' => ['CHE-123.456.788 MWST', 'CH123456788', 'CH', 'bfs'];
        yield 'Australian GST' => ['ABN 51824753556', 'AU51824753556', 'AU', 'abr'];
        yield 'Norway' => ['NO123456785MVA', 'NO123456785', 'NO', 'brreg'];
        yield 'British VAT' => ['GB111111111', 'GB111111111', 'GB', 'hmrc'];
        yield 'Northern Irish VAT' => ['XI111111111', 'XI111111111', 'XI', 'vies'];
        yield 'EORI' => ['EL111111111', 'GR111111111', 'GR', 'ec_eos', true];
        yield 'GB EORI' => ['GB123456789012', 'GB123456789012', 'GB', 'hmrc', true];
        yield 'XI EORI' => ['XI111111111', 'XI111111111', 'XI', 'ec_eos', true];
    }

    #[DataProvider('sources')]
    public function testRegistryAndIdentityBinding(
        string $input,
        string $number,
        string $country,
        string $source,
        bool $eori = false,
    ): void {
        $body = [
            'data' => [
                ($eori ? 'eori_number' : 'vat_number') => $number,
                'country_code' => $country,
                'valid' => false,
                'requested_at' => '2026-01-15T12:00:00Z',
            ],
            'meta' => [
                'request_id' => 'fixture', 'source' => $source, 'source_status' => 'live',
                'cached' => false, 'stale' => false,
            ],
        ];
        $http = (new FakeTransport())->respond(200, $body);
        $body['data']['country_code'] = 'DE';
        $http->respond(200, $body);
        $client = new Client('avat_live_fixture', $http);
        $resource = $eori ? $client->eori : $client->vat;
        $answer = $resource->validate($input);
        self::assertSame(RegistrationStatus::Unregistered, $client->registrationStatus($input, $answer));
        self::assertSame(RegistrationStatus::Review, $client->registrationStatus('DE111111111', $answer));
        self::assertSame(RegistrationStatus::Review, $client->registrationStatus($input, $resource->validate($input)));
    }
}
