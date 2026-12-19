<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class BatchMeta extends Model
{
    public string $requestId;
    public ?string $mode;
    public ?int $requestDurationMs;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->requestId = $wire->string('request_id');
        $this->mode = $wire->optionalString('mode');
        $this->requestDurationMs = $wire->optionalInt('request_duration_ms');
    }
}
