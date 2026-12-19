<?php

declare(strict_types=1);

use Avatcado\Client;
use Avatcado\Example\Checkout;
use Avatcado\Example\Inbox;
use Avatcado\Testing\FakeTransport;

require getcwd() . '/vendor/autoload.php';
require __DIR__ . '/Checkout.php';
require __DIR__ . '/Decision.php';
require __DIR__ . '/Inbox.php';

$http = (new FakeTransport())
    ->vat('DE111111111')
    ->vat('DE000000000', valid: false)
    ->error(422, 'invalid_vat_format')
    ->error(503, 'upstream_unavailable');

$checkout = new Checkout(new Client('avat_test_local', $http));
foreach (['DE111111111', 'DE000000000', 'DE123', 'DE999999999'] as $input) {
    echo $checkout->check($input)->value . PHP_EOL;
}
$http->assertDone();

// Simulate two deliveries of the same job. A real receiver uses the exact incoming request bytes.
$secret = 'example-local-signing-secret';
$inbox = new Inbox(new PDO('sqlite::memory:'), $secret);
$timestamp = (string) time();
$payload = json_encode([
    'event' => 'validation.failed',
    'created_at' => gmdate(DATE_ATOM),
    'data' => ['vat_number' => 'DE999999999'],
    'meta' => ['request_id' => 'offline-job'],
    'error' => ['code' => 'upstream_unavailable', 'message' => 'Registry unavailable'],
], JSON_THROW_ON_ERROR);
$headers = [
    'X-Avatcado-Timestamp' => $timestamp,
    'X-Avatcado-Signature' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret),
];
foreach (['first', 'replay'] as $id) {
    $headers['X-Avatcado-Delivery-Id'] = $id;
    echo $inbox->receive($payload, $headers) ? "recorded\n" : "duplicate\n";
}
