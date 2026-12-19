<?php

declare(strict_types=1);

namespace Avatcado\Internal;

use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\CancelledException;
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\TimeoutException;
use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Http\Request;
use Avatcado\Http\Response;
use Avatcado\Http\Transport;
use Avatcado\Model\ApiResponse;
use Avatcado\Model\RateLimit;

/** @internal */
final readonly class Gateway implements \JsonSerializable
{
    use Redacts;

    /** @param (\Closure(): bool)|null $cancelled */
    public function __construct(
        private \SensitiveParameterValue $key,
        private Transport $transport,
        private string $baseUrl,
        private float $timeout,
        private ?float $totalTimeout,
        private int $maxRetries,
        private float $maxRetryDelay,
        private ?\Closure $cancelled,
    ) {
    }

    /**
     * @template T of ApiResponse
     * @param class-string<T> $type
     * @param array<string, mixed> $params
     * @return T
     */
    public function call(
        string $type,
        string $method,
        #[\SensitiveParameter] string $path,
        #[\SensitiveParameter] array $params = [],
        #[\SensitiveParameter] ?string $requestId = null,
    ): ApiResponse {
        $deadline = $this->totalTimeout === null ? INF : self::now() + $this->totalTimeout;
        $token = $this->key->getValue();
        assert(is_string($token));
        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            'User-Agent' => 'avatcado-php',
        ];
        if ($requestId !== null) {
            if (!preg_match('/\A[\x21-\x7e]{1,128}\z/', $requestId)) {
                throw new \InvalidArgumentException('Use a visible ASCII request ID of 1 to 128 characters.');
            }
            $headers['X-Request-Id'] = $requestId;
        }
        $url = $this->baseUrl . '/v1/' . $path;
        $body = null;
        $params = array_filter($params, static fn (mixed $value): bool => $value !== null);
        if ($params !== [] && $method === 'GET') {
            foreach ($params as $key => $value) {
                if (is_bool($value)) {
                    $params[$key] = $value ? 'true' : 'false';
                }
            }
            $url .= '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        } elseif ($params !== []) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($params, JSON_UNESCAPED_SLASHES);
            if ($body === false) {
                throw new \InvalidArgumentException('Use UTF-8 request parameters.');
            }
        }

        for ($attempt = 0;; ++$attempt) {
            $start = $this->check($deadline, $requestId);
            $timeout = min($this->timeout, $deadline - $start);
            $request = new Request($method, $url, $headers, $body, $timeout, $this->cancelled);
            $response = null;
            try {
                $response = $this->send($request, $requestId);
                $end = $this->check($deadline, $requestId);
                if ($response->status < 300 && $end - $start >= $timeout) {
                    throw new TimeoutException('timeout', requestId: $requestId);
                }
                $result = $this->decode($type, $response, $requestId);
                $this->check($deadline, $requestId);
                return $result;
            } catch (AvatcadoException $error) {
                if (
                    $attempt >= $this->maxRetries || !self::retryable($method, $error)
                    || (isset($response->headers['retry-after']) && $error->rateLimit->retryAfter === null)
                ) {
                    throw $error;
                }
                $delay = $error->rateLimit->retryAfter
                    ?? min($this->maxRetryDelay, 0.5 * (2 ** $attempt), 8) * (random_int(500, 1000) / 1000);
                if (
                    $delay < 0 || $delay > $this->maxRetryDelay
                    || $delay >= $deadline - $this->check($deadline, $requestId)
                ) {
                    throw $error;
                }
                $until = self::now() + $delay;
                while (($remaining = $until - $this->check($deadline, $requestId)) > 0) {
                    usleep((int) ceil(min(0.05, $remaining) * 1_000_000));
                }
            }
        }
    }

    private static function now(): float
    {
        return hrtime(true) / 1e9;
    }

    private function check(float $deadline, #[\SensitiveParameter] ?string $requestId): float
    {
        if ($this->cancelled !== null && ($this->cancelled)()) {
            throw new CancelledException('cancelled', requestId: $requestId);
        }
        $now = self::now();
        if ($now >= $deadline) {
            throw new TimeoutException('timeout', requestId: $requestId);
        }
        return $now;
    }

    private static function retryable(string $method, AvatcadoException $error): bool
    {
        if ($error instanceof RateLimitException && $error->confirmedBurst) {
            return true;
        }
        $status = $error->statusCode;
        $interrupted = $error instanceof NetworkException && ($status === 0 || ($status >= 200 && $status < 300));
        return $method === 'GET' && ($interrupted || in_array($status, [502, 503, 504], true));
    }

    private function send(#[\SensitiveParameter] Request $request, #[\SensitiveParameter] ?string $requestId): Response
    {
        try {
            return $this->transport->send($request);
        } catch (CancelledException) {
            throw new CancelledException('cancelled', requestId: $requestId);
        } catch (NetworkException $error) {
            // Keep the response status and retry budget without exposing the transport exception.
            if ($error instanceof TimeoutException) {
                throw new TimeoutException('timeout', $error->statusCode, $requestId, $error->rateLimit);
            }
            throw new NetworkException('network_error', $error->statusCode, $requestId, $error->rateLimit);
        } catch (\LogicException $error) {
            if ($this->transport instanceof \Avatcado\Testing\FakeTransport) {
                throw $error;
            }
        } catch (\Throwable) {
            // The exception chain may contain keys or customer data from third-party HTTP clients.
        }
        throw new NetworkException('network_error', requestId: $requestId);
    }

    /**
     * @template T of ApiResponse
     * @param class-string<T> $type
     * @return T
     */
    private function decode(
        string $type,
        #[\SensitiveParameter] Response $response,
        #[\SensitiveParameter] ?string $requestId,
    ): ApiResponse {
        $limits = RateLimit::fromHeaders($response->headers);
        $requestId = $response->headers['x-request-id'] ?? $requestId;
        $oversized = $response->tooLarge || strlen($response->body) > Response::MAX_BODY_BYTES;
        if ($response->status < 200 || $response->status >= 300) {
            if ($oversized) {
                $response = new Response($response->status, '', $response->headers, true);
            }
            throw Errors::http($response, $requestId, $limits);
        }
        if ($oversized) {
            throw new UnexpectedResponseException('response_too_large', $response->status, $requestId, $limits);
        }
        try {
            $wire = Wire::decode($response->body);
            if ($wire->has('error')) {
                throw new UnexpectedResponseException('parse_error');
            }
            return new $type($wire, $limits);
        } catch (UnexpectedResponseException) {
            throw new UnexpectedResponseException('parse_error', $response->status, $requestId, $limits);
        }
    }
}
