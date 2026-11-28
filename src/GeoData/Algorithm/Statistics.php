<?php

namespace GeoData\Algorithm;

use GeoData\Model\Bounds;
use GeoData\Model\Container;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\Geometry;
use GeoData\Model\Geometry\GeometryCollection;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\MultiLineString;
use GeoData\Model\Geometry\MultiPoint;
use GeoData\Model\Geometry\MultiPolygon;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Polygon;
use GeoData\Model\Geometry\Position;
use GeoData\Model\GPS\Point as GpsPoint;

/**
 * Computes document statistics. Track and route lengths never bridge separate
 * track segments or route gaps.
 */
final class Statistics
{
    public static function analyze(Document $document, string $method = 'haversine'): StatisticsResult
    {
        $featureCount = 0;
        $waypointCount = count($document->getWaypoints());
        $routeCount = count($document->getRoutes());
        $trackCount = count($document->getTracks());

        $pointCount = $waypointCount;
        $segmentCount = 0;
        $length = 0.0;
        $routeLengths = [];
        $trackLengths = [];
        $segmentLengths = [];

        /** @var list<Position> $positions */
        $positions = [];
        foreach ($document->getWaypoints() as $waypoint) {
            $positions[] = $waypoint->getPosition();
        }

        $elevation = self::elevationAccumulator();
        $timeStats = self::timeAccumulator();

        // Waypoints are isolated points: they contribute time and elevation but
        // never a distance or moving interval.
        foreach ($document->getWaypoints() as $waypoint) {
            $elevation['previous'] = null;
            self::addTimeAndElevation($waypoint, $elevation, $timeStats);
        }

        foreach ($document->getRoutes() as $route) {
            $routeLength = self::accumulateSequence(
                $route->getPoints(),
                $method,
                $elevation,
                $timeStats,
                $positions
            );
            $routeLengths[] = $routeLength;
            $length += $routeLength;
            $pointCount += count($route->getPoints());
        }

        foreach ($document->getTracks() as $track) {
            $trackLength = 0.0;
            $trackSegments = [];
            foreach ($track->getSegments() as $segment) {
                $segmentCount++;
                $segmentLength = self::accumulateSequence(
                    $segment->getPoints(),
                    $method,
                    $elevation,
                    $timeStats,
                    $positions
                );
                $trackSegments[] = $segmentLength;
                $trackLength += $segmentLength;
                $pointCount += count($segment->getPoints());
            }
            $trackLengths[] = $trackLength;
            $segmentLengths[] = $trackSegments;
            $length += $trackLength;
        }

        if ($document->getGeometry() !== null) {
            self::addGeometry($document->getGeometry(), $method, $positions, $length);
        }

        foreach ($document->getFeatures() as $feature) {
            $featureCount++;
            self::addFeature($feature, $method, $positions, $length);
        }

        foreach ($document->getContainers() as $container) {
            self::addContainer($container, $method, $positions, $length, $featureCount);
        }

        $bounds = self::bounds($positions);
        $elapsed = 0.0;
        if ($timeStats['start'] !== null && $timeStats['end'] !== null) {
            $elapsed = (float) ($timeStats['end']->getTimestamp() - $timeStats['start']->getTimestamp());
            $elapsed += ($timeStats['end']->format('u') - $timeStats['start']->format('u')) / 1_000_000;
        }
        $movingSeconds = self::movingSeconds($timeStats['intervals']);

        return new StatisticsResult(
            $featureCount,
            $waypointCount,
            $routeCount,
            $trackCount,
            $segmentCount,
            $pointCount,
            $length,
            $trackLengths,
            $segmentLengths,
            $routeLengths,
            $bounds,
            $timeStats['start'],
            $timeStats['end'],
            $elapsed,
            $movingSeconds,
            $elevation['min'],
            $elevation['max'],
            $elevation['gain'],
            $elevation['loss'],
            $timeStats['maxSpeed'] ?? ($timeStats['timed'] ? 0.0 : null),
            $timeStats['timed']
                ? ($timeStats['movingIntervalSeconds'] > 0
                    ? $timeStats['timedDistance'] / $timeStats['movingIntervalSeconds']
                    : 0.0)
                : null
        );
    }

    /**
     * @param list<GpsPoint> $points
     * @param array{min: float|null, max: float|null, gain: float, loss: float, previous: float|null} $elevation
     * @param array{start: \DateTimeImmutable|null, end: \DateTimeImmutable|null, timed: bool, intervals: array<int, array{float, float}>, timedDistance: float, movingIntervalSeconds: float, maxSpeed: float|null} $timeStats
     * @param list<Position> $positions
     */
    private static function accumulateSequence(
        array $points,
        string $method,
        array &$elevation,
        array &$timeStats,
        array &$positions
    ): float {
        $sequencePositions = [];
        $previous = null;
        $previousTime = null;
        $elevation['previous'] = null;

        foreach ($points as $point) {
            $position = $point->getPosition();
            $sequencePositions[] = $position;
            $positions[] = $position;
            self::addTimeAndElevation($point, $elevation, $timeStats);

            $time = $point->getTime();
            if ($previous !== null && $time !== null && $previousTime !== null) {
                $deltaSeconds = (float) ($time->getTimestamp() - $previousTime->getTimestamp());
                $deltaSeconds += ($time->format('u') - $previousTime->format('u')) / 1_000_000;
                if ($deltaSeconds > 0) {
                    $timeStats['timed'] = true;
                    $stepDistance = Distance::between($previous, $position, $method);
                    if ($stepDistance > 0) {
                        $timeStats['timedDistance'] += $stepDistance;
                        $timeStats['movingIntervalSeconds'] += $deltaSeconds;
                        $startSeconds = (float) $previousTime->getTimestamp() + (int) $previousTime->format('u') / 1_000_000;
                        $endSeconds = (float) $time->getTimestamp() + (int) $time->format('u') / 1_000_000;
                        $timeStats['intervals'][] = [$startSeconds, $endSeconds];
                        $speed = $stepDistance / $deltaSeconds;
                        $timeStats['maxSpeed'] = $timeStats['maxSpeed'] === null
                            ? $speed
                            : max($timeStats['maxSpeed'], $speed);
                    } elseif ($timeStats['maxSpeed'] === null) {
                        $timeStats['maxSpeed'] = 0.0;
                    }
                }
            }

            $previous = $position;
            $previousTime = $time;
        }

        return Distance::positions($sequencePositions, $method);
    }

    /**
     * @param array{min: float|null, max: float|null, gain: float, loss: float, previous: float|null} $elevation
     * @param array{start: \DateTimeImmutable|null, end: \DateTimeImmutable|null, timed: bool, intervals: array<int, array{float, float}>, timedDistance: float, movingIntervalSeconds: float, maxSpeed: float|null} $timeStats
     */
    private static function addTimeAndElevation(GpsPoint $point, array &$elevation, array &$timeStats): void
    {
        $elevation = self::addElevation($elevation, $point->getPosition()->getAltitude());

        $time = $point->getTime();
        if ($time === null) {
            return;
        }
        if ($timeStats['start'] === null || $time < $timeStats['start']) {
            $timeStats['start'] = $time;
        }
        if ($timeStats['end'] === null || $time > $timeStats['end']) {
            $timeStats['end'] = $time;
        }
    }

    /**
     * @param list<Position> $positions
     */
    private static function addFeature(Feature $feature, string $method, array &$positions, float &$length): void
    {
        $geometry = $feature->getGeometry();
        if ($geometry !== null) {
            self::addGeometry($geometry, $method, $positions, $length);
        }
    }

    /**
     * @param list<Position> $positions
     */
    private static function addContainer(
        Container $container,
        string $method,
        array &$positions,
        float &$length,
        int &$featureCount
    ): void {
        foreach ($container->getFeatures() as $feature) {
            $featureCount++;
            self::addFeature($feature, $method, $positions, $length);
        }
        foreach ($container->getContainers() as $child) {
            self::addContainer($child, $method, $positions, $length, $featureCount);
        }
    }

    /**
     * @param list<Position> $positions
     */
    private static function addGeometry(Geometry $geometry, string $method, array &$positions, float &$length): void
    {
        $positions = array_merge($positions, self::geometryPositions($geometry));
        $length += self::geometryLength($geometry, $method);
    }

    /**
     * @return array{min: float|null, max: float|null, gain: float, loss: float, previous: float|null}
     */
    private static function elevationAccumulator(): array
    {
        return ['min' => null, 'max' => null, 'gain' => 0.0, 'loss' => 0.0, 'previous' => null];
    }

    /**
     * @return array{start: \DateTimeImmutable|null, end: \DateTimeImmutable|null, timed: bool, intervals: array<int, array{float, float}>, timedDistance: float, movingIntervalSeconds: float, maxSpeed: float|null}
     */
    private static function timeAccumulator(): array
    {
        return [
            'start' => null,
            'end' => null,
            'timed' => false,
            'intervals' => [],
            'timedDistance' => 0.0,
            'movingIntervalSeconds' => 0.0,
            'maxSpeed' => null,
        ];
    }

    /**
     * @param array<int, array{float, float}> $intervals
     */
    private static function movingSeconds(array $intervals): float
    {
        if ($intervals === []) {
            return 0.0;
        }
        sort($intervals);

        $total = 0.0;
        $start = $intervals[0][0];
        $end = $intervals[0][1];
        foreach (array_slice($intervals, 1) as [$intervalStart, $intervalEnd]) {
            if ($intervalStart <= $end) {
                $end = max($end, $intervalEnd);
                continue;
            }
            $total += $end - $start;
            $start = $intervalStart;
            $end = $intervalEnd;
        }
        $total += $end - $start;

        return $total;
    }

    /**
     * @param array{min: float|null, max: float|null, gain: float, loss: float, previous: float|null} $accumulator
     * @return array{min: float|null, max: float|null, gain: float, loss: float, previous: float|null}
     */
    private static function addElevation(array $accumulator, ?float $elevation): array
    {
        if ($elevation === null) {
            return $accumulator;
        }
        if ($accumulator['min'] === null || $elevation < $accumulator['min']) {
            $accumulator['min'] = $elevation;
        }
        if ($accumulator['max'] === null || $elevation > $accumulator['max']) {
            $accumulator['max'] = $elevation;
        }
        $previous = $accumulator['previous'];
        if ($previous !== null) {
            $delta = $elevation - $previous;
            if ($delta > 0) {
                $accumulator['gain'] += $delta;
            } elseif ($delta < 0) {
                $accumulator['loss'] += -$delta;
            }
        }
        $accumulator['previous'] = $elevation;
        return $accumulator;
    }

    /**
     * @param list<Position> $positions
     */
    private static function bounds(array $positions): ?Bounds
    {
        if ($positions === []) {
            return null;
        }

        $minLat = $maxLat = $positions[0]->getLatitude();
        $longitudes = [];
        foreach ($positions as $position) {
            $minLat = min($minLat, $position->getLatitude());
            $maxLat = max($maxLat, $position->getLatitude());
            $longitudes[] = $position->getLongitude();
        }

        $longitudes = array_values(array_unique($longitudes));
        sort($longitudes, SORT_NUMERIC);
        if (count($longitudes) === 1) {
            return new Bounds($minLat, $longitudes[0], $maxLat, $longitudes[0]);
        }

        $largestGap = -1.0;
        $gapIndex = 0;
        $count = count($longitudes);
        for ($i = 0; $i < $count; $i++) {
            $next = $i + 1 < $count ? $longitudes[$i + 1] : $longitudes[0] + 360.0;
            $gap = $next - $longitudes[$i];
            if ($gap > $largestGap) {
                $largestGap = $gap;
                $gapIndex = $i;
            }
        }

        $west = $longitudes[($gapIndex + 1) % $count];
        $east = $longitudes[$gapIndex];

        return new Bounds($minLat, $west, $maxLat, $east);
    }

    /**
     * @return list<Position>
     */
    private static function geometryPositions(Geometry $geometry): array
    {
        if ($geometry instanceof Point) {
            return [$geometry->getPosition()];
        }
        if ($geometry instanceof MultiPoint || $geometry instanceof LineString) {
            return $geometry->getPositions();
        }
        if ($geometry instanceof MultiLineString) {
            $positions = [];
            foreach ($geometry->getLineStrings() as $line) {
                $positions = array_merge($positions, $line->getPositions());
            }
            return $positions;
        }
        if ($geometry instanceof Polygon) {
            $positions = [];
            foreach ($geometry->getRings() as $ring) {
                $positions = array_merge($positions, $ring->getPositions());
            }
            return $positions;
        }
        if ($geometry instanceof MultiPolygon) {
            $positions = [];
            foreach ($geometry->getPolygons() as $polygon) {
                $positions = array_merge($positions, self::geometryPositions($polygon));
            }
            return $positions;
        }
        if ($geometry instanceof GeometryCollection) {
            $positions = [];
            foreach ($geometry->getGeometries() as $child) {
                $positions = array_merge($positions, self::geometryPositions($child));
            }
            return $positions;
        }
        return [];
    }

    private static function geometryLength(Geometry $geometry, string $method): float
    {
        if ($geometry instanceof LineString) {
            return Distance::lineString($geometry, $method);
        }
        if ($geometry instanceof MultiLineString) {
            $length = 0.0;
            foreach ($geometry->getLineStrings() as $line) {
                $length += Distance::lineString($line, $method);
            }
            return $length;
        }
        if ($geometry instanceof Polygon) {
            $length = 0.0;
            foreach ($geometry->getRings() as $ring) {
                $length += Distance::lineString($ring, $method);
            }
            return $length;
        }
        if ($geometry instanceof MultiPolygon) {
            $length = 0.0;
            foreach ($geometry->getPolygons() as $polygon) {
                $length += self::geometryLength($polygon, $method);
            }
            return $length;
        }
        if ($geometry instanceof GeometryCollection) {
            $length = 0.0;
            foreach ($geometry->getGeometries() as $child) {
                $length += self::geometryLength($child, $method);
            }
            return $length;
        }
        return 0.0;
    }
}
