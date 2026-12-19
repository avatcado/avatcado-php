<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class RequestMeta extends Model
{
    public string $requestId;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->requestId = $wire->string('request_id');
    }
}
