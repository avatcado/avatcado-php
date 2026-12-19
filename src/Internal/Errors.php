<?php

declare(strict_types=1);

namespace Avatcado\Internal;

use Avatcado\Exception\AuthenticationException;
use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\ForbiddenException;
use Avatcado\Exception\NotFoundException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Exception\ValidationException;
use Avatcado\Http\Response;
use Avatcado\Model\RateLimit;

/** @internal HTTP errors never include an untrusted message, body or arbitrary link. */
final class Errors
{
    public static function http(
        #[\SensitiveParameter] Response $response,
        #[\SensitiveParameter] ?string $requestId,
        RateLimit $rateLimit,
    ): AvatcadoException {
        $error = null;
        $confirmed = false;
        try {
            $wire = Wire::decode($response->body);
            $error = $wire->object('error');
            if ($wire->has('meta')) {
                $id = $wire->object('meta')->value('request_id');
                $length = $response->headers['content-length'] ?? null;
                // A short read can end on valid JSON. Require unambiguous framing for retries.
                $complete = $length === null || (
                    !isset($response->headers['transfer-encoding'])
                    && ltrim($length, '0') === (string) strlen($response->body)
                );
                $confirmed = $complete && !$wire->has('data') && is_string($id) && trim($id) !== ''
                    && !str_contains($response->headers['x-request-id'] ?? '', ',')
                    && ($response->headers['x-request-id'] ?? $id) === $id
                    && trim($error->string('message')) !== '';
                $requestId = is_string($id) ? $id : $requestId;
            }
        } catch (UnexpectedResponseException) {
            // Gateways and load balancers may respond with HTML or an empty body.
        }

        $status = $response->status;
        $candidate = $error?->value('code');
        $code = is_string($candidate) && preg_match('/\A(?!(?:avat|vtly|whsec)_)[a-z][a-z_]{0,80}\z/', $candidate)
            ? $candidate : 'api_error';
        $expected = "https://docs.avatcado.com/errors/$code";
        $docs = $error?->value('docs_url') === $expected ? $expected : null;

        if ($status === 429) {
            $upgrade = $error?->value('upgrade_url');
            $plan = $error?->value('plan');
            $limit = $error?->value('limit');
            $resets = $error?->value('resets_at');
            return new RateLimitException(
                $code,
                $status,
                $requestId,
                $rateLimit,
                $docs,
                in_array($plan, ['free', 'pro', 'business'], true) ? $plan : null,
                is_int($limit) && $limit >= 0 ? $limit : null,
                is_string($resets) && preg_match('/\A[0-9T:Z.+-]{10,40}\z/', $resets) ? $resets : null,
                in_array($upgrade, [
                    'https://www.avatcado.com/dashboard/billing',
                    'https://avatcado.com/dashboard/billing',
                ], true) ? $upgrade : null,
                $confirmed && $code === 'burst_limit_exceeded',
            );
        }
        $type = match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => ForbiddenException::class,
            $status === 404 => NotFoundException::class,
            $status === 400 || $status === 422 => ValidationException::class,
            $status >= 500 => UpstreamException::class,
            default => AvatcadoException::class,
        };
        return new $type($code, $status, $requestId, $rateLimit, $docs);
    }
}
