<?php

declare(strict_types=1);

use Avatcado\Client;
use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Exception\ValidationException;

require getcwd() . '/vendor/autoload.php';

$key = getenv('AVATCADO_API_KEY');
if ($key === false || !preg_match('/\A(?:avat|vtly)_test_[A-Za-z0-9_-]+\z/', $key)) {
    fwrite(STDERR, "Set AVATCADO_API_KEY to a test key before running this example.\n");
    exit(2);
}

try {
    $client = new Client($key, totalTimeout: 10);
    $answer = $client->vat->validate('DE111111111');
    echo $answer->data->valid ? "Simulated positive\n" : "Simulated negative\n";
} catch (ValidationException) {
    fwrite(STDERR, "Check the number format.\n");
    exit(1);
} catch (UpstreamException) {
    fwrite(STDERR, "The registry is unavailable. Try again later.\n");
    exit(1);
} catch (AvatcadoException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
