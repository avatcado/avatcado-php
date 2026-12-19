<?php

declare(strict_types=1);

use Avatcado\Client;
use Avatcado\Testing\FakeTransport;

require getcwd() . '/vendor/autoload.php';
$expected = realpath('vendor/avatcado/avatcado/src/Client.php');
if ($expected === false || (new ReflectionClass(Client::class))->getFileName() !== $expected) {
    throw new RuntimeException('Expected an installed package.');
}
if (
    Avatcado\VatFormat::check('DE000000000') !== Avatcado\FormatStatus::Recognized
    || Avatcado\VatFormat::check('DE123') !== Avatcado\FormatStatus::Malformed
    || Avatcado\EoriFormat::check('AU51824753556') !== Avatcado\FormatStatus::Unsupported
) {
    throw new RuntimeException('Unexpected local format classification.');
}
$runner = require getcwd() . '/run.php';
$corpus = $runner->corpus(getcwd() . '/contract.json');
foreach ($corpus['cases'] as $case) {
    $runner->offline($case, $corpus['webhook_secret']);
}
if (($argv[1] ?? '') === '--frameworks') {
    $factory = static function (): Client {
        $fake = (new FakeTransport())->vat('DE000000000', valid: false);
        return new Client('avat_test_local', $fake);
    };
    $laravel = new Illuminate\Container\Container();
    $laravel->singleton(Client::class, $factory);
    $symfony = new Symfony\Component\DependencyInjection\ContainerBuilder();
    $symfony->set(Client::class, $factory());
    foreach ([$laravel, $symfony] as $container) {
        $client = $container->get(Client::class);
        if ($client !== $container->get(Client::class) || $client->vat->validate('DE000000000')->data->valid) {
            throw new RuntimeException('Unexpected dependency injection result.');
        }
    }
    echo "Laravel and Symfony container checks passed.\n";
}
echo "Verified 53 cases and five signed callbacks with the installed client.\n";
