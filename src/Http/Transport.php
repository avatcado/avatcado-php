<?php

declare(strict_types=1);

namespace Avatcado\Http;

/** Send once without following redirects or applying another retry policy. */
interface Transport
{
    public function send(#[\SensitiveParameter] Request $request): Response;
}
