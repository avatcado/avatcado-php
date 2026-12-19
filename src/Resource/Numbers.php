<?php

declare(strict_types=1);

namespace Avatcado\Resource;

/** @internal */
final class Numbers
{
    /** @param array<array-key, mixed> $numbers */
    public static function check(#[\SensitiveParameter] array $numbers, int $max): void
    {
        if (!array_is_list($numbers) || $numbers === [] || count($numbers) > $max) {
            throw new \InvalidArgumentException("Expected a list of 1 to $max numbers.");
        }
        foreach ($numbers as $number) {
            if (!is_string($number)) {
                throw new \InvalidArgumentException('Supply each number as a string including its country prefix.');
            }
        }
    }
}
