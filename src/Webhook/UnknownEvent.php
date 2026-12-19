<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Internal\Wire;

final readonly class UnknownEvent extends WebhookEvent
{
    /** @var array<array-key, mixed> */
    public array $data;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, #[\SensitiveParameter] ?string $deliveryId)
    {
        parent::__construct($body, $deliveryId);
        $this->data = $body->object('data')->raw();
    }
}
