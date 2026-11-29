<?php

namespace Geo\Algorithm;

use Geo\Model\Document;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Point as GpsPoint;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Metadata\Bounds;

/**
 * Computes document statistics. Track and route lengths never bridge separate
 * track segments or route gaps.
 */
final class Statistics
{
    public static function analyze(Document $document, string $method = 'haversine'): StatisticsResult
    {
        $featureCount = 0;
        $waypointCount = 0;
        $routeCount = 0;
        $trackCount = 0;
        $segmentCount = 0;
        $pointCount = 0;
        $length = 0.0;
        /** @var list<float> $routeLengths */
        $routeLengths = [];
        /** @var list<float> $trackLengths */
        $trackLengths = [];
        /** @var list<list<float>> $segmentLengths */
        $segmentLengths = [];

        /** @var list<Position> $positions */
        $positions = [];

        $elevation = self::elevationAccumulator();
        $timeStats = self::timeAccumulator();

        foreach ($document->getFeatures() as $feature) {
            $featureCount++;

            if ($feature instanceof Waypoint) {
                $waypointCount++;
                $pointCount++;
                $positions[] = $feature->getPosition();

                // Waypoints are isolated points: they contribute time and
                // elevation but never a distance or moving interval.
                $elevation['previous'] = null;
                self::addTimeAndElevation($feature, $elevation, $timeStats);
                continue;
            }

            if ($feature instanceof Route) {
                $routeCount++;
                $routeLength = self::accumulateSequence(
                    $feature->getPoints(),
                    $method,
                    $elevation,
                    $timeStats,
                    $positions
                );
                $routeLengths[] = $routeLength;
                $length += $routeLength;
                $pointCount += count($feature->getPoints());
                continue;
            }

            if ($feature instanceof Track) {
                $trackCount++;
                $trackLength = 0.0;
                $trackSegments = [];
                foreach ($feature->getSegments() as $segment) {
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
                continue;
            }

            $geometry = $feature->getGeometry();
            if ($geometry !== null) {
                self::addGeometry($geometry, $method, $positions, $length);
            }
        }

        if ($document->getGeometry() !== null) {
            self::addGeometry($document->getGeometry(), $method, $positions, $length);
        }

        $bounds = self::bounds($positions);

        $elapsed = 0.0;
        if ($timeStats['start'] !== null && $timeStats['end'] !== null) {
            $elapsed = (float) ($timeStats['end']->getTimestamp() - $timeStats['start']->getTimestamp());
            $elapsed += (
                (int) $timeStats['end']->format('u') - (int) $timeStats['start']->format('u')
            ) / 1_000_000;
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
                $deltaSeconds += ((int) $time->format('u') - (int) $previousTime->format('u')) / 1_000_000;
                if ($deltaSeconds > 0) {
                    $timeStats['timed'] = true;
                    $stepDistance = Distance::between($previous, $position, $method);
                    if ($stepDistance > 0) {
                        $timeStats['timedDistance'] += $stepDistance;
                        $timeStats['movingIntervalSeconds'] += $deltaSeconds;
                        $startSeconds = (float) $previousTime->getTimestamp()
                            + (int) $previousTime->format('u') / 1_000_000;
                        $endSeconds = (float) $time->getTimestamp()
                            + (int) $time->format('u') / 1_000_000;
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
    private static function addGeometry(Geometry $geometry, string $method, array &$positions, float &$length): void
    {
        foreach (self::geometryPositions($geometry) as $position) {
            $positions[] = $position;
        }
        $length += Distance::geometry($geometry, $method);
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
            $position = $geometry->getPosition();
            return $position === null ? [] : [$position];
        }
        if ($geometry instanceof MultiPoint || $geometry instanceof LineString) {
            return $geometry->getPositions();
        }
        if ($geometry instanceof MultiLineString) {
            $positions = [];
            foreach ($geometry->getLineStrings() as $line) {
                foreach ($line->getPositions() as $position) {
                    $positions[] = $position;
                }
            }
            return $positions;
        }
        if ($geometry instanceof Polygon) {
            $positions = [];
            foreach ($geometry->getRings() as $ring) {
                foreach ($ring->getPositions() as $position) {
                    $positions[] = $position;
                }
            }
            return $positions;
        }
        if ($geometry instanceof MultiPolygon) {
            $positions = [];
            foreach ($geometry->getPolygons() as $polygon) {
                foreach (self::geometryPositions($polygon) as $position) {
                    $positions[] = $position;
                }
            }
            return $positions;
        }
        if ($geometry instanceof GeometryCollection) {
            $positions = [];
            foreach ($geometry->getGeometries() as $child) {
                foreach (self::geometryPositions($child) as $position) {
                    $positions[] = $position;
                }
            }
            return $positions;
        }
        return [];
    }
}
