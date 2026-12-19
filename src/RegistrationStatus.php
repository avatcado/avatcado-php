<?php

declare(strict_types=1);

namespace Avatcado;

/** Whether a single response is suitable evidence for the submitted number. */
enum RegistrationStatus: string
{
    case Registered = 'registered';
    case Unregistered = 'unregistered';
    case Simulated = 'simulated';
    case Review = 'review';
}
