<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Exception\UnexpectedResponseException;
use Avatcado\Internal\Wire;

final readonly class BatchFailure extends Model
{
    public ItemError $error;
    public BatchFailureMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $number = $wire->has('meta') ? $wire->object('meta')->optionalString('vat_number') : null;
        $this->error = new ItemError($wire->object('error'), $number);
        $this->meta = new BatchFailureMeta(
            $number ?? $this->error->vatNumber ?? throw new UnexpectedResponseException('parse_error'),
        );
    }
}
