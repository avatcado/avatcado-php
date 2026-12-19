<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class BatchSuccess extends Model
{
    public VatValidation $data;
    public SourceMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->data = new VatValidation($wire->object('data'));
        $this->meta = new SourceMeta($wire->object('meta'));
    }
}
