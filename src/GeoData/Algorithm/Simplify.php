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

    /**
     * Great-circle distance from a point to the minor arc between two others.
     *
     * The earlier tangent-plane projection was undefined (or numerically
     * meaningless) near the antipode of the segment start, so a detour that
     * loops near the antipode could vanish. Working on the sphere has no such
     * singularity: the arc is the shorter part of a great circle, and a point
     * outside it is measured to the nearer endpoint.
     */
    private static function pointToSegment(Position $point, Position $start, Position $end): float
    {
        $a = self::unitVector($start);
        $b = self::unitVector($end);
        $p = self::unitVector($point);

        $normal = self::cross($a, $b);
        $normalLength = self::length($normal);
        if ($normalLength < 1e-15) {
            // Coincident or exactly antipodal endpoints define no unique arc.
            return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
        }
        $normal = [$normal[0] / $normalLength, $normal[1] / $normalLength, $normal[2] / $normalLength];

        $dot = $p[0] * $normal[0] + $p[1] * $normal[1] + $p[2] * $normal[2];
        $projected = [$p[0] - $dot * $normal[0], $p[1] - $dot * $normal[1], $p[2] - $dot * $normal[2]];
        $projectedLength = self::length($projected);
        if ($projectedLength < 1e-15) {
            // The point is a pole of the segment's great circle.
            return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
        }
        $q = [
            $projected[0] / $projectedLength,
            $projected[1] / $projectedLength,
            $projected[2] / $projectedLength,
        ];

        $arc = self::angle($a, $b);
        $toStart = self::angle($a, $q);
        $toEnd = self::angle($q, $b);
        if (abs($toStart + $toEnd - $arc) <= 1e-10) {
            return self::angle($p, $q) * Distance::EARTH_RADIUS;
        }

        return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
    }

    /**
     * @return array{float, float, float}
     */
    private static function unitVector(Position $position): array
    {
        $latitude = deg2rad($position->getLatitude());
        $longitude = deg2rad($position->getLongitude());

        return [
            cos($latitude) * cos($longitude),
            cos($latitude) * sin($longitude),
            sin($latitude),
        ];
    }

    /**
     * Angle between two unit vectors, in radians.
     *
     * @param array{float, float, float} $a
     * @param array{float, float, float} $b
     */
    private static function angle(array $a, array $b): float
    {
        return atan2(self::length(self::cross($a, $b)), $a[0] * $b[0] + $a[1] * $b[1] + $a[2] * $b[2]);
    }

    /**
     * @param array{float, float, float} $vector
     */
    private static function length(array $vector): float
    {
        return sqrt($vector[0] ** 2 + $vector[1] ** 2 + $vector[2] ** 2);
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
