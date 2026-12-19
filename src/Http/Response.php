<?php

declare(strict_types=1);

namespace Avatcado\Http;

use Avatcado\Internal\Redacts;

final readonly class Response implements \JsonSerializable
{
    use Redacts;

    /** @internal Maximum payload for HTTP reads, including delivery history. */
    public const int MAX_BODY_BYTES = 8 * 1024 * 1024;

    /** @var array<string, string> */
    public array $headers;

    /** @param array<string, string> $headers */
    public function __construct(
        public int $status,
        #[\SensitiveParameter] public string $body,
        #[\SensitiveParameter] array $headers = [],
        public bool $tooLarge = false,
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower($name);
            // Retry-After is a singleton. Preserve repetitions as an invalid field value.
            if ($key === 'retry-after' && isset($normalized[$key])) {
                $value = $normalized[$key] . ', ' . $value;
            }
            $normalized[$key] = $value;
        }
        $this->headers = $normalized;
    }
}
