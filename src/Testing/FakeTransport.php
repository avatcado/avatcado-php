<?php

declare(strict_types=1);

namespace Avatcado\Testing;

use Avatcado\Exception\NetworkException;
use Avatcado\Http\Request;
use Avatcado\Http\Response;
use Avatcado\Http\Transport;
use Avatcado\Internal\Redacts;

/** A strict, per-client queue. Every request consumes exactly one entry. */
final class FakeTransport implements Transport, \JsonSerializable
{
    use Redacts;

    /** @var list<Response|NetworkException> */
    private array $queue = [];
    /** @var list<Request> */
    private array $requests = [];

    /**
     * @param array<string, mixed>|string $body
     * @param array<string, string> $headers
     */
    public function respond(
        int $status,
        #[\SensitiveParameter] array|string $body,
        #[\SensitiveParameter] array $headers = [],
    ): self {
        $this->queue[] = new Response(
            $status,
            is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR),
            $headers,
        );
        return $this;
    }

    public function fail(NetworkException $error = new NetworkException('network_error')): self
    {
        $this->queue[] = $error;
        return $this;
    }

    public function vat(#[\SensitiveParameter] string $vatNumber, bool $valid = true): self
    {
        return $this->respond(200, [
            'data' => [
                'vat_number' => $vatNumber,
                'country_code' => substr($vatNumber, 0, 2),
                'company' => null,
                'requested_at' => '2026-01-15T12:00:00.000Z',
                'valid' => $valid,
            ],
            'meta' => [
                'request_id' => 'offline-vat',
                'mode' => 'test',
                'source' => 'test',
                'source_status' => 'live',
                'stale' => false,
                'cached' => false,
            ],
        ]);
    }

    public function error(int $status, string $code): self
    {
        return $this->respond($status, [
            'error' => ['code' => $code, 'message' => 'Simulated error'],
            'meta' => ['request_id' => 'offline-error'],
        ]);
    }

    public function send(#[\SensitiveParameter] Request $request): Response
    {
        $this->requests[] = $request;
        $entry = array_shift($this->queue) ?? throw new \LogicException('Unexpected Avatcado request.');
        return $entry instanceof NetworkException ? throw $entry : $entry;
    }

    /** @return list<Request> */
    public function requests(): array
    {
        return $this->requests;
    }

    public function assertDone(): void
    {
        if ($this->queue !== []) {
            throw new \LogicException('Expected more Avatcado requests.');
        }
    }
}
