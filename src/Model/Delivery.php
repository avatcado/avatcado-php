<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

readonly class Delivery extends Model
{
    public string $id;
    public string $eventType;
    public string $url;
    public bool $success;
    public ?int $responseStatus;
    public ?int $durationMs;
    public int $attemptNumber;
    public string $createdAt;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->id = $wire->string('id');
        $this->eventType = $wire->string('event_type');
        $this->url = $wire->string('url');
        $this->success = $wire->bool('success');
        $this->responseStatus = $wire->nullableInt('response_status');
        $this->durationMs = $wire->nullableInt('duration_ms');
        $this->attemptNumber = $wire->int('attempt_number');
        $this->createdAt = $wire->string('created_at');
    }
}
