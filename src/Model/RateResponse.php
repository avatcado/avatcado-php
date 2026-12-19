<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class RateResponse extends ApiResponse
{
    public VatRate $data;
    public RequestMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new VatRate($body->object('data'));
        $this->meta = new RequestMeta($body->object('meta'));
    }
}
