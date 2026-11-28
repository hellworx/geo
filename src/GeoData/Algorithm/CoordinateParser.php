<?php

namespace GeoData\Algorithm;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\Position;

/**
 * Parses common GPS coordinate notations.
 *
 * Input is latitude first, longitude second, as people usually write it.
 * Hemisphere letters decide the sign and may also reverse the order when the
 * longitude comes first. Without hemispheres the signed first value is the
 * latitude.
 */
final class CoordinateParser
{
    private const COMPONENT = '(?:(N|S|E|W)\s*)?'
        . '([+-]?\d+(?:\.\d+)?)\s*(?:[°º˚dD]\s*)?'
        . '(?:(\d+(?:\.\d+)?)\s*[\'′mM]\s*)?'
        . '(?:(\d+(?:\.\d+)?)\s*["″]\s*)?'
        . '(?:(N|S|E|W))?';

    public static function parse(string $value): Position
    {
        $pattern = '/^\s*' . self::COMPONENT . '\s*[,;]?\s+' . self::COMPONENT . '\s*$/ui';

        if (preg_match($pattern, $value, $matches, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw new InvalidArgumentException(sprintf('Unable to parse coordinate "%s".', $value));
        }

        $first = self::component($matches, 0, $value);
        $second = self::component($matches, 1, $value);

        if ($first['axis'] !== null && $second['axis'] !== null && $first['axis'] === $second['axis']) {
            throw new InvalidArgumentException('A coordinate pair needs one latitude and one longitude.');
        }

        if ($first['axis'] === 'lon' || $second['axis'] === 'lat') {
            $latitude = $second['value'];
            $longitude = $first['value'];
        } else {
            $latitude = $first['value'];
            $longitude = $second['value'];
        }

        return new Position($longitude, $latitude);
    }

    /**
     * @param array<int, string|null> $matches
     * @return array{value: float, axis: 'lat'|'lon'|null}
     */
    private static function component(array $matches, int $index, string $original): array
    {
        $offset = $index * 5;
        $leading = strtoupper((string) ($matches[1 + $offset] ?? ''));
        $trailing = strtoupper((string) ($matches[5 + $offset] ?? ''));
        if ($leading !== '' && $trailing !== '' && ($leading !== $trailing)) {
            throw new InvalidArgumentException(
                sprintf('Conflicting hemisphere suffixes in coordinate "%s".', $original)
            );
        }
        $hemisphere = $leading !== '' ? $leading : $trailing;

        $degreesText = trim((string) ($matches[2 + $offset] ?? '0'));
        $degrees = (float) $degreesText;
        $minutes = (float) ($matches[3 + $offset] ?? '0');
        $seconds = (float) ($matches[4 + $offset] ?? '0');

        if ($minutes < 0 || $minutes >= 60 || $seconds < 0 || $seconds >= 60) {
            throw new InvalidArgumentException(sprintf('Invalid minutes or seconds in coordinate "%s".', $original));
        }

        // Preserve the sign of negative zero (-0°), which a float comparison
        // would otherwise lose.
        $negativeSign = str_starts_with($degreesText, '-');
        $negative = $negativeSign;
        $value = abs($degrees) + $minutes / 60 + $seconds / 3600;

        $axis = null;
        if ($hemisphere === 'N' || $hemisphere === 'S') {
            $axis = 'lat';
        } elseif ($hemisphere === 'E' || $hemisphere === 'W') {
            $axis = 'lon';
        }

        if ($hemisphere === 'S' || $hemisphere === 'W') {
            // A negative sign and S/W agree; only N/E can contradict a sign.
            $negative = true;
        } elseif ($negativeSign && ($hemisphere === 'N' || $hemisphere === 'E')) {
            throw new InvalidArgumentException('Coordinate cannot mix a negative value with an N/E hemisphere.');
        }

        $value = $negative ? -$value : $value;

        if ($axis === 'lat' && ($value < -90 || $value > 90)) {
            throw new InvalidArgumentException('Latitude must be between -90 and 90 degrees.');
        }
        if ($axis === 'lon' && ($value < -180 || $value > 180)) {
            throw new InvalidArgumentException('Longitude must be between -180 and 180 degrees.');
        }

        return ['value' => $value, 'axis' => $axis];
    }
}
