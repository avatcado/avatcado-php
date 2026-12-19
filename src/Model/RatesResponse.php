<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class RatesResponse extends ApiResponse
{
    /** @var list<VatRate> */
    public array $data;
    public RatesMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = array_map(
            static fn (Wire $row) => new VatRate($row),
            $body->objects('data'),
        );
        $this->meta = new RatesMeta($body->object('meta'));
    }
}
