<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class BatchResponse extends ApiResponse
{
    public Batch $data;
    public BatchMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new Batch($body->object('data'));
        $this->meta = new BatchMeta($body->object('meta'));
    }
}
