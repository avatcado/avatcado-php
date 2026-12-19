<?php

declare(strict_types=1);

namespace Avatcado\Exception;

use Avatcado\Model\RateLimit;

class AvatcadoException extends \RuntimeException implements \JsonSerializable
{
    public function __construct(
        public readonly string $errorCode = 'api_error',
        public readonly int $statusCode = 0,
        #[\SensitiveParameter] public readonly ?string $requestId = null,
        public readonly RateLimit $rateLimit = new RateLimit(),
        public readonly ?string $docsUrl = null,
    ) {
        parent::__construct(match (true) {
            $this instanceof CancelledException => 'The Avatcado request was cancelled.',
            $this instanceof TimeoutException => 'The Avatcado request timed out.',
            $this instanceof NetworkException => 'Could not reach Avatcado.',
            $this instanceof AuthenticationException => 'Check the Avatcado API key.',
            $this instanceof ForbiddenException => 'This key or plan cannot use the operation.',
            $this instanceof NotFoundException => 'The requested resource was not found.',
            $this instanceof ValidationException => 'Check the Avatcado request parameters.',
            $this instanceof UpstreamException => 'Validation is temporarily unavailable.',
            $this instanceof WebhookVerificationException => 'Could not authenticate the webhook.',
            $this instanceof UnexpectedResponseException => 'Avatcado returned an unexpected response.',
            $this->errorCode === 'burst_limit_exceeded' => 'The burst limit was reached. Check retryAfter.',
            $this instanceof RateLimitException => 'The account quota was reached. Check resetsAt.',
            default => 'The Avatcado request failed.',
        }, $statusCode);
    }

    /** The default PHP rendering includes caller frames that may carry customer identifiers. */
    final public function __toString(): string
    {
        return static::class . ' (' . $this->statusCode . ') ' . $this->getMessage();
    }

    /** @return array{statusCode: int, message: string} */
    final public function __debugInfo(): array
    {
        return ['statusCode' => $this->statusCode, 'message' => $this->getMessage()];
    }

    /** @return array{statusCode: int, message: string} */
    final public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
}
