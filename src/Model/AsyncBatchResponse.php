<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class AsyncBatchResponse extends ApiResponse
{
    public AsyncBatch $data;
    public AsyncMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new AsyncBatch($body->object('data'));
        $this->meta = new AsyncMeta($body->object('meta'));
    }
}
