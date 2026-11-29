<?php

namespace Geo\Algorithm;

use Geo\Exception\ConvergenceException;
use Geo\Exception\InvalidArgumentException;
use Geo\Model\Document;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\Waypoint;

/**
 * Great-circle and ellipsoidal distance helpers. All distances are in meters.
 */
final class Distance
{
    public const EARTH_RADIUS = 6371008.8;

    private const WGS84_A = 6378137.0;
    private const WGS84_B = 6356752.314245;
    private const WGS84_F = 1 / 298.257223563;

    public static function haversine(Position $a, Position $b, float $radius = self::EARTH_RADIUS): float
    {
        if (!is_finite($radius) || $radius <= 0.0) {
            throw new InvalidArgumentException('Haversine radius must be finite and greater than zero.');
        }

        $lat1 = deg2rad($a->getLatitude());
        $lat2 = deg2rad($b->getLatitude());
        $deltaLat = $lat2 - $lat1;
        $deltaLon = deg2rad($b->getLongitude() - $a->getLongitude());

        $h = sin($deltaLat / 2) ** 2
            + cos($lat1) * cos($lat2) * sin($deltaLon / 2) ** 2;

        return 2 * $radius * atan2(sqrt($h), sqrt(max(0.0, 1 - $h)));
    }

    /**
     * Vincenty inverse formula on the WGS84 ellipsoid.
     */
    public static function vincenty(Position $a, Position $b, int $maxIterations = 200, float $tolerance = 1e-12): float
    {
        if ($maxIterations < 1) {
            throw new InvalidArgumentException('Vincenty maxIterations must be at least 1.');
        }
        if (!is_finite($tolerance) || $tolerance <= 0.0) {
            throw new InvalidArgumentException('Vincenty tolerance must be finite and greater than zero.');
        }

        $aLat = deg2rad($a->getLatitude());
        $bLat = deg2rad($b->getLatitude());
        $l = deg2rad($b->getLongitude() - $a->getLongitude());

        $u1 = atan((1 - self::WGS84_F) * tan($aLat));
        $u2 = atan((1 - self::WGS84_F) * tan($bLat));
        $sinU1 = sin($u1);
        $cosU1 = cos($u1);
        $sinU2 = sin($u2);
        $cosU2 = cos($u2);

        $lambda = $l;
        for ($iteration = 0; $iteration < $maxIterations; $iteration++) {
            $sinLambda = sin($lambda);
            $cosLambda = cos($lambda);
            $sinSigma = sqrt(
                ($cosU2 * $sinLambda) ** 2
                + ($cosU1 * $sinU2 - $sinU1 * $cosU2 * $cosLambda) ** 2
            );
            if ($sinSigma === 0.0) {
                return 0.0;
            }
            $cosSigma = $sinU1 * $sinU2 + $cosU1 * $cosU2 * $cosLambda;
            $sigma = atan2($sinSigma, $cosSigma);
            $sinAlpha = $cosU1 * $cosU2 * $sinLambda / $sinSigma;
            $cos2Alpha = 1 - $sinAlpha ** 2;
            $cos2SigmaM = $cos2Alpha === 0.0 ? 0.0 : $cosSigma - 2 * $sinU1 * $sinU2 / $cos2Alpha;
            $c = self::WGS84_F / 16 * $cos2Alpha * (4 + self::WGS84_F * (4 - 3 * $cos2Alpha));

            $previous = $lambda;
            $lambda = $l + (1 - $c) * self::WGS84_F * $sinAlpha
                * ($sigma + $c * $sinSigma * ($cos2SigmaM + $c * $cosSigma * (-1 + 2 * $cos2SigmaM ** 2)));

            if (abs($lambda - $previous) <= $tolerance) {
                $uSquared = $cos2Alpha * (self::WGS84_A ** 2 - self::WGS84_B ** 2) / self::WGS84_B ** 2;
                $bigA = 1 + $uSquared / 16384 * (4096 + $uSquared * (-768 + $uSquared * (320 - 175 * $uSquared)));
                $bigB = $uSquared / 1024 * (256 + $uSquared * (-128 + $uSquared * (74 - 47 * $uSquared)));
                $deltaSigma = $bigB * $sinSigma * ($cos2SigmaM + $bigB / 4 * (
                    $cosSigma * (-1 + 2 * $cos2SigmaM ** 2)
                    - $bigB / 6 * $cos2SigmaM * (-3 + 4 * $sinSigma ** 2) * (-3 + 4 * $cos2SigmaM ** 2)
                ));

                return self::WGS84_B * $bigA * ($sigma - $deltaSigma);
            }
        }

        throw new ConvergenceException('Vincenty inverse formula did not converge; points are nearly antipodal.');
    }

    /**
     * @param list<Position> $positions
     */
    public static function positions(array $positions, string $method = 'haversine'): float
    {
        $total = 0.0;
        $previous = null;
        foreach ($positions as $position) {
            if ($previous !== null) {
                $total += self::between($previous, $position, $method);
            }
            $previous = $position;
        }
        return $total;
    }

    public static function lineString(LineString $line, string $method = 'haversine'): float
    {
        return self::positions($line->getPositions(), $method);
    }

    public static function route(Route $route, string $method = 'haversine'): float
    {
        $positions = [];
        foreach ($route->getPoints() as $point) {
            $positions[] = $point->getPosition();
        }
        return self::positions($positions, $method);
    }

    public static function track(Track $track, string $method = 'haversine'): float
    {
        $total = 0.0;
        foreach ($track->getSegments() as $segment) {
            $positions = [];
            foreach ($segment->getPoints() as $point) {
                $positions[] = $point->getPosition();
            }
            $total += self::positions($positions, $method);
        }
        return $total;
    }

    public static function between(Position $a, Position $b, string $method = 'haversine'): float
    {
        return match ($method) {
            'haversine' => self::haversine($a, $b),
            'vincenty' => self::vincenty($a, $b),
            default => throw new InvalidArgumentException(sprintf('Unknown distance method "%s".', $method)),
        };
    }

    /**
     * Total length of every route, track and non-GPS geometry in a document.
     *
     * GPS features are measured from their typed points, so a route or track
     * is never counted twice through its derived geometry. A bare document
     * geometry is added as well.
     */
    public static function document(Document $document, string $method = 'haversine'): float
    {
        $total = 0.0;
        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Route) {
                $total += self::route($feature, $method);
                continue;
            }
            if ($feature instanceof Track) {
                $total += self::track($feature, $method);
                continue;
            }
            if ($feature instanceof Waypoint) {
                continue;
            }
            $geometry = $feature->getGeometry();
            if ($geometry !== null) {
                $total += self::geometry($geometry, $method);
            }
        }

        $geometry = $document->getGeometry();
        if ($geometry !== null) {
            $total += self::geometry($geometry, $method);
        }

        return $total;
    }

    /**
     * Length of a generic GeoJSON geometry. Points contribute nothing.
     */
    public static function geometry(Geometry $geometry, string $method = 'haversine'): float
    {
        if ($geometry instanceof LineString) {
            return self::lineString($geometry, $method);
        }
        if ($geometry instanceof MultiLineString) {
            $length = 0.0;
            foreach ($geometry->getLineStrings() as $line) {
                $length += self::lineString($line, $method);
            }
            return $length;
        }
        if ($geometry instanceof Polygon) {
            $length = 0.0;
            foreach ($geometry->getRings() as $ring) {
                $length += self::lineString($ring, $method);
            }
            return $length;
        }
        if ($geometry instanceof MultiPolygon) {
            $length = 0.0;
            foreach ($geometry->getPolygons() as $polygon) {
                $length += self::geometry($polygon, $method);
            }
            return $length;
        }
        if ($geometry instanceof GeometryCollection) {
            $length = 0.0;
            foreach ($geometry->getGeometries() as $child) {
                $length += self::geometry($child, $method);
            }
            return $length;
        }
        return 0.0;
    }
}
