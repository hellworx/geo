<?php

namespace GeoData\Algorithm;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\Position;

/**
 * Formats a position as DD, DDM or DMS, latitude first.
 */
final class CoordinateFormatter
{
    public const DD = 'DD';
    public const DDM = 'DDM';
    public const DMS = 'DMS';

    public static function format(Position $position, string $format = self::DD, int $precision = 6, bool $hemisphere = true): string
    {
        return self::formatValue($position->getLatitude(), 'lat', $format, $precision, $hemisphere)
            . ', '
            . self::formatValue($position->getLongitude(), 'lon', $format, $precision, $hemisphere);
    }

    private static function formatValue(float $value, string $axis, string $format, int $precision, bool $hemisphere): string
    {
        if ($precision < 0) {
            throw new InvalidArgumentException('Precision must not be negative.');
        }

        $negative = $value < 0;
        $absolute = abs($value);
        $roundsToZero = match ($format) {
            self::DD => round($absolute, $precision) === 0.0,
            self::DDM => round($absolute * 60, $precision) === 0.0,
            self::DMS => round($absolute * 3600, $precision) === 0.0,
            default => false,
        };
        if ($roundsToZero) {
            $negative = false;
            $absolute = 0.0;
        }
        $letter = $axis === 'lat'
            ? ($negative ? 'S' : 'N')
            : ($negative ? 'W' : 'E');
        $suffix = $negative && !$hemisphere ? '-' : '';

        return match ($format) {
            self::DD => $suffix . number_format($absolute, $precision, '.', '') . ($hemisphere ? $letter : ''),
            self::DDM => self::formatDdm($absolute, $precision, $hemisphere, $letter, $suffix),
            self::DMS => self::formatDms($absolute, $precision, $hemisphere, $letter, $suffix),
            default => throw new InvalidArgumentException(sprintf('Unknown coordinate format "%s".', $format)),
        };
    }

    private static function formatDdm(float $absolute, int $precision, bool $hemisphere, string $letter, string $suffix): string
    {
        $degrees = (int) floor($absolute);
        $minutes = ($absolute - $degrees) * 60;
        $rounded = round($minutes, $precision);
        if ($rounded >= 60) {
            $degrees++;
            $rounded = 0.0;
        }

        $output = $suffix . $degrees . '°' . number_format($rounded, $precision, '.', '') . "'";
        return $hemisphere ? $output . $letter : $output;
    }

    private static function formatDms(float $absolute, int $precision, bool $hemisphere, string $letter, string $suffix): string
    {
        $degrees = (int) floor($absolute);
        $minutesTotal = ($absolute - $degrees) * 60;
        $minutes = (int) floor($minutesTotal);
        $seconds = ($minutesTotal - $minutes) * 60;
        $rounded = round($seconds, $precision);
        if ($rounded >= 60) {
            $rounded = 0.0;
            $minutes++;
        }
        if ($minutes >= 60) {
            $minutes = 0;
            $degrees++;
        }

        $output = $suffix . $degrees . '°' . $minutes . "'" . number_format($rounded, $precision, '.', '') . '"';
        return $hemisphere ? $output . $letter : $output;
    }
}
