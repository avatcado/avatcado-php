<?php

declare(strict_types=1);

namespace Avatcado\Exception;

use Avatcado\Model\RateLimit;

final class RateLimitException extends AvatcadoException
{
    public function __construct(
        string $errorCode,
        int $statusCode,
        #[\SensitiveParameter] ?string $requestId,
        RateLimit $rateLimit,
        ?string $docsUrl,
        public readonly ?string $plan,
        public readonly ?int $limit,
        public readonly ?string $resetsAt,
        public readonly ?string $upgradeUrl,
        public readonly bool $confirmedBurst = false,
    ) {
        parent::__construct($errorCode, $statusCode, $requestId, $rateLimit, $docsUrl);
    }
}
