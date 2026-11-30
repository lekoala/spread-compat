<?php

declare(strict_types=1);

namespace LeKoala\SpreadCompat\Common;

use DateInterval;
use LeKoala\Baresheet\Spread;

/**
 * Normalize engine-specific cell values to SpreadCompat's canonical text values.
 */
trait CanonicalValues
{
    /**
     * @param array<mixed> $row
     * @return array<mixed>
     */
    protected function canonicalizeRow(array $row): array
    {
        foreach ($row as $key => $value) {
            $row[$key] = self::canonicalizeValue($value);
        }
        return $row;
    }

    private static function canonicalizeValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateInterval) {
            return self::stringifyDateInterval($value);
        }
        if ($value instanceof \DateTimeInterface && $value->format('Y-m-d') === '1899-12-30') {
            // Excel serial dates below 1 are times of day. OpenSpout exposes them
            // on the Excel epoch date instead of as a time-only value.
            return Spread::formatTimeComponents(
                (int) $value->format('H'),
                (int) $value->format('i'),
                (int) $value->format('s'),
                (int) $value->format('u')
            );
        }
        return Spread::stringifyValue($value);
    }

    /**
     * Baresheet represents elapsed durations as [-]H:MM:SS[.ffffff].
     * Calendar durations cannot be converted exactly without a reference date,
     * so keep those in their ISO 8601 form instead of silently approximating them.
     */
    private static function stringifyDateInterval(DateInterval $interval): string
    {
        if ($interval->y !== 0 || $interval->m !== 0) {
            return self::dateIntervalToIso8601($interval);
        }

        $seconds = $interval->s + $interval->i * 60 + $interval->h * 3600 + $interval->d * 86400;
        $microseconds = (int) round($interval->f * 1_000_000);
        if ($microseconds === 1_000_000) {
            $seconds++;
            $microseconds = 0;
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;
        $negative = $interval->invert === 1 && ($seconds > 0 || $microseconds > 0);

        $result = sprintf(
            '%s%d:%02d:%02d',
            $negative ? '-' : '',
            $hours,
            $minutes,
            $remainingSeconds
        );
        if ($microseconds > 0) {
            $result .= '.' . str_pad((string) $microseconds, 6, '0', STR_PAD_LEFT);
        }
        return $result;
    }

    private static function dateIntervalToIso8601(DateInterval $interval): string
    {
        $date = '';
        if ($interval->y !== 0) {
            $date .= $interval->y . 'Y';
        }
        if ($interval->m !== 0) {
            $date .= $interval->m . 'M';
        }
        if ($interval->d !== 0) {
            $date .= $interval->d . 'D';
        }

        $time = '';
        if ($interval->h !== 0) {
            $time .= $interval->h . 'H';
        }
        if ($interval->i !== 0) {
            $time .= $interval->i . 'M';
        }
        if ($interval->s !== 0 || $interval->f != 0.0) {
            $seconds = (string) $interval->s;
            if ($interval->f != 0.0) {
                $seconds .= rtrim(sprintf('%.6F', $interval->f), '0');
            }
            $time .= $seconds . 'S';
        }

        if ($date === '' && $time === '') {
            return 'PT0S';
        }
        return ($interval->invert === 1 ? '-' : '') . 'P' . $date . ($time !== '' ? 'T' . $time : '');
    }
}
