<?php

declare(strict_types=1);

namespace Avatcado\Example;

enum Decision: string
{
    case Confirmed = 'confirmed';
    case Unregistered = 'unregistered';
    case SimulatedPositive = 'simulated_positive';
    case SimulatedNegative = 'simulated_negative';
    case Format = 'format';
    case Pending = 'pending';
    case Review = 'review';
}
