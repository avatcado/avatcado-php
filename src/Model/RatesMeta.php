<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class RatesMeta extends Model
{
    public string $requestId;
    public ?int $count;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->requestId = $wire->string('request_id');
        $this->count = $wire->optionalInt('count');
    }
}
