<?php

declare(strict_types=1);

namespace Avatcado\Example;

use Avatcado\Client;
use Avatcado\Exception\NetworkException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Exception\ValidationException;
use Avatcado\RegistrationStatus;

/** An example store that asks staff to review stale answers and national fallback results. */
final readonly class Checkout
{
    public function __construct(private Client $client)
    {
    }

    public function check(#[\SensitiveParameter] string $number): Decision
    {
        try {
            $result = $this->client->vat->validate($number);
        } catch (ValidationException $error) {
            if ($error->errorCode !== 'invalid_vat_format') {
                throw $error;
            }
            return Decision::Format;
        } catch (NetworkException | UpstreamException | RateLimitException) {
            return Decision::Pending;
        }

        return match ($this->client->registrationStatus($number, $result)) {
            RegistrationStatus::Registered => Decision::Confirmed,
            RegistrationStatus::Unregistered => Decision::Unregistered,
            RegistrationStatus::Simulated => $result->data->valid
                ? Decision::SimulatedPositive : Decision::SimulatedNegative,
            RegistrationStatus::Review => Decision::Review,
        };
    }
}
