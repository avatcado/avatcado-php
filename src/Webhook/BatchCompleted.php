<?php

declare(strict_types=1);

namespace Avatcado\Webhook;

use Avatcado\Internal\Wire;
use Avatcado\Model\CompletedBatch;

final readonly class BatchCompleted extends WebhookEvent
{
    public CompletedBatch $data;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, #[\SensitiveParameter] ?string $deliveryId)
    {
        parent::__construct($body, $deliveryId);
        $this->data = new CompletedBatch($body->object('data'));
    }
}
