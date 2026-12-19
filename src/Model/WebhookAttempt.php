<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class WebhookAttempt extends Model
{
    public bool $success;
    public ?int $statusCode;
    public int $durationMs;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->success = $wire->bool('success');
        $this->statusCode = $wire->nullableInt('status_code');
        $this->durationMs = $wire->int('duration_ms');
    }
}
