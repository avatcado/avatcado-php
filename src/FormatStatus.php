<?php

declare(strict_types=1);

namespace Avatcado;

/** Local syntax only. A matching format says nothing about a current registration. */
enum FormatStatus: string
{
    case Recognized = 'recognized';
    case Malformed = 'malformed';
    case Unsupported = 'unsupported';
}
