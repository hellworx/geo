<?php

namespace Tests\GeoData\Algorithm;

use GeoData\Algorithm\Statistics;
use GeoData\Model\Container;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Position;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\RoutePoint;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;
use PHPUnit\Framework\TestCase;

class StatisticsTest extends TestCase
{
    public function testEmptyDocument(): void
    {
        $result = Statistics::analyze(new Document());

        $this->assertSame(0, $result->getPointCount());
        $this->assertSame(0, $result->getSegmentCount());
        $this->assertSame(0.0, $result->getLength());
        $this->assertNull($result->getBounds());
        $this->assertNull($result->getStartTime());
        $this->assertNull($result->getAverageSpeed());
    }

    public function testTrackStatistics(): void
    {
        $document = new Document();

        $first = new TrackSegment();
        $second = new TrackSegment();
        $track = new Track([$first, $second]);
        $document->addTrack($track);

        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');

        $first->addPoint($this->point(0.0, 0.0, 0.0, $start));
        $first->addPoint($this->point(0.001, 0.0, 10.0, $start->modify('+60 seconds')));
        $first->addPoint($this->point(0.002, 0.0, 5.0, $start->modify('+120 seconds')));

        // A gap: a new segment must not add a bridged distance to the length.
        $second->addPoint($this->point(10.0, 10.0, 100.0, $start->modify('+600 seconds')));
        $second->addPoint($this->point(10.001, 10.0, 110.0, $start->modify('+660 seconds')));

        $result = Statistics::analyze($document);

        $this->assertSame(1, $result->getTrackCount());
        $this->assertSame(2, $result->getSegmentCount());
        $this->assertSame(5, $result->getPointCount());
        $this->assertGreaterThan(0.0, $result->getLength());
        $this->assertCount(1, $result->getTrackLengths());
        $this->assertCount(1, $result->getSegmentLengths());
        $this->assertCount(2, $result->getSegmentLengths()[0]);
        $this->assertLessThan($result->getLength(), $result->getSegmentLengths()[0][0]);
        $this->assertSame(660.0, $result->getElapsedSeconds());
        $this->assertSame(180.0, $result->getMovingSeconds());
        $this->assertSame(480.0, $result->getStoppedSeconds());
        $this->assertSame(0.0, $result->getMinElevation());
        $this->assertSame(110.0, $result->getMaxElevation());
        $this->assertSame(20.0, $result->getElevationGain());
        $this->assertSame(5.0, $result->getElevationLoss());
        $this->assertNotNull($result->getMaxSpeed());
        $this->assertNotNull($result->getAverageSpeed());
        $this->assertNotNull($result->getBounds());
        $this->assertSame(0.0, $result->getBounds()?->getMinLatitude());
        $this->assertSame(10.0, $result->getBounds()?->getMaxLatitude());
    }

    public function testCountsFeaturesAndWaypoints(): void
    {
        $document = new Document();
        $document->addWaypoint(new Waypoint(new Position(1.0, 2.0)));
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0))));

        $result = Statistics::analyze($document);

        $this->assertSame(1, $result->getWaypointCount());
        $this->assertSame(1, $result->getFeatureCount());
        $this->assertSame(1, $result->getPointCount());
        $this->assertNotNull($result->getBounds());
    }

    public function testFeatureLineStringLengthIsIncluded(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new LineString([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
        ])));

        $result = Statistics::analyze($document);

        $this->assertGreaterThan(0.0, $result->getLength());
        $this->assertSame(1, $result->getFeatureCount());
    }

    public function testIncludesRootGeometry(): void
    {
        $document = new Document();
        $document->setGeometry(new LineString([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
        ]));

        $result = Statistics::analyze($document);

        $this->assertGreaterThan(0.0, $result->getLength());
        $this->assertNotNull($result->getBounds());
        $this->assertSame(0.0, $result->getBounds()?->getMinLatitude());
    }

    public function testIncludesWaypointAndRouteTimeAndElevation(): void
    {
        $document = new Document();
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');

        $waypoint = new Waypoint(new Position(0.0, 0.0, 100.0));
        $waypoint->setTime($start);
        $document->addWaypoint($waypoint);

        $route = new Route([
            new RoutePoint(new Position(0.001, 0.0, 150.0)),
            new RoutePoint(new Position(0.002, 0.0, 200.0)),
        ]);
        $route->getPoints()[0]->setTime($start->modify('+60 seconds'));
        $route->getPoints()[1]->setTime($start->modify('+120 seconds'));
        $document->addRoute($route);

        $result = Statistics::analyze($document);

        $this->assertSame(100.0, $result->getMinElevation());
        $this->assertSame(200.0, $result->getMaxElevation());
        $this->assertSame(50.0, $result->getElevationGain());
        $this->assertSame(120.0, $result->getElapsedSeconds());
        $this->assertSame(60.0, $result->getMovingSeconds());
        $this->assertCount(1, $result->getRouteLengths());
        $this->assertGreaterThan(0.0, $result->getRouteLengths()[0]);
    }

    public function testIncludesContainerFeatures(): void
    {
        $container = new Container();
        $container->addFeature(new Feature(new LineString([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
        ])));

        $document = new Document();
        $document->addContainer($container);

        $result = Statistics::analyze($document);

        $this->assertSame(1, $result->getFeatureCount());
        $this->assertGreaterThan(0.0, $result->getLength());
    }

    public function testBoundsUseMinimalAntimeridianInterval(): void
    {
        $document = new Document();
        $document->addWaypoint(new Waypoint(new Position(179.9, 0.0)));
        $document->addWaypoint(new Waypoint(new Position(-179.9, 1.0)));

        $result = Statistics::analyze($document);
        $bounds = $result->getBounds();

        $this->assertNotNull($bounds);
        $this->assertSame(179.9, $bounds->getMinLongitude());
        $this->assertSame(-179.9, $bounds->getMaxLongitude());
    }

    public function testSegmentLengthsSumToTrackLength(): void
    {
        $first = new TrackSegment([
            new TrackPoint(new Position(0.0, 0.0)),
            new TrackPoint(new Position(0.001, 0.0)),
        ]);
        $second = new TrackSegment([
            new TrackPoint(new Position(10.0, 10.0)),
            new TrackPoint(new Position(10.001, 10.0)),
        ]);
        $document = new Document();
        $document->addTrack(new Track([$first, $second]));

        $result = Statistics::analyze($document);
        $segments = $result->getSegmentLengths()[0];

        $this->assertSame($segments[0] + $segments[1], $result->getTrackLengths()[0]);
        $this->assertSame($segments[0] + $segments[1], $result->getLength());
    }

    public function testNonMonotonicTimesDoNotExceedElapsed(): void
    {
        $segment = new TrackSegment();
        $track = new Track([$segment]);
        $document = new Document();
        $document->addTrack($track);
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');

        foreach ([0, 100, 50, 60] as $offset) {
            $segment->addPoint($this->point($offset / 100000, 0.0, 1.0, $start->modify('+' . $offset . ' seconds')));
        }

        $result = Statistics::analyze($document);

        $this->assertSame(100.0, $result->getElapsedSeconds());
        $this->assertSame(100.0, $result->getMovingSeconds());
        $this->assertGreaterThanOrEqual(0.0, $result->getStoppedSeconds());
    }

    public function testAverageSpeedDoesNotExceedMaximumAcrossSimultaneousTracks(): void
    {
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');
        $document = new Document();

        foreach ([1.0, 2.0] as $latitude) {
            $segment = new TrackSegment();
            $segment->addPoint($this->point(0.0, $latitude, 0.0, $start));
            $segment->addPoint($this->point(0.001, $latitude, 0.0, $start->modify('+60 seconds')));
            $document->addTrack(new Track([$segment]));
        }

        $result = Statistics::analyze($document);

        $this->assertNotNull($result->getMaxSpeed());
        $this->assertLessThanOrEqual($result->getMaxSpeed(), $result->getAverageSpeed());
    }

    public function testStationaryTimedSequenceReportsZeroSpeed(): void
    {
        $segment = new TrackSegment();
        $track = new Track([$segment]);
        $document = new Document();
        $document->addTrack($track);
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');

        foreach ([0, 60, 120] as $offset) {
            $segment->addPoint($this->point(1.0, 2.0, 5.0, $start->modify('+' . $offset . ' seconds')));
        }

        $result = Statistics::analyze($document);

        $this->assertSame(120.0, $result->getElapsedSeconds());
        $this->assertSame(0.0, $result->getMovingSeconds());
        $this->assertSame(0.0, $result->getMaxSpeed());
        $this->assertSame(0.0, $result->getAverageSpeed());
    }

    private function point(float $longitude, float $latitude, float $elevation, \DateTimeImmutable $time): TrackPoint
    {
        $point = new TrackPoint(new Position($longitude, $latitude, $elevation));
        $point->setTime($time);
        return $point;
    }
}
