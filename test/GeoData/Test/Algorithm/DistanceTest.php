<?php

namespace Tests\GeoData\Algorithm;

use GeoData\Exception\ConvergenceException;
use GeoData\Algorithm\Distance;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Position;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\RoutePoint;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use PHPUnit\Framework\TestCase;

class DistanceTest extends TestCase
{
    public function testHaversineOneDegreeAtEquator(): void
    {
        $distance = Distance::haversine(new Position(0.0, 0.0), new Position(1.0, 0.0));

        $this->assertEqualsWithDelta(Distance::EARTH_RADIUS * M_PI / 180, $distance, 0.001);
    }

    public function testHaversineSamePoint(): void
    {
        $this->assertSame(0.0, Distance::haversine(new Position(19.0, 50.0), new Position(19.0, 50.0)));
    }

    public function testHaversineAcrossAntimeridian(): void
    {
        $distance = Distance::haversine(new Position(179.9, 0.0), new Position(-179.9, 0.0));

        $this->assertEqualsWithDelta(0.2 * M_PI / 180 * Distance::EARTH_RADIUS, $distance, 0.01);
    }

    public function testVincentyMeridianDegree(): void
    {
        $distance = Distance::vincenty(new Position(0.0, 0.0), new Position(0.0, 1.0));

        $this->assertEqualsWithDelta(110574.4, $distance, 1.0);
    }

    public function testVincentySamePoint(): void
    {
        $this->assertSame(0.0, Distance::vincenty(new Position(19.0, 50.0), new Position(19.0, 50.0)));
    }

    public function testVincentyKeepsSubMicrometerDistance(): void
    {
        $distance = Distance::vincenty(new Position(0.0, 0.0), new Position(4e-12, 0.0));

        $this->assertGreaterThan(0.0, $distance);
        $this->assertEqualsWithDelta(4.45e-7, $distance, 1e-8);
    }

    public function testVincentyReportsNonConvergence(): void
    {
        $this->expectException(ConvergenceException::class);
        Distance::vincenty(new Position(0.0, 0.0), new Position(100.0, 20.0), 1);
    }

    public function testUnknownMethodIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Distance::between(new Position(0.0, 0.0), new Position(1.0, 1.0), 'flat');
    }

    public function testLineStringLength(): void
    {
        $line = new LineString([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(2.0, 0.0),
        ]);

        $this->assertEqualsWithDelta(2 * Distance::haversine(new Position(0.0, 0.0), new Position(1.0, 0.0)), Distance::lineString($line), 0.001);
    }

    public function testRouteLength(): void
    {
        $route = new Route([
            new RoutePoint(new Position(0.0, 0.0)),
            new RoutePoint(new Position(1.0, 0.0)),
        ]);

        $this->assertGreaterThan(0.0, Distance::route($route));
    }

    public function testTrackLengthDoesNotBridgeSegments(): void
    {
        $first = new TrackSegment([
            new TrackPoint(new Position(0.0, 0.0)),
            new TrackPoint(new Position(1.0, 0.0)),
        ]);
        $second = new TrackSegment([
            new TrackPoint(new Position(10.0, 0.0)),
            new TrackPoint(new Position(11.0, 0.0)),
        ]);
        $track = new Track([$first, $second]);

        $expected = Distance::haversine(new Position(0.0, 0.0), new Position(1.0, 0.0))
            + Distance::haversine(new Position(10.0, 0.0), new Position(11.0, 0.0));

        $this->assertEqualsWithDelta($expected, Distance::track($track), 0.001);
    }
}
