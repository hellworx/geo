<?php

namespace Tests\Geo\Algorithm;

use Geo\Algorithm\Distance;
use Geo\Exception\ConvergenceException;
use Geo\Exception\GeoException;
use Geo\Exception\InvalidArgumentException;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use PHPUnit\Framework\TestCase;

final class DistanceTest extends TestCase
{
    public function testHaversineOneDegreeOfLatitude(): void
    {
        $distance = Distance::haversine(new Position(0.0, 0.0), new Position(0.0, 1.0));

        $this->assertEqualsWithDelta(111195.0, $distance, 1.0);
    }

    public function testHaversineSamePointIsZero(): void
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

    public function testVincentySamePointIsZero(): void
    {
        $this->assertSame(0.0, Distance::vincenty(new Position(19.0, 50.0), new Position(19.0, 50.0)));
    }

    public function testVincentyNearAntipodalPointsDoNotConverge(): void
    {
        $this->expectException(ConvergenceException::class);
        Distance::vincenty(new Position(0.0, 0.0), new Position(179.999999, 0.000001));
    }

    public function testUnknownMethodIsRejected(): void
    {
        $this->expectException(GeoException::class);
        Distance::between(new Position(0.0, 0.0), new Position(1.0, 1.0), 'flat');
    }

    /**
     * @dataProvider invalidRadii
     */
    public function testRejectsInvalidHaversineRadius(float $radius): void
    {
        $this->expectException(InvalidArgumentException::class);
        Distance::haversine(new Position(0.0, 0.0), new Position(1.0, 1.0), $radius);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function invalidRadii(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-6371008.8];
        yield 'nan' => [NAN];
        yield 'infinity' => [INF];
        yield 'negative infinity' => [-INF];
    }

    /**
     * @dataProvider invalidIterationCounts
     */
    public function testRejectsInvalidVincentyIterationCount(int $maxIterations): void
    {
        $this->expectException(InvalidArgumentException::class);
        Distance::vincenty(new Position(0.0, 0.0), new Position(1.0, 1.0), $maxIterations);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidIterationCounts(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    /**
     * @dataProvider invalidTolerances
     */
    public function testRejectsInvalidVincentyTolerance(float $tolerance): void
    {
        $this->expectException(InvalidArgumentException::class);
        Distance::vincenty(new Position(0.0, 0.0), new Position(1.0, 1.0), 200, $tolerance);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function invalidTolerances(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-1e-12];
        yield 'nan' => [NAN];
        yield 'infinity' => [INF];
    }

    public function testLineStringLength(): void
    {
        $line = new LineString([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(2.0, 0.0),
        ]);

        $expected = 2 * Distance::haversine(new Position(0.0, 0.0), new Position(1.0, 0.0));
        $this->assertEqualsWithDelta($expected, Distance::lineString($line), 0.001);
    }

    public function testRouteLengthIsTheSumOfItsLegs(): void
    {
        $route = new Route([
            new RoutePoint(new Position(0.0, 0.0)),
            new RoutePoint(new Position(1.0, 0.0)),
            new RoutePoint(new Position(2.0, 0.0)),
        ]);

        $expected = Distance::between(new Position(0.0, 0.0), new Position(1.0, 0.0))
            + Distance::between(new Position(1.0, 0.0), new Position(2.0, 0.0));

        $this->assertEqualsWithDelta($expected, Distance::route($route), 0.001);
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

    public function testDocumentAddsGenericGeometryAndGpsFeaturesWithoutDoubleCounting(): void
    {
        $genericLine = new LineString([
            new Position(20.0, 20.0),
            new Position(20.001, 20.0),
        ]);
        $track = new Track([
            new TrackSegment([
                new TrackPoint(new Position(0.0, 0.0)),
                new TrackPoint(new Position(0.001, 0.0)),
            ]),
            new TrackSegment([
                new TrackPoint(new Position(10.0, 10.0)),
                new TrackPoint(new Position(10.001, 10.0)),
            ]),
        ]);
        $bareLine = new LineString([
            new Position(-20.0, -20.0),
            new Position(-20.001, -20.0),
        ]);

        $document = new Document();
        $document->addFeature(new Feature($genericLine));
        $document->addFeature($track);

        $expected = Distance::lineString($genericLine) + Distance::track($track);

        $this->assertEqualsWithDelta($expected, Distance::document($document), 1e-9);
        $this->assertGreaterThan(Distance::track($track), Distance::document($document));

        $bare = new Document();
        $bare->setGeometry($bareLine);
        $this->assertSame([], $bare->getFeatures());
        $this->assertEqualsWithDelta(Distance::lineString($bareLine), Distance::document($bare), 1e-9);
    }

    public function testDocumentIncludesRouteLengthOnce(): void
    {
        $route = new Route([
            new RoutePoint(new Position(0.0, 0.0)),
            new RoutePoint(new Position(0.001, 0.0)),
        ]);

        $document = new Document();
        $document->addFeature($route);

        $this->assertEqualsWithDelta(Distance::route($route), Distance::document($document), 1e-9);
    }

    public function testGeometryLengthIgnoresPointsAndMeasuresCollections(): void
    {
        $line = new LineString([
            new Position(0.0, 0.0),
            new Position(0.001, 0.0),
        ]);
        $collection = new \Geo\Model\Geometry\GeometryCollection([
            new \Geo\Model\Geometry\Point(new Position(5.0, 5.0)),
            $line,
        ]);

        $this->assertSame(0.0, Distance::geometry(new \Geo\Model\Geometry\Point(new Position(5.0, 5.0))));
        $this->assertEqualsWithDelta(Distance::lineString($line), Distance::geometry($collection), 1e-9);
    }
}
