<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class AsyncValidation extends Model
{
    public string $requestId;
    public string $status;
    public string $vatNumber;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        $this->requestId = $wire->string('request_id');
        $this->status = $wire->string('status');
        $this->vatNumber = $wire->string('vat_number');
    }
}
