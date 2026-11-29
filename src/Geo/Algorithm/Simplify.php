<?php

namespace Geo\Algorithm;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Position;

/**
 * Iterative Ramer-Douglas-Peucker simplification in meters.
 *
 * Distances are measured on the sphere, which keeps antimeridian and polar
 * cases correct instead of relying on a raw longitude difference.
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
     * The endpoints define an orthonormal frame (start vector, tangent toward
     * the end, and their normal). The point is projected into that frame: the
     * angle along the tangent is its position on the circle, the component
     * along the normal is its distance from the circle. Building the tangent
     * from longitude/latitude with reduced-angle sine and cosine avoids the
     * cancellation that made `cross(start, end)` meaningless for nearly
     * antipodal endpoints (where a one-ulp longitude error is amplified).
     * A point whose projection falls outside the minor arc is measured to the
     * nearer endpoint; coincident or exactly antipodal endpoints have no
     * unique arc and fall back the same way.
     */
    private static function pointToSegment(Position $point, Position $start, Position $end): float
    {
        $p = self::unitVector($point);

        $startLat = deg2rad($start->getLatitude());
        $startLon = deg2rad($start->getLongitude());
        $endLat = deg2rad($end->getLatitude());

        $sinStartLat = sin($startLat);
        $cosStartLat = cos($startLat);
        $sinStartLon = sin($startLon);
        $cosStartLon = cos($startLon);

        $a = [$cosStartLat * $cosStartLon, $cosStartLat * $sinStartLon, $sinStartLat];

        $deltaLon = $end->getLongitude() - $start->getLongitude();
        $sinDeltaLon = self::sinDegrees($deltaLon);
        $cosDeltaLon = self::cosDegrees($deltaLon);
        $cosEndLat = cos($endLat);
        $sinEndLat = sin($endLat);

        // Initial direction toward the end in the local east/north basis.
        $east = $sinDeltaLon * $cosEndLat;
        $north = $cosStartLat * $sinEndLat - $sinStartLat * $cosEndLat * $cosDeltaLon;
        $sine = hypot($east, $north);
        if ($sine < 1e-15) {
            // Coincident or exactly antipodal endpoints define no unique arc.
            return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
        }

        $tangent = [
            -$east * $sinStartLon - $north * $sinStartLat * $cosStartLon,
            $east * $cosStartLon - $north * $sinStartLat * $sinStartLon,
            $north * $cosStartLat,
        ];
        $tangentLength = self::length($tangent);
        $tangent = [
            $tangent[0] / $tangentLength,
            $tangent[1] / $tangentLength,
            $tangent[2] / $tangentLength,
        ];

        $normal = self::cross($a, $tangent);
        $normalLength = self::length($normal);
        if ($normalLength < 1e-15) {
            return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
        }
        $normal = [$normal[0] / $normalLength, $normal[1] / $normalLength, $normal[2] / $normalLength];

        $up = $p[0] * $a[0] + $p[1] * $a[1] + $p[2] * $a[2];
        $along = $p[0] * $tangent[0] + $p[1] * $tangent[1] + $p[2] * $tangent[2];
        $across = $p[0] * $normal[0] + $p[1] * $normal[1] + $p[2] * $normal[2];

        $radial = hypot($up, $along);
        if ($radial < 1e-15) {
            // The point is a pole of the segment's great circle.
            return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
        }

        $arc = atan2(
            $sine,
            $cosStartLat * $cosEndLat * $cosDeltaLon + $sinStartLat * $sinEndLat
        );
        $parameter = atan2($along, $up);
        if ($parameter < 0.0 || $parameter > $arc) {
            return min(Distance::haversine($start, $point), Distance::haversine($end, $point));
        }

        return atan2(abs($across), $radial) * Distance::EARTH_RADIUS;
    }

    /**
     * Sine of an angle in degrees, reduced so exact multiples of 90 degrees
     * stay exact instead of inheriting the rounding of pi.
     */
    private static function sinDegrees(float $degrees): float
    {
        $degrees = fmod($degrees, 360.0);
        if ($degrees > 180.0) {
            $degrees -= 360.0;
        } elseif ($degrees < -180.0) {
            $degrees += 360.0;
        }
        if ($degrees > 90.0) {
            $degrees = 180.0 - $degrees;
        } elseif ($degrees < -90.0) {
            $degrees = -180.0 - $degrees;
        }

        return sin(deg2rad($degrees));
    }

    private static function cosDegrees(float $degrees): float
    {
        return self::sinDegrees($degrees + 90.0);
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
