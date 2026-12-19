<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Internal\Wire;
use Avatcado\Model\VatValidation;
use Avatcado\Model\EventMeta;

final readonly class ValidationCompleted extends WebhookEvent
{
    public VatValidation $data;
    public EventMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, #[\SensitiveParameter] ?string $deliveryId)
    {
        parent::__construct($body, $deliveryId);
        $this->data = new VatValidation($body->object('data'));
        $this->meta = new EventMeta($body->object('meta'));
    }
}
