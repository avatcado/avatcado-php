<?php

declare(strict_types=1);

namespace Avatcado\Internal;

use Avatcado\Exception\UnexpectedResponseException;

/** @internal Read only the fields this client knows. Keep new fields available through raw(). */
final readonly class Wire implements \JsonSerializable
{
    use Redacts;

    private function __construct(#[\SensitiveParameter] private \stdClass $value)
    {
    }

    public static function decode(#[\SensitiveParameter] string $body): self
    {
        $value = json_decode($body, false, 128);
        if (!$value instanceof \stdClass) {
            throw new UnexpectedResponseException('parse_error');
        }
        self::rejectDuplicateKeys($body);
        return new self($value);
    }

    /** PHP normally silently overwrites earlier occurrences, including escaped property names. */
    private static function rejectDuplicateKeys(#[\SensitiveParameter] string $body): void
    {
        $stack = [];
        $offset = 0;
        // The native decoder has already validated JSON syntax and bounded nesting depth.
        $token = '~[{}]|"(?:[^"\\\\]++|\\\\.)*+"(\s*:)?~';
        while (($matched = preg_match($token, $body, $parts, PREG_OFFSET_CAPTURE, $offset)) === 1) {
            [$text, $start] = $parts[0];
            $offset = $start + strlen($text);
            if ($text === '{') {
                $stack[] = [];
            } elseif ($text === '}') {
                array_pop($stack);
            } elseif (isset($parts[1])) {
                $key = json_decode(substr($text, 0, -strlen($parts[1][0])));
                $depth = count($stack) - 1;
                if (!is_string($key) || isset($stack[$depth][$key])) {
                    throw new UnexpectedResponseException('parse_error');
                }
                $stack[$depth][$key] = true;
            }
        }
        if ($matched === false) {
            throw new UnexpectedResponseException('parse_error');
        }
    }

    public function has(string $field): bool
    {
        return property_exists($this->value, $field);
    }

    public function value(string $field): mixed
    {
        return $this->value->{$field} ?? null;
    }

    public function object(string $field): self
    {
        $value = $this->value($field);
        return $value instanceof \stdClass ? new self($value) : throw new UnexpectedResponseException('parse_error');
    }

    /** @return list<self> */
    public function objects(string $field): array
    {
        $rows = $this->value($field);
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedResponseException('parse_error');
        }

        $result = [];
        foreach ($rows as $item) {
            if (!$item instanceof \stdClass) {
                throw new UnexpectedResponseException('parse_error');
            }
            $result[] = new self($item);
        }
        return $result;
    }

    public function string(string $field): string
    {
        $value = $this->value($field);
        return is_string($value) ? $value : throw new UnexpectedResponseException('parse_error');
    }

    public function bool(string $field): bool
    {
        $value = $this->value($field);
        return is_bool($value) ? $value : throw new UnexpectedResponseException('parse_error');
    }

    public function int(string $field): int
    {
        $value = $this->value($field);
        return is_int($value) && $value >= 0 ? $value : throw new UnexpectedResponseException('parse_error');
    }

    public function number(string $field): float
    {
        $value = $this->value($field);
        if ((!is_float($value) && !is_int($value)) || !is_finite($value)) {
            throw new UnexpectedResponseException('parse_error');
        }
        return $value;
    }

    public function optionalString(string $field): ?string
    {
        return $this->value($field) === null ? null : $this->string($field);
    }

    public function optionalBool(string $field): ?bool
    {
        return $this->value($field) === null ? null : $this->bool($field);
    }

    public function optionalInt(string $field): ?int
    {
        return $this->value($field) === null ? null : $this->int($field);
    }

    public function nullableInt(string $field): ?int
    {
        return $this->has($field) ? $this->optionalInt($field) : throw new UnexpectedResponseException('parse_error');
    }

    /** @return array<string, string> */
    public function strings(): array
    {
        $values = [];
        foreach (get_object_vars($this->value) as $key => $value) {
            if (!is_string($value) || !is_string($key)) {
                throw new UnexpectedResponseException('parse_error');
            }
            $values[$key] = $value;
        }
        return $values;
    }

    /** @return array<array-key, mixed> */
    public function raw(): array
    {
        return self::toArray(get_object_vars($this->value));
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    private static function toArray(#[\SensitiveParameter] array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value instanceof \stdClass) {
                $values[$key] = self::toArray(get_object_vars($value));
            } elseif (is_array($value)) {
                $values[$key] = self::toArray($value);
            }
        }
        return $values;
    }
}
