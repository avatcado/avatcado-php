<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class VatResponse extends ApiResponse
{
    public VatValidation $data;
    public VatMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new VatValidation($body->object('data'));
        $this->meta = new VatMeta($body->object('meta'));
    }
}
