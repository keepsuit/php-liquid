<?php

namespace Keepsuit\Liquid\Support;

use DateTimeInterface;

/**
 * Ruby-compatible strftime formatting with English names, independent of locale.
 * Supports the `-`, `_`, `0` and `^` flags, widths up to 999 and `%:z`; unsupported directives are left as literal text.
 *
 * @internal
 */
final class StrftimeFormatter
{
    public function format(DateTimeInterface $date, string $format): string
    {
        return preg_replace_callback(
            '/%([-_0^]*)((?:[1-9]\d{0,2})?)(:(?=z))?(.)/s',
            function (array $match) use ($date): string {
                [$literal, $flags, $width, $colon, $directive] = $match;

                $value = $this->directive($date, $directive, $colon === ':');
                if ($value === null) {
                    return $literal;
                }

                $width = (int) $width;

                // For fractions of a second, the width is the number of digits.
                if ($width > 0 && ($directive === 'N' || $directive === 'L')) {
                    return substr(str_pad($date->format('u'), $width, '0'), 0, $width);
                }

                // `-` disables padding, otherwise the last padding flag wins.
                $padding = str_contains($flags, '-') ? '-' : substr(str_replace('^', '', $flags), -1);

                if (is_int($value)) {
                    if ($padding === '-') {
                        return (string) $value;
                    }

                    $width = $width ?: match ($directive) {
                        's', 'u', 'w' => 1, 'j' => 3, 'Y', 'G' => 4, default => 2,
                    };
                    $zeroPadded = $padding === '0' || ($padding === '' && ! str_contains('ekl', $directive));

                    return sprintf($zeroPadded ? '%0*d' : '%*d', $width, $value);
                }

                if (str_contains($flags, '^')) {
                    $value = strtoupper($value);
                }

                return match (true) {
                    $value === '' || $padding === '-' => $value,
                    // The zeros go between the sign and the hours.
                    $directive === 'z' => $value[0].str_pad(substr($value, 1), $width - 1, '0', STR_PAD_LEFT),
                    default => str_pad($value, $width, $padding === '0' ? '0' : ' ', STR_PAD_LEFT),
                };
            },
            $format
        ) ?? $format;
    }

    private function directive(DateTimeInterface $date, string $directive, bool $colon): int|string|null
    {
        $int = fn (string $phpFormat): int => (int) $date->format($phpFormat);

        return match ($directive) {
            'd', 'e' => $int('j'),
            'H', 'k' => $int('G'),
            'I', 'l' => $int('g'),
            'm' => $int('n'),
            'M' => $int('i'),
            'S' => $int('s'),
            'y' => $int('y'),
            'Y' => $int('Y'),
            'G' => $int('o'),
            'g' => $int('o') % 100,
            'C' => intdiv($int('Y'), 100),
            'u' => $int('N'),
            'w' => $int('w'),
            'V' => $int('W'),
            'j' => $int('z') + 1,
            'U' => intdiv($int('z') + 7 - $int('w'), 7),
            'W' => intdiv($int('z') + 7 - ($int('N') - 1), 7),
            'a' => $date->format('D'),
            'A' => $date->format('l'),
            'b', 'h' => $date->format('M'),
            'B' => $date->format('F'),
            'p' => $date->format('A'),
            'P' => $date->format('a'),
            's' => $int('U'),
            'L' => $date->format('v'),
            'N' => $date->format('u').'000',
            'z' => $date->format($colon ? 'P' : 'O'),
            'Z' => match (true) {
                preg_match('/^[+-]/', $date->getTimezone()->getName()) === 1 => '',
                // PHP keeps the ISO 8601 `Z` suffix as the zone name, Ruby reports it as UTC.
                $date->format('T') === 'Z' => 'UTC',
                default => $date->format('T'),
            },
            'n' => "\n",
            't' => "\t",
            '%' => '%',
            'c' => $this->format($date, '%a %b %e %T %Y'),
            'D', 'x' => $this->format($date, '%m/%d/%y'),
            'F' => $this->format($date, '%Y-%m-%d'),
            'v' => $this->format($date, '%e-%^b-%Y'),
            'r' => $this->format($date, '%I:%M:%S %p'),
            'R' => $this->format($date, '%H:%M'),
            'T', 'X' => $this->format($date, '%H:%M:%S'),
            default => null,
        };
    }
}
