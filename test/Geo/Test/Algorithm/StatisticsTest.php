<?php

namespace Tests\Geo\Algorithm;

use Geo\Algorithm\Distance;
use Geo\Algorithm\Statistics;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use PHPUnit\Framework\TestCase;

final class StatisticsTest extends TestCase
{
    public function testEmptyDocument(): void
    {
        $result = Statistics::analyze(new Document());

        $this->assertSame(0, $result->getFeatureCount());
        $this->assertSame(0, $result->getWaypointCount());
        $this->assertSame(0, $result->getRouteCount());
        $this->assertSame(0, $result->getTrackCount());
        $this->assertSame(0, $result->getSegmentCount());
        $this->assertSame(0, $result->getPointCount());
        $this->assertSame(0.0, $result->getLength());
        $this->assertSame([], $result->getTrackLengths());
        $this->assertSame([], $result->getSegmentLengths());
        $this->assertSame([], $result->getRouteLengths());
        $this->assertNull($result->getBounds());
        $this->assertNull($result->getStartTime());
        $this->assertNull($result->getEndTime());
        $this->assertSame(0.0, $result->getElapsedSeconds());
        $this->assertSame(0.0, $result->getMovingSeconds());
        $this->assertNull($result->getMinElevation());
        $this->assertNull($result->getMaxElevation());
        $this->assertSame(0.0, $result->getElevationGain());
        $this->assertSame(0.0, $result->getElevationLoss());
        $this->assertNull($result->getMaxSpeed());
        $this->assertNull($result->getAverageSpeed());
    }

    public function testMixedDocumentStatistics(): void
    {
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');

        $waypoint = new Waypoint(new Position(0.0, 0.0, 100.0));
        $waypoint->setTime($start);

        $route = new Route([
            $this->routePoint(0.001, 0.0, 200.0, $start->modify('+60 seconds')),
            $this->routePoint(0.002, 0.0, 190.0, $start->modify('+120 seconds')),
        ]);

        $firstSegment = new TrackSegment([
            $this->trackPoint(0.0, 0.0, 300.0, $start->modify('+300 seconds')),
            $this->trackPoint(0.001, 0.0, 320.0, $start->modify('+360 seconds')),
            $this->trackPoint(0.002, 0.0, 300.0, $start->modify('+420 seconds')),
        ]);
        $secondSegment = new TrackSegment([
            $this->trackPoint(10.0, 10.0, 500.0, $start->modify('+900 seconds')),
            $this->trackPoint(10.001, 10.0, 480.0, $start->modify('+960 seconds')),
        ]);
        $track = new Track([$firstSegment, $secondSegment]);

        $line = new LineString([
            new Position(20.0, 20.0),
            new Position(21.0, 20.0),
        ]);

        $document = new Document();
        $document->addFeature($waypoint);
        $document->addFeature($route);
        $document->addFeature($track);
        $document->addFeature(new Feature($line));

        $result = Statistics::analyze($document);

        $this->assertSame(4, $result->getFeatureCount());
        $this->assertSame(1, $result->getWaypointCount());
        $this->assertSame(1, $result->getRouteCount());
        $this->assertSame(1, $result->getTrackCount());
        $this->assertSame(2, $result->getSegmentCount());
        $this->assertSame(8, $result->getPointCount());

        $trackLength = Distance::track($track);
        $expectedLength = Distance::route($route) + $trackLength + Distance::lineString($line);
        $this->assertEqualsWithDelta($expectedLength, $result->getLength(), 1e-9);

        $this->assertCount(1, $result->getRouteLengths());
        $this->assertEqualsWithDelta(Distance::route($route), $result->getRouteLengths()[0], 1e-9);
        $this->assertCount(1, $result->getTrackLengths());
        $this->assertEqualsWithDelta($trackLength, $result->getTrackLengths()[0], 1e-9);
        $this->assertCount(1, $result->getSegmentLengths());
        $this->assertCount(2, $result->getSegmentLengths()[0]);
        $this->assertEqualsWithDelta(
            $result->getSegmentLengths()[0][0] + $result->getSegmentLengths()[0][1],
            $result->getTrackLengths()[0],
            1e-9
        );

        // The 10-degree gap between the track segments must never be measured.
        $this->assertLessThan(1000.0, $trackLength);
        $this->assertLessThan(1000.0, $result->getSegmentLengths()[0][0]);
        $this->assertLessThan(1000.0, $result->getSegmentLengths()[0][1]);

        // Elevation deltas restart at each route, segment and waypoint.
        $this->assertSame(100.0, $result->getMinElevation());
        $this->assertSame(500.0, $result->getMaxElevation());
        $this->assertSame(20.0, $result->getElevationGain());
        $this->assertSame(50.0, $result->getElevationLoss());

        $this->assertSame($start, $result->getStartTime());
        $this->assertEquals($start->modify('+960 seconds'), $result->getEndTime());
        $this->assertSame(960.0, $result->getElapsedSeconds());
        $this->assertSame(240.0, $result->getMovingSeconds());
        $this->assertSame(720.0, $result->getStoppedSeconds());

        $this->assertNotNull($result->getMaxSpeed());
        $this->assertNotNull($result->getAverageSpeed());
        $this->assertGreaterThan(0.0, $result->getAverageSpeed());
        $this->assertLessThanOrEqual($result->getMaxSpeed(), $result->getAverageSpeed());

        $bounds = $result->getBounds();
        $this->assertNotNull($bounds);
        $this->assertSame(0.0, $bounds->getMinLatitude());
        $this->assertSame(20.0, $bounds->getMaxLatitude());
        $this->assertSame(0.0, $bounds->getMinLongitude());
        $this->assertSame(21.0, $bounds->getMaxLongitude());
    }

    public function testWaypointContributesTimeAndElevationButNoDistance(): void
    {
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');
        $waypoint = new Waypoint(new Position(1.0, 2.0, 25.0));
        $waypoint->setTime($start);

        $document = new Document();
        $document->addFeature($waypoint);

        $result = Statistics::analyze($document);

        $this->assertSame(1, $result->getFeatureCount());
        $this->assertSame(1, $result->getWaypointCount());
        $this->assertSame(1, $result->getPointCount());
        $this->assertSame(0.0, $result->getLength());
        $this->assertSame(0.0, $result->getElapsedSeconds());
        $this->assertSame(0.0, $result->getMovingSeconds());
        $this->assertNull($result->getAverageSpeed());
        $this->assertSame(25.0, $result->getMinElevation());
        $this->assertSame(25.0, $result->getMaxElevation());
        $this->assertNotNull($result->getBounds());
    }

    public function testBareGeometryContributesPositionsAndLengthButNotFeatures(): void
    {
        $document = new Document();
        $document->setGeometry(new LineString([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
        ]));

        $result = Statistics::analyze($document);

        $this->assertSame(0, $result->getFeatureCount());
        $this->assertGreaterThan(0.0, $result->getLength());
        $this->assertNotNull($result->getBounds());
        $this->assertSame(0.0, $result->getBounds()?->getMinLatitude());
    }

    public function testGenericFeatureCoordTimesDoNotProduceTimeStatistics(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(0.0, 0.0), new Position(0.0, 0.001)]),
            (object) ['coordTimes' => ['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z']]
        ));

        $result = Statistics::analyze($document);

        $this->assertGreaterThan(0.0, $result->getLength());
        $this->assertSame(0, $result->getPointCount());
        $this->assertNull($result->getStartTime());
        $this->assertNull($result->getEndTime());
        $this->assertSame(0.0, $result->getMovingSeconds());
        $this->assertNull($result->getMaxSpeed());
        $this->assertNull($result->getAverageSpeed());
    }

    public function testBoundsUseTheMinimalAntimeridianInterval(): void
    {
        $document = new Document();
        $document->addFeature(new Waypoint(new Position(179.9, 0.0)));
        $document->addFeature(new Waypoint(new Position(-179.9, 1.0)));

        $bounds = Statistics::analyze($document)->getBounds();

        $this->assertNotNull($bounds);
        $this->assertSame(179.9, $bounds->getMinLongitude());
        $this->assertSame(-179.9, $bounds->getMaxLongitude());
    }

    public function testStationaryTimedSequenceReportsZeroSpeed(): void
    {
        $start = new \DateTimeImmutable('2026-01-01T10:00:00Z');
        $segment = new TrackSegment();
        foreach ([0, 60, 120] as $offset) {
            $segment->addPoint($this->trackPoint(1.0, 2.0, 5.0, $start->modify('+' . $offset . ' seconds')));
        }

        $document = new Document();
        $document->addFeature(new Track([$segment]));

        $result = Statistics::analyze($document);

        $this->assertSame(120.0, $result->getElapsedSeconds());
        $this->assertSame(0.0, $result->getMovingSeconds());
        $this->assertSame(0.0, $result->getMaxSpeed());
        $this->assertSame(0.0, $result->getAverageSpeed());
    }

    private function routePoint(float $longitude, float $latitude, float $elevation, \DateTimeImmutable $time): RoutePoint
    {
        $point = new RoutePoint(new Position($longitude, $latitude, $elevation));
        $point->setTime($time);
        return $point;
    }

    private function trackPoint(float $longitude, float $latitude, float $elevation, \DateTimeImmutable $time): TrackPoint
    {
        $point = new TrackPoint(new Position($longitude, $latitude, $elevation));
        $point->setTime($time);
        return $point;
    }
}
