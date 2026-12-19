<?php

declare(strict_types=1);

namespace Avatcado\Tests;

use Avatcado\EoriFormat;
use Avatcado\FormatStatus;
use Avatcado\VatFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormatTest extends TestCase
{
    public static function vatExamples(): iterable
    {
        $recognized = [
            'ATU12345678', 'BE0123456789', 'BG123456789', 'HR12345678901', 'CY12345678A', 'CZ12345678',
            'DK12345678', 'EE123456789', 'FI12345678', 'FRAB123456789', 'DE123456789', 'EL123456789',
            'HU12345678', 'IE1234567A', 'IE1A12345B', 'IT12345678901', 'LV12345678901', 'LT123456789',
            'LU12345678', 'MT12345678', 'NL123456789B01', 'PL1234567890', 'PT123456789', 'RO12',
            'SK1234567890', 'SI12345678', 'ESA12345678', 'SE123456789012', 'XI123456789', 'GB123456789012',
            'CHE-123.456.788 MWST', 'LI123456788', 'NO 123 456 785 MVA', 'AU51824753556', 'ABN 51 824 753 556',
            'de 000.000.000', 'CH222222225', "DE111\u{00a0}111111",
        ];
        foreach ($recognized as $value) {
            yield $value => [$value, FormatStatus::Recognized];
        }
        foreach (['US123', 'ZZ123', 'GR123456789'] as $value) {
            yield $value => [$value, FormatStatus::Unsupported];
        }
        foreach (
            [
            '', 'DE', 'DE123', 'DE12*34', '123456789', 'BE2123456789', 'NL123456789',
            'CHE123456789IVA', 'LI320000001', 'NO400000000', 'NO123456780MVA', 'AU51824753557',
            ] as $value
        ) {
            yield [$value, FormatStatus::Malformed];
        }
    }

    #[DataProvider('vatExamples')]
    public function testVatFormat(string $number, FormatStatus $status): void
    {
        self::assertSame($status, VatFormat::check($number));
    }

    public function testEoriHasSeparateCountryAndLengthRules(): void
    {
        foreach (['NL12abc', 'GB111111111111', 'XI123', 'el 123', 'GR123'] as $value) {
            self::assertSame(FormatStatus::Recognized, EoriFormat::check($value));
        }
        foreach (['NO123', 'AU51824753556', 'CH123456788'] as $value) {
            self::assertSame(FormatStatus::Unsupported, EoriFormat::check($value));
        }
        foreach (['', '12', 'GB123', 'GB11111111111B', 'NL1234567890123456'] as $value) {
            self::assertSame(FormatStatus::Malformed, EoriFormat::check($value));
        }
    }
}
