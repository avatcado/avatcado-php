<?php

declare(strict_types=1);

namespace Avatcado\Http;

use Avatcado\Exception\CancelledException;
use Avatcado\Exception\NetworkException;
use Avatcado\Internal\Redacts;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Configure timeouts, disabled retries and disabled redirects on the PSR-18 client.
 * PSR-18 does not provide per-request settings or a cancellation signal.
 */
final readonly class Psr18Transport implements Transport, \JsonSerializable
{
    use Redacts;

    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {
    }

    public function send(#[\SensitiveParameter] Request $request): Response
    {
        if ($request->isCancelled()) {
            throw new CancelledException('cancelled');
        }
        $status = 0;
        $headers = [];
        try {
            $message = $this->requests->createRequest($request->method, $request->url);
            foreach ($request->headers as $name => $value) {
                $message = $message->withHeader($name, $value);
            }
            if ($request->body !== null) {
                $message = $message->withBody($this->streams->createStream($request->body));
            }
            $response = $this->client->sendRequest($message);
            $status = $response->getStatusCode();
            foreach ($response->getHeaders() as $name => $values) {
                if (is_string($name)) {
                    $headers[$name] = implode(', ', $values);
                }
            }
            $stream = $response->getBody();
            try {
                if ($stream->isSeekable()) {
                    $stream->rewind();
                }
                $body = '';
                do {
                    $chunk = $stream->read(16384);
                    $done = $stream->eof();
                    if ($chunk === '' && !$done) {
                        throw new NetworkException('network_error');
                    }
                    if (strlen($body) + strlen($chunk) > Response::MAX_BODY_BYTES) {
                        return new Response($status, '', $headers, true);
                    }
                    $body .= $chunk;
                } while (!$done);
                return new Response($status, $body, $headers);
            } finally {
                $stream->close();
            }
        } catch (\Throwable) {
            if ($status >= 300) {
                return new Response($status, '', $headers);
            }
            throw new NetworkException('network_error');
        }
    }
}
