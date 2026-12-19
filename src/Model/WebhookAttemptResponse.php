<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Wire;

final readonly class WebhookAttemptResponse extends ApiResponse
{
    public WebhookAttempt $data;
    public WebhookMeta $meta;

    /** @internal */
    public function __construct(#[\SensitiveParameter] Wire $body, RateLimit $rateLimit)
    {
        parent::__construct($body, $rateLimit);
        $this->data = new WebhookAttempt($body->object('data'));
        $this->meta = new WebhookMeta($body->object('meta'));
    }
}
