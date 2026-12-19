<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class DeliveryDetail extends Delivery
{
    /** @var array<array-key, mixed> */
    public array $requestPayload;
    /** @var array<string, string> */
    public array $requestHeaders;
    public ?string $responseBody;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $wire)
    {
        parent::__construct($wire);
        $this->requestPayload = $wire->object('request_payload')->raw();
        $this->requestHeaders = $wire->object('request_headers')->strings();
        $this->responseBody = $wire->optionalString('response_body');
    }
}
