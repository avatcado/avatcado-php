<?php

declare(strict_types=1);

namespace Avatcado\Model;

use Avatcado\Internal\Redacts;

abstract readonly class Model implements \JsonSerializable
{
    use Redacts;
}
