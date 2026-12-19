<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContractTest extends TestCase
{
    public static function cases(): iterable
    {
        $corpus = Contract::corpus();
        foreach ($corpus['cases'] as $case) {
            yield $case['id'] => [$case, $corpus['webhook_secret']];
        }
    }

    #[DataProvider('cases')]
    public function testContract(array $case, string $secret): void
    {
        Contract::verify($case, $secret);
        $this->addToAssertionCount(1);
    }
}
