<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Internal\Wire;
use Avatcado\Model\FailedValidation;
use Avatcado\Model\WebhookMeta;
use Avatcado\Model\ItemError;

final readonly class ValidationFailed extends WebhookEvent
{
    public FailedValidation $data;
    public WebhookMeta $meta;
    public ItemError $error;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, #[\SensitiveParameter] ?string $deliveryId)
    {
        parent::__construct($body, $deliveryId);
        $this->data = new FailedValidation($body->object('data'));
        $this->meta = new WebhookMeta($body->object('meta'));
        $this->error = new ItemError($body->object('error'));
    }
}
