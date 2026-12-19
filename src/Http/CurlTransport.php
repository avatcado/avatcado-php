<?php

declare(strict_types=1);

namespace Avatcado\Http;

use Avatcado\Exception\CancelledException;
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\TimeoutException;

/** One redirect-free request per attempt, with a total transfer timeout in milliseconds. */
final class CurlTransport implements Transport
{
    public function send(#[\SensitiveParameter] Request $request): Response
    {
        if ($request->isCancelled()) {
            throw new CancelledException('cancelled');
        }
        if ($request->method === '') {
            throw new \InvalidArgumentException('A request method is required.');
        }
        $curl = curl_init($request->url);
        if ($curl === false) {
            throw new NetworkException('network_error');
        }
        $outgoing = [];
        foreach ($request->headers as $name => $value) {
            $outgoing[] = "$name: $value";
        }
        $headers = [];
        $body = '';
        $tooLarge = false;
        $timeout = max(1, (int) ceil(1000 * $request->timeout));
        $options = [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $outgoing,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static function (
                \CurlHandle $curl,
                #[\SensitiveParameter] string $chunk,
            ) use (
                &$body,
                &$tooLarge,
            ): int {
                if (strlen($body) + strlen($chunk) > Response::MAX_BODY_BYTES) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
            CURLOPT_TIMEOUT_MS => $timeout,
            CURLOPT_CONNECTTIMEOUT_MS => $timeout,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_NOPROXY => '127.0.0.1,::1',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_XFERINFOFUNCTION => static fn (): int => $request->isCancelled() ? 1 : 0,
            CURLOPT_HEADERFUNCTION => static function (
                \CurlHandle $curl,
                #[\SensitiveParameter] string $line,
            ) use (&$headers): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $headers = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $key = strtolower(trim($name));
                    $value = trim($value, " \t\r\n");
                    if (
                        isset($headers[$key])
                        && in_array($key, ['retry-after', 'content-length', 'x-request-id'], true)
                    ) {
                        $value = $headers[$key] . ', ' . $value;
                    }
                    $headers[$key] = $value;
                }
                return strlen($line);
            },
        ];
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        if (!curl_setopt_array($curl, $options)) {
            throw new NetworkException('network_error');
        }
        $sent = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($sent === false) {
            $error = curl_errno($curl);
            if ($error === CURLE_ABORTED_BY_CALLBACK) {
                throw new CancelledException('cancelled');
            }
            if ($tooLarge || $status >= 300) {
                // A failed body transfer must not turn a known refusal into a retryable network error.
                return new Response($status, '', $headers, $tooLarge);
            }
            throw match ($error) {
                CURLE_OPERATION_TIMEDOUT => new TimeoutException('timeout'),
                default => new NetworkException('network_error'),
            };
        }
        return new Response($status, $body, $headers);
    }
}
