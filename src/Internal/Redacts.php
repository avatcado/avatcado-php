<?php

declare(strict_types=1);

namespace Avatcado\Internal;

/** @internal */
trait Redacts
{
    /** @return array{redacted: true} */
    final public function __debugInfo(): array
    {
        return ['redacted' => true];
    }

    /** @return array{redacted: true} */
    final public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /** @return never */
    final public function __serialize(): array
    {
        throw new \LogicException('Store only explicitly selected Avatcado fields.');
    }
}
