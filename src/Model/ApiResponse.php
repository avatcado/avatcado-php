<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

abstract readonly class ApiResponse extends Model
{
    /** @internal */
    public function __construct(#[\SensitiveParameter] private Wire $body, public RateLimit $rateLimit)
    {
    }

    /**
     * Includes any additional fields sent by newer versions of the API.
     * Handle this data as sensitive, especially signing secrets and delivery headers.
     *
     * @return array<array-key, mixed>
     */
    final public function raw(): array
    {
        return $this->body->raw();
    }
}
