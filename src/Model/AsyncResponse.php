<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class AsyncResponse extends ApiResponse
{
    public AsyncValidation $data;
    public AsyncMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new AsyncValidation($body->object('data'));
        $this->meta = new AsyncMeta($body->object('meta'));
    }
}
