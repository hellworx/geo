<?php

namespace Tests\Geo\Conversion;

use Geo\Exception\InvalidArgumentException;
use Geo\GeoJSON\GeoJSONReader;
use Geo\GeoJSON\GeoJSONWriter;
use Geo\GPX\GPXReader;
use Geo\GPX\GPXWriter;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\LinearRing;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\Waypoint;
use PHPUnit\Framework\TestCase;
use Tests\Geo\Support\XmlSchemas;

final class GPXGeoJSONTest extends TestCase
{
    private const CORE = 'http://www.topografix.com/GPX/1/1';

    public function testGpxGeoJsonGpxRoundTripKeepsGeometryNamesElevationAndTimes(): void
    {
        $gpx = (new GPXReader())->readString($this->gpxDocument());

        $json = (new GeoJSONWriter())->writeString($gpx);
        $converted = (new GeoJSONReader())->readString($json);

        $types = [];
        foreach ($converted->getFeatures() as $feature) {
            $types[] = $feature->getProperty('gpxType');
        }
        $this->assertSame(['waypoint', 'route', 'track', 'track'], $types);

        $back = (new GPXWriter())->writeString($converted);
        $this->assertSame([], XmlSchemas::errors($back, XmlSchemas::gpx()));

        $document = (new GPXReader())->readString($back);
        $waypoints = $this->features($document, Waypoint::class);
        $routes = $this->features($document, Route::class);
        $tracks = $this->features($document, Track::class);

        $this->assertCount(1, $waypoints);
        $this->assertSame('Summit', $waypoints[0]->getName());
        $this->assertSame(50.0, $waypoints[0]->getPosition()->getLatitude());
        $this->assertSame(19.0, $waypoints[0]->getPosition()->getLongitude());
        $this->assertSame(100.0, $waypoints[0]->getPosition()->getAltitude());
        $this->assertSame('2026-01-01T10:00:00Z', $waypoints[0]->getTimeString());

        $this->assertCount(1, $routes);
        $this->assertSame('Road', $routes[0]->getName());
        $this->assertSame(1, $routes[0]->getNumber());
        $this->assertCount(2, $routes[0]->getPoints());
        $this->assertSame(101.0, $routes[0]->getPoints()[0]->getPosition()->getAltitude());
        $this->assertSame('2026-01-01T10:01:00Z', $routes[0]->getPoints()[0]->getTimeString());

        $this->assertCount(1, $tracks);
        $track = $tracks[0];
        $this->assertSame('Ride', $track->getName());
        $this->assertCount(2, $track->getSegments());
        $this->assertCount(2, $track->getSegments()[0]->getPoints());
        $this->assertCount(1, $track->getSegments()[1]->getPoints());
        $this->assertSame(200.0, $track->getSegments()[0]->getPoints()[0]->getPosition()->getAltitude());
        $this->assertSame('2026-01-01T10:02:00Z', $track->getSegments()[0]->getPoints()[0]->getTimeString());
        $this->assertSame('2026-01-01T10:04:00Z', $track->getSegments()[1]->getPoints()[0]->getTimeString());
    }

    public function testPlainGeoJsonFeaturesMapToWaypointsRoutesAndTracks(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0, 10.0)), (object) ['name' => 'Point']));
        $document->addFeature(new Feature(
            new LineString([new Position(3.0, 4.0, 20.0), new Position(5.0, 6.0, 30.0)]),
            (object) [
                'name' => 'Line',
                'coordTimes' => ['2026-01-02T03:04:05Z', null],
            ]
        ));
        $document->addFeature(new Feature(
            new MultiLineString([
                new LineString([new Position(7.0, 8.0), new Position(9.0, 10.0)]),
                new LineString([new Position(11.0, 12.0), new Position(11.5, 12.5)]),
            ]),
            (object) ['name' => 'Multi']
        ));
        $document->addFeature(new Feature(
            new GeometryCollection([
                new Point(new Position(13.0, 14.0)),
                new LineString([new Position(15.0, 16.0), new Position(17.0, 18.0)]),
            ]),
            (object) ['name' => 'Mixed']
        ));
        $document->addFeature(new Feature(new Polygon([
            new LinearRing([
                new Position(0.0, 0.0),
                new Position(1.0, 0.0),
                new Position(1.0, 1.0),
                new Position(0.0, 0.0),
            ]),
        ]), (object) ['name' => 'Area']));

        $xml = (new GPXWriter())->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::gpx()));

        $reloaded = (new GPXReader())->readString($xml);
        $waypoints = $this->features($reloaded, Waypoint::class);
        $tracks = $this->features($reloaded, Track::class);

        $this->assertCount(2, $waypoints);
        $this->assertSame('Point', $waypoints[0]->getName());
        $this->assertSame('Mixed', $waypoints[1]->getName());
        $this->assertSame(10.0, $waypoints[0]->getPosition()->getAltitude());

        $this->assertCount(3, $tracks);
        $this->assertSame('Line', $tracks[0]->getName());
        $this->assertCount(1, $tracks[0]->getSegments());
        $this->assertCount(2, $tracks[0]->getSegments()[0]->getPoints());
        $this->assertSame('2026-01-02T03:04:05Z', $tracks[0]->getSegments()[0]->getPoints()[0]->getTimeString());
        $this->assertNull($tracks[0]->getSegments()[0]->getPoints()[1]->getTimeString());

        $this->assertSame('Multi', $tracks[1]->getName());
        $this->assertCount(2, $tracks[1]->getSegments());
        $this->assertCount(2, $tracks[1]->getSegments()[0]->getPoints());
        $this->assertCount(2, $tracks[1]->getSegments()[1]->getPoints());

        $this->assertSame('Mixed', $tracks[2]->getName());
        $this->assertCount(1, $tracks[2]->getSegments());
    }

    public function testTrackFeaturesSharingGpxTrackMergeBySegmentIndex(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) [
                'gpxType' => 'track',
                'gpxTrack' => 'Named ride',
                'gpxSegment' => 1,
                'coordTimes' => ['2026-01-02T03:05:00Z', '2026-01-02T03:06:00Z'],
            ]
        ));
        $document->addFeature(new Feature(
            new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
            (object) [
                'gpxType' => 'track',
                'gpxTrack' => 'Named ride',
                'gpxSegment' => 0,
                'coordTimes' => ['2026-01-02T03:03:00Z', '2026-01-02T03:04:00Z'],
            ]
        ));

        $document = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $tracks = $this->features($document, Track::class);

        $this->assertCount(1, $tracks);
        $this->assertSame('Named ride', $tracks[0]->getName());
        $this->assertCount(2, $tracks[0]->getSegments());
        $this->assertSame(5.0, $tracks[0]->getSegments()[0]->getPoints()[0]->getPosition()->getLongitude());
        $this->assertSame(1.0, $tracks[0]->getSegments()[1]->getPoints()[0]->getPosition()->getLongitude());
        $this->assertSame('2026-01-02T03:03:00Z', $tracks[0]->getSegments()[0]->getPoints()[0]->getTimeString());
    }

    public function testRouteFeatureMapsToRouteWithTimes(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) [
                'gpxType' => 'route',
                'name' => 'Route',
                'number' => 3,
                'coordTimes' => ['2026-01-02T03:04:05Z', null],
            ]
        ));

        $reloaded = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $routes = $this->features($reloaded, Route::class);

        $this->assertCount(1, $routes);
        $this->assertSame('Route', $routes[0]->getName());
        $this->assertSame(3, $routes[0]->getNumber());
        $this->assertCount(2, $routes[0]->getPoints());
        $this->assertSame('2026-01-02T03:04:05Z', $routes[0]->getPoints()[0]->getTimeString());
    }

    public function testCoordTimesMustMatchTheGeometry(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) ['coordTimes' => ['2026-01-02T03:04:05Z']]
        ));

        $this->expectException(InvalidArgumentException::class);
        (new GPXWriter())->writeString($document);
    }

    public function testBareGeoJsonGeometryRootMapsToGpx(): void
    {
        $document = (new GeoJSONReader())->readString('{"type":"Point","coordinates":[1,2,3]}');

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $waypoints = $this->features($converted, Waypoint::class);

        $this->assertCount(1, $waypoints);
        $this->assertSame(1.0, $waypoints[0]->getPosition()->getLongitude());
        $this->assertSame(3.0, $waypoints[0]->getPosition()->getAltitude());
    }

    public function testNestedGeometryCollectionsAreMappedRecursively(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new GeometryCollection([
            new Point(new Position(1.0, 2.0)),
            new GeometryCollection([
                new LineString([new Position(3.0, 4.0), new Position(5.0, 6.0)]),
            ]),
        ])));

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));

        $this->assertCount(1, $this->features($converted, Waypoint::class));
        $tracks = $this->features($converted, Track::class);
        $this->assertCount(1, $tracks);
        $this->assertCount(2, $tracks[0]->getSegments()[0]->getPoints());
    }

    public function testMultiPointImportsFlatCoordTimesPerPoint(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new MultiPoint([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) ['coordTimes' => ['2026-01-03T00:00:00Z', '2026-01-03T00:01:00Z']]
        ));

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $waypoints = $this->features($converted, Waypoint::class);

        $this->assertCount(2, $waypoints);
        $this->assertSame('2026-01-03T00:00:00Z', $waypoints[0]->getTimeString());
        $this->assertSame('2026-01-03T00:01:00Z', $waypoints[1]->getTimeString());
    }

    public function testRouteMultiLineImportsFlatCoordTimes(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new MultiLineString([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
            ]),
            (object) [
                'gpxType' => 'route',
                'coordTimes' => [
                    '2026-01-03T00:00:00Z',
                    '2026-01-03T00:01:00Z',
                    '2026-01-03T00:02:00Z',
                    '2026-01-03T00:03:00Z',
                ],
            ]
        ));

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $routes = $this->features($converted, Route::class);

        $this->assertCount(1, $routes);
        $this->assertCount(4, $routes[0]->getPoints());
        $this->assertSame('2026-01-03T00:02:00Z', $routes[0]->getPoints()[2]->getTimeString());
    }

    public function testGeometryCollectionFlatCoordTimesUseACumulativeOffset(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new GeometryCollection([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
            ]),
            (object) ['coordTimes' => [
                '2026-01-03T00:00:00Z',
                '2026-01-03T00:01:00Z',
                '2026-01-03T00:02:00Z',
                '2026-01-03T00:03:00Z',
            ]]
        ));

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $tracks = $this->features($converted, Track::class);

        $this->assertCount(2, $tracks);
        $this->assertSame('2026-01-03T00:02:00Z', $tracks[1]->getSegments()[0]->getPoints()[0]->getTimeString());
    }

    public function testGroupedTracksKeepTheirFirstEncounteredOrder(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) ['name' => 'A']
        ));
        $document->addFeature(new Feature(
            new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
            (object) ['name' => 'B', 'gpxTrack' => 'B', 'gpxSegment' => 0]
        ));
        $document->addFeature(new Feature(
            new LineString([new Position(9.0, 10.0), new Position(11.0, 12.0)]),
            (object) ['name' => 'C']
        ));

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $names = array_map(
            static fn (Track $track): ?string => $track->getName(),
            $this->features($converted, Track::class)
        );

        $this->assertSame(['A', 'B', 'C'], $names);
    }

    public function testExplicitNullCoordTimesDoesNotFallBackToFeatureTime(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new Point(new Position(1.0, 2.0)),
            (object) ['time' => '2026-01-03T00:00:00Z', 'coordTimes' => [null]]
        ));

        $converted = (new GPXReader())->readString((new GPXWriter())->writeString($document));
        $waypoints = $this->features($converted, Waypoint::class);

        $this->assertNull($waypoints[0]->getTimeString());
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return list<T>
     */
    private function features(Document $document, string $class): array
    {
        return array_values(array_filter(
            $document->getFeatures(),
            static fn (object $feature): bool => $feature instanceof $class
        ));
    }

    private function gpxDocument(): string
    {
        return '<gpx version="1.1" creator="conversion tests" xmlns="' . self::CORE . '">'
            . '<wpt lat="50" lon="19"><ele>100</ele><time>2026-01-01T10:00:00Z</time><name>Summit</name></wpt>'
            . '<rte><name>Road</name><number>1</number>'
            . '<rtept lat="50.1" lon="19.1"><ele>101</ele><time>2026-01-01T10:01:00Z</time></rtept>'
            . '<rtept lat="50.2" lon="19.2"><ele>102</ele></rtept></rte>'
            . '<trk><name>Ride</name>'
            . '<trkseg><trkpt lat="50.3" lon="19.3"><ele>200</ele><time>2026-01-01T10:02:00Z</time></trkpt>'
            . '<trkpt lat="50.4" lon="19.4"><ele>210</ele><time>2026-01-01T10:03:00Z</time></trkpt></trkseg>'
            . '<trkseg><trkpt lat="50.5" lon="19.5"><ele>220</ele><time>2026-01-01T10:04:00Z</time></trkpt></trkseg>'
            . '</trk></gpx>';
    }
}
