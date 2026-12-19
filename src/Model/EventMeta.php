<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class EventMeta extends SourceMeta
{
    public string $requestId;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        parent::__construct($wire);
        $this->requestId = $wire->string('request_id');
    }
}
