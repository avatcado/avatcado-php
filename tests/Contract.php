<?php

declare(strict_types=1);

namespace Avatcado\Tests;

final class Contract
{
    public const KEY = 'avat_test_sdk_fixture';

    public static function corpus(): array
    {
        $checks = require dirname(__DIR__) . '/scripts/gateway.php';
        return $checks->corpus(__DIR__ . '/fixtures/contract-v1.json');
    }

    public static function verify(array $case, string $secret): void
    {
        $checks = require dirname(__DIR__) . '/scripts/gateway.php';
        $checks->offline($case, $secret);
    }
}
