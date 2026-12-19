<?php

declare(strict_types=1);

namespace Avatcado;

/** Offline customs identifier syntax, independent of VAT or GST registration. */
final class EoriFormat
{
    private const PREFIXES = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI',
    ];

    /** Normalize spelling without asserting validity. */
    public static function normalize(#[\SensitiveParameter] string $input): string
    {
        $number = preg_replace('/[\s.\x{FEFF}-]/u', '', strtoupper($input)) ?? '';
        return preg_replace('/^EL(?=[0-9])/', 'GR', $number) ?? '';
    }

    public static function check(#[\SensitiveParameter] string $input): FormatStatus
    {
        $number = self::normalize($input);
        if (!preg_match('/\A([A-Z]{2})([A-Z0-9]{1,15})\z/', $number, $parts)) {
            return FormatStatus::Malformed;
        }
        [, $prefix, $id] = $parts;
        if (!in_array($prefix, self::PREFIXES, true)) {
            return FormatStatus::Unsupported;
        }
        if ($prefix === 'GB' && !preg_match('/\A[0-9]{12,15}\z/', $id)) {
            return FormatStatus::Malformed;
        }
        return FormatStatus::Recognized;
    }
}
