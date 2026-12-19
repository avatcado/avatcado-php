<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class EoriResponse extends ApiResponse
{
    public EoriValidation $data;
    public EoriMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new EoriValidation($body->object('data'));
        $this->meta = new EoriMeta($body->object('meta'));
    }
}
