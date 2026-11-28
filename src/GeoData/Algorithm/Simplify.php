<?php

namespace GeoData\Algorithm;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Position;

/**
 * Iterative Ramer-Douglas-Peucker simplification in meters.
 *
 * Distances are measured in a local tangent plane derived from earth-centered
 * coordinates, which keeps antimeridian and polar cases correct instead of
 * relying on a raw longitude difference.
 */
final class Simplify
{
    /**
     * @param array<int, Position> $positions
     * @return list<int> indexes of retained positions
     */
    public static function indices(array $positions, float $tolerance): array
    {
        if (!is_finite($tolerance) || $tolerance < 0) {
            throw new InvalidArgumentException('Tolerance must be a non-negative number of meters.');
        }

        $positions = array_values($positions);
        $count = count($positions);
        if ($count <= 2) {
            return $count === 0 ? [] : range(0, $count - 1);
        }

        $keep = array_fill(0, $count, false);
        $keep[0] = true;
        $keep[$count - 1] = true;

        /** @var list<array{int, int}> $stack */
        $stack = [[0, $count - 1]];
        while ($stack !== []) {
            [$start, $end] = array_pop($stack);
            if ($end - $start < 2) {
                continue;
            }

            $maxDistance = -1.0;
            $maxIndex = $start;
            for ($i = $start + 1; $i < $end; $i++) {
                $distance = self::pointToSegment($positions[$i], $positions[$start], $positions[$end]);
                if ($distance > $maxDistance) {
                    $maxDistance = $distance;
                    $maxIndex = $i;
                }
            }

            if ($maxDistance > $tolerance) {
                $keep[$maxIndex] = true;
                $stack[] = [$start, $maxIndex];
                $stack[] = [$maxIndex, $end];
            }
        }

        $indexes = [];
        foreach ($keep as $index => $kept) {
            if ($kept) {
                $indexes[] = $index;
            }
        }

        return $indexes;
    }

    /**
     * @param array<int, Position> $positions
     * @return list<Position>
     */
    public static function positions(array $positions, float $tolerance): array
    {
        $positions = array_values($positions);
        $result = [];
        foreach (self::indices($positions, $tolerance) as $index) {
            $result[] = $positions[$index];
        }
        return $result;
    }

    public static function lineString(LineString $line, float $tolerance): LineString
    {
        $simplified = new LineString(self::positions($line->getPositions(), $tolerance));
        $simplified->setBoundingBox($line->getBoundingBox());
        $simplified->setForeignMembers($line->getForeignMembers());

        return $simplified;
    }

    private static function pointToSegment(Position $point, Position $start, Position $end): float
    {
        [$px, $py] = self::project($point, $start);
        [$bx, $by] = self::project($end, $start);

        // A radial displacement (notably an antipodal point) has no east/north
        // component, so projection alone would report zero deviation. Fall back
        // to the great-circle distance whenever that happens.
        if (hypot($px, $py) < 1e-9) {
            $radial = Distance::haversine($start, $point);
            if ($radial > 0.0) {
                return $radial;
            }
        }

        $lengthSquared = $bx * $bx + $by * $by;
        if ($lengthSquared === 0.0) {
            return Distance::haversine($start, $point);
        }

        $t = ($px * $bx + $py * $by) / $lengthSquared;
        $t = max(0.0, min(1.0, $t));

        return hypot($px - $t * $bx, $py - $t * $by);
    }

    /**
     * @return array{float, float} local east/north meters relative to origin
     */
    private static function project(Position $point, Position $origin): array
    {
        $originVector = self::ecef($origin);
        [$east, $north] = self::tangentBasis($originVector);
        $pointVector = self::ecef($point);

        $dx = $pointVector[0] - $originVector[0];
        $dy = $pointVector[1] - $originVector[1];
        $dz = $pointVector[2] - $originVector[2];

        return [
            $dx * $east[0] + $dy * $east[1] + $dz * $east[2],
            $dx * $north[0] + $dy * $north[1] + $dz * $north[2],
        ];
    }

    /**
     * @return array{float, float, float}
     */
    private static function ecef(Position $position): array
    {
        $latitude = deg2rad($position->getLatitude());
        $longitude = deg2rad($position->getLongitude());
        $radius = Distance::EARTH_RADIUS;

        return [
            $radius * cos($latitude) * cos($longitude),
            $radius * cos($latitude) * sin($longitude),
            $radius * sin($latitude),
        ];
    }

    /**
     * @param array{float, float, float} $up
     * @return array{array{float, float, float}, array{float, float, float}}
     */
    private static function tangentBasis(array $up): array
    {
        $east = self::cross([0.0, 0.0, 1.0], $up);
        $eastLength = sqrt($east[0] ** 2 + $east[1] ** 2 + $east[2] ** 2);
        if ($eastLength < 1e-12) {
            // At a pole longitude is degenerate; any tangent direction works.
            $east = [1.0, 0.0, 0.0];
        } else {
            $east = [$east[0] / $eastLength, $east[1] / $eastLength, $east[2] / $eastLength];
        }

        $north = self::cross($up, $east);
        $northLength = sqrt($north[0] ** 2 + $north[1] ** 2 + $north[2] ** 2);
        $north = [$north[0] / $northLength, $north[1] / $northLength, $north[2] / $northLength];

        return [$east, $north];
    }

    /**
     * @param array{float, float, float} $a
     * @param array{float, float, float} $b
     * @return array{float, float, float}
     */
    private static function cross(array $a, array $b): array
    {
        return [
            $a[1] * $b[2] - $a[2] * $b[1],
            $a[2] * $b[0] - $a[0] * $b[2],
            $a[0] * $b[1] - $a[1] * $b[0],
        ];
    }
}
