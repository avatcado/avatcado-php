<?php

declare(strict_types=1);

// Exercise cURL and redirects with a synthetic credential and a disposable loopback socket.

if (($argv[1] ?? '') === '--serve') {
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    if ($socket === false) {
        throw new RuntimeException('Could not bind the test socket.');
    }
    $origin = 'http://' . stream_socket_get_name($socket, false);
    echo $origin . "\n";
    fflush(STDOUT);
    $seen = [];

    while ($connection = stream_socket_accept($socket, 10)) {
        $start = trim((string) fgets($connection));
        $headers = [];
        while (($line = fgets($connection)) !== false && trim($line) !== '') {
            [$key, $value] = explode(':', $line, 2);
            $headers[strtolower($key)] = trim($value);
        }
        $length = (int) ($headers['content-length'] ?? 0);
        $body = $length > 0 ? stream_get_contents($connection, $length) : null;
        $status = '400 Bad Request';
        $extra = '';
        $json = '{}';
        if (($headers['authorization'] ?? '') === 'Bearer avat_test_sdk_fixture') {
            if (isset($seen[$start])) {
                $status = '409 Unexpected duplicate';
            } elseif ($start === 'GET /v1/rates HTTP/1.1') {
                $status = '200 OK';
                $extra = "X-Burst-Remaining: 2\r\n";
                $json = '{"data":[],"meta":{"request_id":"local"}}';
            } elseif ($start === 'GET /v1/rates/NL HTTP/1.1') {
                $status = '302 Found';
                $extra = "Location: $origin/v1/rates\r\n";
            } elseif ($start === 'GET /v1/rates/DE HTTP/1.1') {
                usleep(300000);
            } elseif ($start === 'GET /v1/rates/FR HTTP/1.1') {
                $status = '503 Service Unavailable';
                $extra = "Retry-After: 60\r\nContent-Length: 100\r\nX-Request-Id: partial\r\n";
            } elseif ($start === 'GET /v1/rates/BE HTTP/1.1') {
                $status = '503 Service Unavailable';
                $extra = "Retry-After: 60\r\nRetry-After: 0\r\nX-Request-Id: repeated\r\n";
            } elseif ($start === 'GET /v1/rates/IT HTTP/1.1') {
                $status = '401 Unauthorized';
                $extra = "Content-Length: 100\r\nX-Request-Id: auth\r\n";
            } elseif ($start === 'GET /v1/rates/ES HTTP/1.1') {
                $status = '200 OK';
                $json = '{"data":[],"meta":{"request_id":"large"}}' . str_repeat(' ', 8 * 1024 * 1024);
            } elseif (
                $start === 'POST /v1/validate/async HTTP/1.1'
                && ($headers['x-request-id'] ?? '') === 'local-async'
                && $body === '{"vat_number":"DE111111111","cache":false}'
            ) {
                $status = '202 Accepted';
                $json = '{"data":{"status":"pending","vat_number":"DE111111111","request_id":"job"},'
                    . '"meta":{"request_id":"local-async"}}';
            }
        }
        $seen[$start] = true;
        // The size-limit check deliberately closes the socket during the transfer.
        @fwrite($connection, "HTTP/1.1 $status\r\n" . $extra . "Connection: close\r\n\r\n" . $json);
        fclose($connection);
    }
    exit(0);
}

require $argv[1] ?? dirname(__DIR__) . '/vendor/autoload.php';

$process = proc_open(['php', __FILE__, '--serve'], [1 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    throw new RuntimeException('Unable to launch the loopback server.');
}
try {
    $origin = trim((string) fgets($pipes[1]));
    if (!preg_match('~\Ahttp://127\.0\.0\.1:[0-9]+\z~', $origin)) {
        throw new RuntimeException('The loopback server did not start.');
    }
    $key = 'avat_test_sdk_fixture';
    $client = new Avatcado\Client($key, baseUrl: $origin);
    $response = $client->rates->list();
    if ($response->meta->requestId !== 'local' || $response->rateLimit->burstRemaining !== 2) {
        throw new RuntimeException('GET failed.');
    }
    $job = $client->asyncVat->validate('DE111111111', cache: false, requestId: 'local-async');
    if ($job->data->requestId !== 'job') {
        throw new RuntimeException('POST failed.');
    }
    try {
        $client->rates->get('NL');
        throw new RuntimeException('Followed an unexpected redirect.');
    } catch (Avatcado\Exception\AvatcadoException $error) {
        if ($error->statusCode !== 302) {
            throw $error;
        }
    }
    $bounded = new Avatcado\Client($key, baseUrl: $origin, maxRetries: 1, maxRetryDelay: 0);
    $failures = ['FR' => [503, 'partial', 60], 'BE' => [503, 'repeated', null], 'IT' => [401, 'auth', null]];
    foreach ($failures as $country => $expected) {
        try {
            $bounded->rates->get($country);
            throw new RuntimeException('An HTTP failure was ignored.');
        } catch (Avatcado\Exception\AvatcadoException $error) {
            if ([$error->statusCode, $error->requestId, $error->rateLimit->retryAfter] !== $expected) {
                throw $error;
            }
        }
    }
    try {
        $bounded->rates->get('ES');
        throw new RuntimeException('An oversized response was accepted.');
    } catch (Avatcado\Exception\UnexpectedResponseException $error) {
        if ($error->errorCode !== 'response_too_large') {
            throw $error;
        }
    }
    try {
        (new Avatcado\Client($key, baseUrl: $origin, timeout: 0.05))->rates->get('DE');
        throw new RuntimeException('The deadline was ignored.');
    } catch (Avatcado\Exception\TimeoutException) {
        echo "cURL GET, POST, redirect and timeout checks passed.\n";
    }
} finally {
    fclose($pipes[1]);
    proc_terminate($process);
    proc_close($process);
}
