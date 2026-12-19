<?php

declare(strict_types=1);

namespace Avatcado;

/** Offline VAT and GST syntax checks. No API key, network or registration lookup is involved. */
final class VatFormat
{
    /** Normalize spelling without asserting validity. */
    public static function normalize(#[\SensitiveParameter] string $input): string
    {
        $number = preg_replace('/[\s.\x{FEFF}-]/u', '', strtoupper($input)) ?? '';
        $number = preg_replace('/(?:MWST|TVA|IVA|MVA)\z/', '', $number) ?? '';
        return preg_replace(['/^(?:CHE|LI)(?=[0-9])/', '/^ABN(?=[0-9])/'], ['CH', 'AU'], $number) ?? '';
    }

    public static function check(#[\SensitiveParameter] string $input): FormatStatus
    {
        $number = self::normalize($input);
        if (!preg_match('/\A([A-Z]{2})([A-Z0-9]+)\z/', $number, $parts)) {
            return FormatStatus::Malformed;
        }

        [, $country, $id] = $parts;
        $pattern = match ($country) {
            'AT' => 'U[0-9]{8}',
            'BE' => '[01][0-9]{9}',
            'BG' => '[0-9]{9,10}',
            'CY' => '[0-9]{8}[A-Z]',
            'CZ' => '[0-9]{8,10}',
            'DK', 'FI', 'HU', 'LU', 'MT', 'SI' => '[0-9]{8}',
            'CH', 'DE', 'EE', 'EL', 'NO', 'PT' => '[0-9]{9}',
            'ES' => '[A-Z0-9][0-9]{7}[A-Z0-9]',
            'FR' => '[A-Z0-9]{2}[0-9]{9}',
            'GB', 'LT', 'XI' => '[0-9]{9}(?:[0-9]{3})?',
            'AU', 'HR', 'IT', 'LV' => '[0-9]{11}',
            'IE' => '(?:[0-9]{7}[A-Z]{1,2}|[0-9][A-Z][0-9]{5}[A-Z])',
            'NL' => '[0-9]{9}B[0-9]{2}',
            'PL', 'SK' => '[0-9]{10}',
            'RO' => '[0-9]{2,10}',
            'SE' => '[0-9]{12}',
            default => null,
        };
        if ($pattern === null) {
            return FormatStatus::Unsupported;
        }
        if (!preg_match('/\A' . $pattern . '\z/', $id)) {
            return FormatStatus::Malformed;
        }

        $checksum = match ($country) {
            'CH' => self::weighted($id, [5, 4, 3, 2, 7, 6, 5, 4, 1]) % 11 === 0,
            'NO' => self::weighted($id, [3, 2, 7, 6, 5, 4, 3, 2, 1]) % 11 === 0,
            'AU' => (self::weighted($id, [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19]) - 10) % 89 === 0,
            default => true,
        };
        return $checksum ? FormatStatus::Recognized : FormatStatus::Malformed;
    }

    /** @param list<int> $weights */
    private static function weighted(#[\SensitiveParameter] string $digits, array $weights): int
    {
        $total = 0;
        foreach ($weights as $index => $weight) {
            $total += (int) $digits[$index] * $weight;
        }
        return $total;
    }
}
