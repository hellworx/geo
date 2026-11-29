<?php

namespace Tests\Geo\Model\GPS;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\Point as GeometryPoint;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Metadata\Link;
use PHPUnit\Framework\TestCase;

final class GPSTest extends TestCase
{
    public function testWaypointMapsToAPointFeature(): void
    {
        $waypoint = new Waypoint(new Position(19.0, 50.0, 100.0));
        $waypoint->setName('Summit');
        $waypoint->setComment('cold');
        $waypoint->setDescription('the top');
        $waypoint->setSymbol('Flag');
        $waypoint->setType('peak');
        $waypoint->setTimeString('2026-01-02T03:04:05.123456789Z');
        $waypoint->addLink(new Link('https://example.com', 'details'));

        $geometry = $waypoint->getGeometry();
        $this->assertInstanceOf(GeometryPoint::class, $geometry);
        $this->assertSame($waypoint->getPosition(), $geometry->getPosition());

        $properties = $waypoint->getProperties();
        $this->assertNotNull($properties);
        $this->assertSame('Summit', $properties->name);
        $this->assertSame('cold', $properties->cmt);
        $this->assertSame('the top', $properties->desc);
        $this->assertSame('Flag', $properties->sym);
        $this->assertSame('peak', $properties->type);
        $this->assertSame('2026-01-02T03:04:05.123456789Z', $properties->time);
        $this->assertSame([['href' => 'https://example.com', 'text' => 'details']], $properties->links);
    }

    public function testEmptyWaypointStillHasAUsablePointGeometry(): void
    {
        $waypoint = new Waypoint(new Position(1.0, 2.0));

        $this->assertNull($waypoint->getProperties());
        $this->assertInstanceOf(GeometryPoint::class, $waypoint->getGeometry());
    }

    public function testRouteGeometryFollowsThePointCount(): void
    {
        $this->assertNull((new Route())->getGeometry());

        $single = new Route([new RoutePoint(new Position(1.0, 2.0))]);
        $this->assertInstanceOf(GeometryPoint::class, $single->getGeometry());

        $line = new Route([
            new RoutePoint(new Position(1.0, 2.0)),
            new RoutePoint(new Position(3.0, 4.0)),
        ]);
        $geometry = $line->getGeometry();
        $this->assertInstanceOf(LineString::class, $geometry);
        $this->assertCount(2, $geometry->getPositions());
    }

    public function testTrackKeepsSegmentsAndDerivesGeometry(): void
    {
        $first = new TrackSegment([
            new TrackPoint(new Position(1.0, 2.0)),
            new TrackPoint(new Position(3.0, 4.0)),
        ]);
        $second = new TrackSegment([
            new TrackPoint(new Position(5.0, 6.0)),
            new TrackPoint(new Position(7.0, 8.0)),
        ]);
        $track = new Track([$first, $second]);

        $this->assertCount(2, $track->getSegments());
        $this->assertSame($first, $track->getSegments()[0]);
        $this->assertNotSame($first, $track->getSegments()[1]);

        $geometry = $track->getGeometry();
        $this->assertInstanceOf(MultiLineString::class, $geometry);
        $this->assertCount(2, $geometry->getLineStrings());
    }

    public function testSingleSegmentTrackBecomesALineString(): void
    {
        $track = new Track([
            new TrackSegment([
                new TrackPoint(new Position(1.0, 2.0)),
                new TrackPoint(new Position(3.0, 4.0)),
            ]),
        ]);

        $this->assertInstanceOf(LineString::class, $track->getGeometry());
    }

    public function testOnePointSegmentForcesAGeometryCollection(): void
    {
        $singlePoint = new Track([
            new TrackSegment([new TrackPoint(new Position(1.0, 2.0))]),
        ]);
        $this->assertInstanceOf(GeometryPoint::class, $singlePoint->getGeometry());

        $mixed = new Track([
            new TrackSegment([new TrackPoint(new Position(1.0, 2.0))]),
            new TrackSegment([
                new TrackPoint(new Position(3.0, 4.0)),
                new TrackPoint(new Position(5.0, 6.0)),
            ]),
        ]);
        $geometry = $mixed->getGeometry();
        $this->assertInstanceOf(GeometryCollection::class, $geometry);
        $this->assertCount(2, $geometry->getGeometries());
        $this->assertInstanceOf(GeometryPoint::class, $geometry->getGeometries()[0]);
        $this->assertInstanceOf(LineString::class, $geometry->getGeometries()[1]);
    }

    public function testEmptyTrackHasNoGeometry(): void
    {
        $this->assertNull((new Track())->getGeometry());
        $this->assertNull((new Track([new TrackSegment()]))->getGeometry());
    }

    public function testPathPropertiesComeFromTypedFields(): void
    {
        $track = new Track();
        $track->setName('Ride');
        $track->setComment('fast');
        $track->setDescription('a ride');
        $track->setSource('watch');
        $track->setNumber(7);
        $track->setType('cycling');
        $track->addLink(new Link('https://example.com/ride'));

        $properties = $track->getProperties();
        $this->assertNotNull($properties);
        $this->assertSame('Ride', $properties->name);
        $this->assertSame('fast', $properties->cmt);
        $this->assertSame('a ride', $properties->desc);
        $this->assertSame('watch', $properties->src);
        $this->assertSame(7, $properties->number);
        $this->assertSame('cycling', $properties->type);
        $this->assertSame([['href' => 'https://example.com/ride']], $properties->links);
    }

    public function testPointRejectsInvalidGpsFields(): void
    {
        $point = new Waypoint(new Position(1.0, 2.0));
        $cases = [
            'negative magnetic variation' => [fn () => $point->setMagneticVariation(-1.0), 'Magnetic variation'],
            'magnetic variation at 360' => [fn () => $point->setMagneticVariation(360.0), 'Magnetic variation'],
            'infinite geoid height' => [fn () => $point->setGeoidHeight(INF), 'Geoid height'],
            'unknown fix' => [fn () => $point->setFix('bad'), 'GPX fix'],
            'negative satellites' => [fn () => $point->setSatellites(-1), 'Satellite count'],
            'infinite hdop' => [fn () => $point->setHdop(INF), 'HDOP'],
            'dgps station above range' => [fn () => $point->setDgpsStationId(1024), 'DGPS station id'],
        ];

        foreach ($cases as $case => [$setter, $message]) {
            try {
                $setter();
                $this->fail($case . ' must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage(), $case);
            }
        }
    }

    public function testTimeStringIsPreservedAndAlsoExposesADateTime(): void
    {
        $point = new Waypoint(new Position(1.0, 2.0));
        $point->setTimeString('2026-01-02T03:04:05.123456789Z');
        $this->assertSame('2026-01-02T03:04:05.123456789Z', $point->getTimeString());
        $this->assertSame('2026-01-02T03:04:05.123456', $point->getTime()?->format('Y-m-d\TH:i:s.u'));

        $time = new \DateTimeImmutable('2026-01-03T04:05:06Z');
        $point->setTime($time);
        $this->assertSame($time, $point->getTime());
        $this->assertNull($point->getTimeString());

        $timezoneLess = new Waypoint(new Position(1.0, 2.0));
        $timezoneLess->setTimeString('2026-01-04T05:06:07');
        $this->assertSame('2026-01-04T05:06:07', $timezoneLess->getTimeString());
        $this->assertSame('2026-01-04T05:06:07', $timezoneLess->getTime()?->format('Y-m-d\TH:i:s'));
    }

    public function testTimeStringCanBeRepeatedlyUpdatedAndCleared(): void
    {
        $point = new Waypoint(new Position(1.0, 2.0));
        $point->setTimeString('2026-01-02T03:04:05Z');
        $this->assertSame('2026-01-02T03:04:05', $point->getTime()?->format('Y-m-d\TH:i:s'));

        $point->setTimeString('2026-05-06T07:08:09+02:00');
        $this->assertSame('2026-05-06T07:08:09+02:00', $point->getTimeString());
        $this->assertSame(
            '2026-05-06T05:08:09',
            $point->getTime()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s')
        );

        $point->setTimeString(null);
        $this->assertNull($point->getTimeString());
        $this->assertNull($point->getTime());
    }

    public function testTimeStringValidatesTimezoneBounds(): void
    {
        $point = new Waypoint(new Position(1.0, 2.0));

        foreach (['+14:00', '-14:00', '+13:59', '-00:00'] as $timezone) {
            $point->setTimeString('2026-01-02T03:04:05' . $timezone);
            $this->assertSame('2026-01-02T03:04:05' . $timezone, $point->getTimeString());
        }

        foreach (['+14:01', '-14:30', '+15:00', '+13:60', '+99:99'] as $timezone) {
            try {
                $point->setTimeString('2026-01-02T03:04:05' . $timezone);
                $this->fail('the timezone "' . $timezone . '" must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('timezone', $exception->getMessage());
            }
        }
    }

    public function testInvalidTimeStringIsRejected(): void
    {
        $point = new Waypoint(new Position(1.0, 2.0));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('time string');
        $point->setTimeString('not-a-time');
    }
}
