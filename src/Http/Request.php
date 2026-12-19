<?php

declare(strict_types=1);

namespace Avatcado\Http;

use Avatcado\Internal\Redacts;

final readonly class Request implements \JsonSerializable
{
    use Redacts;

    /**
     * @param array<string, string> $headers
     * @param (\Closure(): bool)|null $cancelled
     */
    public function __construct(
        public string $method,
        #[\SensitiveParameter] public string $url,
        #[\SensitiveParameter] public array $headers,
        #[\SensitiveParameter] public ?string $body,
        public float $timeout,
        private ?\Closure $cancelled = null,
    ) {
    }

    /** @phpstan-impure */
    public function isCancelled(): bool
    {
        return $this->cancelled !== null && ($this->cancelled)();
    }
}
