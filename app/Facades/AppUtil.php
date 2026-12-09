<?php

namespace OGame\Facades;

use Illuminate\Support\Facades\Facade;
use RuntimeException;

class AppUtil extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'appUtil';
    }

    /**
     * Format a number without rounding it down. Show the full number.
     *
     * @param int|float $number
     * @return string
     */
    public static function formatNumber(int|float $number): string
    {
        // If number is less than 1,000, just return it with no formatting
        return number_format($number, 0, ',', ',');
    }

    /**
     * Get units array for number formatting based on locale.
     *
     * @param string|null $locale
     * @return array<int, string>
     */
    protected static function getUnits(string|null $locale = null): array
    {
        if ($locale === null) {
            $locale = (function_exists('app') && app()->bound('translator')) ? app()->getLocale() : 'en';
        }

        if ($locale === 'fr') {
            return [
                1000000000000000 => 'Brd',
                1000000000000 => 'B',
                1000000000 => 'Mrd',
                1000000 => 'Mn',
            ];
        }

        return [
            1000000000000000 => 'Qa',
            1000000000000 => 'Tr',
            1000000000 => 'Bn',
            1000000 => 'Mn',
        ];
    }

    /**
     * Format a number with K for thousands, Mn for millions, Bn/Mrd for billions,
     * Tr/B for trillions, and Qa/Brd for quadrillions.
     *
     * @param int|float $number
     * @param string|null $locale
     * @return string
     */
    public static function formatNumberShort(int|float $number, string|null $locale = null): string
    {
        $units = self::getUnits($locale);
        $abs = abs($number);

        foreach ($units as $threshold => $unit) {
            if ($abs >= $threshold) {
                $sign = $number < 0 ? '-' : '';
                return $sign . number_format($abs / $threshold, 0) . $unit;
            }
        }

        if ($abs > 10000) {
            $sign = $number < 0 ? '-' : '';
            return $sign . number_format(floor($abs / 1000), 0) . 'K';
        } elseif ($abs > 1000) {
            $sign = $number < 0 ? '-' : '';
            $thousands = floor(($abs / 1000) * 10) / 10;
            $decimalPlaces = ((int) $abs % 1000) === 0 ? 0 : 1;
            return $sign . number_format($thousands, $decimalPlaces, ',', '') . 'K';
        } else {
            return number_format($number, 0, ',', ',');
        }
    }

    /**
     * Format a number with up to three decimal places and proper magnitude unit
     * (Mn, Bn/Mrd, Tr/B, Qa/Brd), and format numbers below 1 million with commas as thousands separator.
     *
     * @param int|float $number
     * @param string|null $locale
     * @return string
     */
    public static function formatNumberLong(int|float $number, string|null $locale = null): string
    {
        $units = self::getUnits($locale);
        $abs = abs($number);

        foreach ($units as $threshold => $unit) {
            if ($abs >= $threshold) {
                $sign = $number < 0 ? '-' : '';
                $scaled = $abs / $threshold;
                $formattedNumber = number_format($scaled, 3, '.', '');

                if (floor($scaled) == $scaled) {
                    return $sign . floor($scaled) . $unit;
                }

                $formattedNumber = rtrim($formattedNumber, '0');
                $formattedNumber = rtrim($formattedNumber, '.');

                return $sign . $formattedNumber . $unit;
            }
        }

        return number_format((int) $number, 0, '.', ',');
    }

    /**
     * Helper method to convert building/research time from seconds to human
     * readable format, including weeks and days if applicable.
     *
     * @param int|float $seconds
     * @return string
     */
    public static function formatTimeDuration(int|float $seconds): string
    {
        $totalSeconds = max(0, (int) floor($seconds));
        $weeks = intdiv($totalSeconds, 604800); // 60*60*24*7
        $days = intdiv($totalSeconds % 604800, 86400); // Remaining seconds divided by number of seconds in a day
        $hours = intdiv($totalSeconds % 86400, 3600); // Remaining seconds divided by number of seconds in an hour
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;

        $formatted_string = '';
        if ($weeks > 0) {
            $formatted_string .= $weeks . 'w ';
        }

        if ($days > 0) {
            $formatted_string .= $days . 'd ';
        }

        if ($hours > 0) {
            $formatted_string .= $hours . 'h ';
        }

        if ($minutes > 0) {
            $formatted_string .= $minutes . 'm ';
        }

        if (empty($formatted_string)) {
            $formatted_string .= $seconds . 's';
        }

        return trim($formatted_string);
    }

    /**
     * Helper method to convert seconds to human-readable duration format.
     *
     * @param int|float $seconds
     * @return string
     */
    public static function formatSeconds(int|float $seconds): string
    {
        return self::formatTimeDuration($seconds);
    }

    /**
     * Helper method to convert building/research time from seconds to <time datetime=""> format.
     *
     * @param int|float $seconds
     * @return string
     */
    public static function formatDateTimeDuration(int|float $seconds): string
    {
        $totalSeconds = max(0, (int) floor($seconds));
        $weeks = intdiv($totalSeconds, 604800); // 60*60*24*7
        $days = intdiv($totalSeconds % 604800, 86400); // Remaining seconds divided by number of seconds in a day
        $hours = intdiv($totalSeconds % 86400, 3600); // Remaining seconds divided by number of seconds in an hour
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;

        $formatted_string = '';
        if ($weeks > 0) {
            $formatted_string .= $weeks . 'W';
        }

        if ($days > 0) {
            $formatted_string .= $days . 'D';
        }

        if ($hours > 0) {
            $formatted_string .= $hours . 'H';
        }

        if ($minutes > 0) {
            $formatted_string .= $minutes . 'M';
        }

        if ($seconds > 0) {
            $formatted_string .= $seconds . 'S';
        }

        return 'PT' . trim($formatted_string);
    }

    /**
     * Parse a resource value that may include k/m/b suffixes.
     * Examples: 1k = 1,000; 2.5m = 2,500,000; 1b = 1,000,000,000
     *
     * @param string|int|float|null $value
     * @return int
     */
    public static function parseResourceValue(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_numeric($value)) {
            return (int)$value;
        }

        // Convert to lowercase for easier matching.
        $value = strtolower(trim($value));

        // Remove any spaces or commas from the number.
        $value = str_replace([' ', ','], '', $value);

        // Match the number and suffix.
        if (!preg_match('/^(-?\d+\.?\d*)(k|m|mn|b|bn|mrd|t|tr|qa|brd)?$/', $value, $matches)) {
            return 0;
        }

        $number = (float)$matches[1];
        $suffix = $matches[2] ?? '';

        // Apply multiplier based on suffix.
        return (int)match($suffix) {
            'k' => $number * 1000,
            'm', 'mn' => $number * 1000000,
            'b', 'bn', 'mrd' => $number * 1000000000,
            't', 'tr' => $number * 1000000000000,
            'qa', 'brd' => $number * 1000000000000000,
            default => $number,
        };
    }

    /**
     * Select a random key from a weighted associative array.
     *
     * @param array<int|string, int> $weights Associative array of [key => weight]
     * @return int|string The selected key
     */
    public static function selectWeightedRandom(array $weights): int|string
    {
        if ($weights === []) {
            throw new RuntimeException('Cannot select a weighted random key from an empty array.');
        }

        // max(1, ...) keeps random_int valid when every weight is zero; the loop then never
        // matches and we fall through to the first key below.
        $totalWeight = array_sum($weights);
        $rand = random_int(1, max(1, $totalWeight));

        $cumulative = 0;
        foreach ($weights as $key => $weight) {
            $cumulative += $weight;
            if ($rand <= $cumulative) {
                return $key;
            }
        }

        // Reached only when all weights are zero; return the first key deterministically.
        return array_key_first($weights);
    }
}
