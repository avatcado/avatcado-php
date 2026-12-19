<?php

declare(strict_types=1);

use Avatcado\Client;
use Avatcado\Exception\AuthenticationException;
use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\ForbiddenException;
use Avatcado\Exception\NotFoundException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Exception\ValidationException;
use Avatcado\Model\ApiResponse;
use Avatcado\Exception\WebhookVerificationException;
use Avatcado\Http\Request;
use Avatcado\Http\Response;
use Avatcado\Http\Transport;
use Avatcado\Testing\FakeTransport;
use Avatcado\Webhook\Verifier;

// Run the same assertions in PHPUnit and in a clean Composer consumer.
$contract = new class {
    public const KEY = 'avat_test_sdk_fixture';
    public const ORIGIN = 'https://gateway.example.test';

    public static function corpus(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException('Missing contract.');
        }
        $raw = file_get_contents($path);
        $corpus = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        self::same(1, $corpus['version']);
        self::same(53, count($corpus['cases']));
        self::same(53, count(array_unique(array_column($corpus['cases'], 'id'))));
        self::same(14, count(array_unique(array_column($corpus['cases'], 'operation'))));
        self::same(5, array_sum(array_map('count', array_column($corpus['cases'], 'callbacks'))));
        return $corpus;
    }

    public static function invoke(Client $client, array $case): ApiResponse
    {
        $request = $case['request'];
        parse_str(parse_url($request['path'], PHP_URL_QUERY) ?? '', $query);
        $path = explode('/', parse_url($request['path'], PHP_URL_PATH));
        $parameters = $request['body'] ?? $query;
        $trace = $request['headers']['x-request-id'];
        $options = [
            'requesterVatNumber' => $parameters['requester_vat_number'] ?? null,
            'cache' => isset($parameters['cache']) ? filter_var($parameters['cache'], FILTER_VALIDATE_BOOL) : null,
            'fallback' => isset($parameters['fallback'])
                ? filter_var($parameters['fallback'], FILTER_VALIDATE_BOOL)
                : null,
            'requestId' => $trace,
        ];

        return match ($case['operation']) {
            'validateVatNumber' => $client->vat->validate($parameters['vat_number'], ...$options),
            'validateEoriNumber' => $client->eori->validate($parameters['eori_number'], $options['cache'], $trace),
            'batchValidateVatNumbers' => $client->vat->validateBatch($parameters['vat_numbers'], ...$options),
            'asyncValidateVatNumber' => $client->asyncVat->validate($parameters['vat_number'], ...$options),
            'asyncBatchValidateVatNumbers' => $client->asyncVat->validateBatch($parameters['vat_numbers'], ...$options),
            'listVatRates' => $client->rates->list($trace),
            'getVatRateByCountry' => $client->rates->get($path[3], $trace),
            'getWebhookConfig' => $client->webhooks->getConfig($trace),
            'putWebhookConfig' => $client->webhooks->setConfig(
                $parameters['url'],
                $parameters['enabled'] ?? null,
                $trace,
            ),
            'deleteWebhookConfig' => $client->webhooks->deleteConfig($trace),
            'testWebhook' => $client->webhooks->test($trace),
            'listWebhookDeliveries' => $client->webhooks->listDeliveries(
                isset($query['limit']) ? (int) $query['limit'] : null,
                $query['cursor'] ?? null,
                $query['status'] ?? null,
                $trace,
            ),
            'getWebhookDelivery' => $client->webhooks->getDelivery($path[4], $trace),
            'replayWebhookDelivery' => $client->webhooks->replayDelivery($path[4], $trace),
        };
    }

    public static function offline(array $case, string $secret): void
    {
        $response = $case['response'];
        $transport = (new FakeTransport())->respond($response['status'], $response['body'], $response['headers']);
        $client = new Client(self::KEY, $transport, self::ORIGIN . '/');
        self::verify($client, $case);
        $transport->assertDone();
        self::checkRequest($transport->requests()[0], $case, self::ORIGIN);
        foreach ($case['callbacks'] ?? [] as $callback) {
            self::callback($callback, $secret);
        }
    }

    private static function verify(Client $client, array $case): void
    {
        $response = $case['response'];
        try {
            $result = self::invoke($client, $case);
            self::same(true, $response['status'] < 300);
            self::same($response['body'], $result->raw());
            self::fields($response['body'], $result);
        } catch (AvatcadoException $error) {
            self::same($response['status'], $error->statusCode);
            self::same($response['body']['meta']['request_id'], $error->requestId);
            $payload = $response['body']['error'];
            self::same($payload['code'], $error->errorCode);
            self::same($payload['docs_url'], $error->docsUrl);
            $expected = match ($response['status']) {
                400, 422 => ValidationException::class,
                401 => AuthenticationException::class,
                403 => ForbiddenException::class,
                404 => NotFoundException::class,
                429 => RateLimitException::class,
                503 => UpstreamException::class,
            };
            self::same($expected, $error::class);
            if ($error instanceof RateLimitException) {
                self::same((int) $response['headers']['retry-after'], $error->rateLimit->retryAfter);
                self::same($payload['limit'] ?? null, $error->limit);
                self::same($payload['plan'] ?? null, $error->plan);
                self::same($payload['resets_at'] ?? null, $error->resetsAt);
                self::same($payload['upgrade_url'] ?? null, $error->upgradeUrl);
            }
        }
    }

    private static function checkRequest(Request $sent, array $case, string $origin): void
    {
        $request = $case['request'];
        self::same($request['method'], $sent->method);
        self::same($origin . $request['path'], $sent->url);
        $headers = array_change_key_case($sent->headers);
        self::same('Bearer ' . self::KEY, $headers['authorization']);
        self::same('application/json', $headers['accept']);
        self::same($request['headers']['x-request-id'], $headers['x-request-id']);
        self::same($request['body'] ?? null, json_decode($sent->body ?? 'null', true, flags: JSON_THROW_ON_ERROR));
        self::same(isset($request['body']) ? 'application/json' : null, $headers['content-type'] ?? null);
    }

    private static function callback(array $callback, string $secret): void
    {
        $body = $callback['body'];
        $headers = $callback['headers'];
        $now = (int) $headers['x-avatcado-timestamp'];
        $event = Verifier::verify($body, $headers, $secret, now: $now);
        $expected = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        self::same($expected, $event->raw());
        self::same($headers['x-avatcado-delivery-id'], $event->deliveryId);
        self::fields($expected, $event);
        foreach ([[$body . ' ', $now], [$body, $now + 301]] as [$payload, $time]) {
            try {
                Verifier::verify($payload, $headers, $secret, now: $time);
                throw new RuntimeException('An invalid webhook was accepted.');
            } catch (WebhookVerificationException) {
                continue;
            }
        }
    }

    /** The broker holds the requests open until it has matched every case. */
    public static function run(string $origin, array $corpus): void
    {
        if (!preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z~', $origin, $port) || (int) $port[1] > 65535) {
            throw new RuntimeException('A numeric loopback URL and port are required.');
        }

        $transport = new class implements Transport {
            public function send(#[\SensitiveParameter] Request $request): Response
            {
                return Fiber::suspend($request);
            }
        };
        $client = new Client(self::KEY, $transport, $origin, timeout: 300, maxRetries: 0);
        $multi = curl_multi_init();
        $pending = [];
        $callbacks = [];
        $headers = [];
        foreach ($corpus['cases'] as $index => $case) {
            $fiber = new Fiber(static fn () => self::verify($client, $case));
            $request = $fiber->start();
            self::checkRequest($request, $case, $origin);
            $handle = curl_init($request->url);
            $lines = [];
            foreach ($request->headers as $key => $value) {
                $lines[] = "$key: $value";
            }
            $headers[$index] = [];
            $options = [
                CURLOPT_CUSTOMREQUEST => $request->method,
                CURLOPT_HTTPHEADER => $lines,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers, $index): int {
                    if (str_contains($line, ':')) {
                        [$key, $value] = explode(':', $line, 2);
                        $headers[$index][strtolower($key)] = trim($value);
                    }
                    return strlen($line);
                },
            ];
            if ($request->body !== null) {
                $options[CURLOPT_POSTFIELDS] = $request->body;
            }
            self::same(true, curl_setopt_array($handle, $options));
            self::same(CURLM_OK, curl_multi_add_handle($multi, $handle));
            $pending[] = [$fiber, $handle];
            array_push($callbacks, ...($case['callbacks'] ?? []));
        }
        do {
            self::same(CURLM_OK, curl_multi_exec($multi, $running));
            if ($running > 0) {
                curl_multi_select($multi, 0.1);
            }
        } while ($running > 0);

        foreach ($pending as $index => [$fiber, $handle]) {
            self::same(0, curl_errno($handle));
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            self::same($corpus['cases'][$index]['response']['status'], $status);
            $fiber->resume(new Response($status, curl_multi_getcontent($handle), $headers[$index]));
            self::same(true, $fiber->isTerminated());
            self::same(CURLM_OK, curl_multi_remove_handle($multi, $handle));
        }

        $handle = curl_init($origin . '/__sdk/callbacks');
        self::same(true, curl_setopt_array($handle, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::KEY],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]));
        $body = curl_exec($handle);
        self::same(200, curl_getinfo($handle, CURLINFO_RESPONSE_CODE));
        $events = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        self::same($callbacks, $events);
        foreach ($events as $event) {
            self::callback($event, $corpus['webhook_secret']);
        }
    }

    /** Check every public property, including nested rate rows and callback results. */
    private static function fields(mixed $expected, mixed $actual): void
    {
        if (!is_array($expected)) {
            self::same(is_float($actual) ? (float) $expected : $expected, $actual);
            return;
        }
        if (is_array($actual) && !array_is_list($actual)) {
            self::same($expected, $actual);
            return;
        }
        if (array_is_list($expected)) {
            self::same(count($expected), count($actual));
        }
        foreach ($expected as $key => $value) {
            $name = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', (string) $key))));
            if (is_object($actual)) {
                if (!property_exists($actual, $name)) {
                    throw new RuntimeException('Missing public property ' . $actual::class . '::$' . $name);
                }
                self::fields($value, $actual->$name);
            } else {
                self::fields($value, $actual[$key]);
            }
        }
    }

    private static function same(mixed $expected, mixed $actual): void
    {
        if ($expected !== $actual) {
            $frame = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
            throw new RuntimeException('Contract mismatch at line ' . $frame['line']);
        }
    }
};

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    return $contract;
}

try {
    require getcwd() . '/vendor/autoload.php';
    $origin = getenv('AVATCADO_BASE_URL') ?: '';
    $contract->run($origin, $contract->corpus(getcwd() . '/contract.json'));
    echo "Verified all requests and callbacks.\n";
} catch (Throwable) {
    fwrite(STDERR, "Installed SDK failed the loopback gateway checks.\n");
    exit(1);
}
