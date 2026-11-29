<?php

namespace Tests\Geo\KML;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\GeoJSON\GeoJSONReader;
use Geo\GeoJSON\GeoJSONWriter;
use Geo\GPX\GPXReader;
use Geo\GPX\GPXWriter;
use Geo\KML\KMLReader;
use Geo\KML\KMLWriter;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LinearRing;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Metadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Geo\Support\XmlSchemas;

final class KMLTest extends TestCase
{
    private const NS = 'http://www.opengis.net/kml/2.2';
    private const GX = 'http://www.google.com/kml/ext/2.2';

    private KMLReader $reader;
    private KMLWriter $writer;

    protected function setUp(): void
    {
        $this->reader = new KMLReader();
        $this->writer = new KMLWriter();
    }

    public function testReadsPlacemarksMetadataAndExtendedData(): void
    {
        $document = $this->reader->readString($this->document());

        $this->assertSame('FeatureCollection', $document->getRootType());
        $this->assertSame('Doc', $document->getMetadata()?->getName());
        $this->assertSame('Document description', $document->getMetadata()?->getDescription());

        $features = $document->getFeatures();
        $this->assertCount(3, $features);

        $peak = $features[0];
        $this->assertSame('p1', $peak->getId());
        $this->assertSame('Peak', $peak->getProperty('name'));
        $this->assertSame('Point description', $peak->getProperty('description'));
        $this->assertSame('2026-01-01T00:00:00Z', $peak->getProperty('time'));
        $this->assertSame('100', $peak->getProperty('elevation'));
        $this->assertSame('summit', $peak->getProperty('type'));
        $this->assertInstanceOf(Point::class, $peak->getGeometry());
        $this->assertSame(19.9, $peak->getGeometry()?->getPosition()?->getLongitude());
        $this->assertSame(100.0, $peak->getGeometry()?->getPosition()?->getAltitude());

        $path = $features[1];
        $this->assertSame('p2', $path->getId());
        $this->assertSame('Path', $path->getProperty('name'));
        $this->assertInstanceOf(LineString::class, $path->getGeometry());

        $shape = $features[2];
        $this->assertSame('Shape', $shape->getProperty('name'));
        $this->assertInstanceOf(Polygon::class, $shape->getGeometry());
    }

    public function testReadsTimeSpanAndMultiGeometry(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::NS . '"><Document><Placemark><name>Mixed</name>'
            . '<TimeSpan><begin>2026-01-01T00:00:00Z</begin><end>2026-01-01T01:00:00Z</end></TimeSpan>'
            . '<MultiGeometry><Point><coordinates>1,2</coordinates></Point>'
            . '<LineString><coordinates>3,4 5,6</coordinates></LineString></MultiGeometry>'
            . '</Placemark></Document></kml>'
        );

        $feature = $document->getFeatures()[0];
        $this->assertSame('2026-01-01T00:00:00Z', $feature->getProperty('begin'));
        $this->assertSame('2026-01-01T01:00:00Z', $feature->getProperty('end'));
        $this->assertInstanceOf(GeometryCollection::class, $feature->getGeometry());
        $this->assertCount(2, $feature->getGeometry()?->getGeometries());
    }

    public function testReadsGxTrackAndKeepsTimes(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::NS . '" xmlns:gx="' . self::GX . '"><Document><Placemark>'
            . '<name>Track</name><gx:Track>'
            . '<when>2026-01-01T00:00:00Z</when><gx:coord>1 2 3</gx:coord>'
            . '<when>2026-01-01T00:05:00Z</when><gx:coord>4 5 6</gx:coord>'
            . '</gx:Track></Placemark></Document></kml>'
        );

        $feature = $document->getFeatures()[0];
        $this->assertInstanceOf(LineString::class, $feature->getGeometry());
        $this->assertSame(
            ['2026-01-01T00:00:00Z', '2026-01-01T00:05:00Z'],
            $feature->getProperty('coordTimes')
        );
        $this->assertSame(3.0, $feature->getGeometry()?->getPositions()[0]->getAltitude());
    }

    public function testWritesAndReadsFeaturesWithSchemaValidKml(): void
    {
        $document = new Document();
        $metadata = new Metadata();
        $metadata->setName('Export');
        $metadata->setDescription('Description');
        $document->setMetadata($metadata);

        $point = new Feature(new Point(new Position(19.9, 50.0, 220.0)), (object) [
            'name' => 'Summit',
            'description' => 'Peak',
            'time' => '2026-01-01T00:00:00Z',
            'elevation' => 220,
            'tags' => ['a', 'b'],
        ], 'summit-1');
        $document->addFeature($point);

        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) ['name' => 'Line', 'coordTimes' => ['2026-01-01T00:00:00Z', null]]
        ));

        $document->addFeature(new Feature(
            new Polygon([new LinearRing([
                new Position(0.0, 0.0),
                new Position(1.0, 0.0),
                new Position(1.0, 1.0),
                new Position(0.0, 0.0),
            ])]),
            (object) ['name' => 'Area']
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));

        $reloaded = $this->reader->readString($xml);
        $this->assertSame('Export', $reloaded->getMetadata()?->getName());
        $features = $reloaded->getFeatures();
        $this->assertCount(3, $features);

        $this->assertSame('summit-1', $features[0]->getId());
        $this->assertSame('Summit', $features[0]->getProperty('name'));
        $this->assertSame('Description', $reloaded->getMetadata()?->getDescription());
        $this->assertSame('2026-01-01T00:00:00Z', $features[0]->getProperty('time'));
        $this->assertSame('220', $features[0]->getProperty('elevation'));
        $this->assertNull($features[0]->getProperty('tags'));
        $this->assertInstanceOf(LineString::class, $features[1]->getGeometry());
        $this->assertSame(['2026-01-01T00:00:00Z', null], $features[1]->getProperty('coordTimes'));
        $this->assertInstanceOf(Polygon::class, $features[2]->getGeometry());
    }

    public function testWritesGpsFeaturesAndKeepsTimesThroughGpx(): void
    {
        $gpx = (new GPXReader())->readString($this->gpxDocument());

        $kml = $this->writer->writeString($gpx);
        $this->assertSame([], XmlSchemas::errors($kml, XmlSchemas::kml()));

        $converted = $this->reader->readString($kml);
        $back = (new GPXWriter())->writeString($converted);
        $this->assertSame([], XmlSchemas::errors($back, XmlSchemas::gpx()));

        $document = (new GPXReader())->readString($back);
        $waypoints = $this->features($document, Waypoint::class);
        $routes = $this->features($document, Route::class);
        $tracks = $this->features($document, Track::class);

        $this->assertCount(1, $waypoints);
        $this->assertSame('Summit', $waypoints[0]->getName());
        $this->assertSame(100.0, $waypoints[0]->getPosition()->getAltitude());
        $this->assertSame('2026-01-01T10:00:00Z', $waypoints[0]->getTimeString());

        $this->assertCount(1, $routes);
        $this->assertSame('Road', $routes[0]->getName());
        $this->assertSame('2026-01-01T10:01:00Z', $routes[0]->getPoints()[0]->getTimeString());

        $this->assertCount(1, $tracks);
        $this->assertSame('Ride', $tracks[0]->getName());
        $this->assertCount(2, $tracks[0]->getSegments());
        $this->assertSame('2026-01-01T10:02:00Z', $tracks[0]->getSegments()[0]->getPoints()[0]->getTimeString());
        $this->assertSame('2026-01-01T10:04:00Z', $tracks[0]->getSegments()[1]->getPoints()[0]->getTimeString());
    }

    public function testWaypointPlacemarksCarryGpxType(): void
    {
        $document = new Document();
        $document->addFeature(new Waypoint(new Position(1.0, 2.0)));

        $xml = $this->writer->writeString($document);

        $this->assertMatchesRegularExpression(
            '#<Data name="gpxType">\s*<value>waypoint</value>#',
            $xml
        );
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
    }

    public function testKmlDescriptionBecomesGpxDesc(): void
    {
        $kml = '<kml xmlns="' . self::NS . '"><Placemark><name>P</name>'
            . '<description>Peak</description><Point><coordinates>1,2</coordinates></Point>'
            . '</Placemark></kml>';

        $gpx = (new GPXWriter())->writeString($this->reader->readString($kml));

        $this->assertStringContainsString('<desc>Peak</desc>', $gpx);
        $this->assertSame([], XmlSchemas::errors($gpx, XmlSchemas::gpx()));
    }

    public function testGpxDescBecomesKmlDescriptionWithoutDuplication(): void
    {
        $gpx = '<gpx version="1.1" creator="tests" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<wpt lat="1" lon="2"><name>P</name><desc>Peak</desc></wpt></gpx>';

        $kml = $this->writer->writeString((new GPXReader())->readString($gpx));

        $this->assertStringContainsString('<description>Peak</description>', $kml);
        $this->assertStringNotContainsString('<Data name="desc">', $kml);
        $this->assertSame([], XmlSchemas::errors($kml, XmlSchemas::kml()));
    }

    public function testGeoJsonDescriptionBecomesGpxDesc(): void
    {
        $geojson = '{"type":"Feature","geometry":{"type":"Point","coordinates":[2,1]},'
            . '"properties":{"description":"Peak"}}';

        $gpx = (new GPXWriter())->writeString((new GeoJSONReader())->readString($geojson));

        $this->assertStringContainsString('<desc>Peak</desc>', $gpx);
    }

    public function testGxMultiTrackWithOnePointSegmentConvertsToGpx(): void
    {
        $kml = '<kml xmlns="' . self::NS . '" xmlns:gx="' . self::GX . '"><Placemark><name>Multi</name>'
            . '<ExtendedData><Data name="gpxType"><value>track</value></Data>'
            . '<Data name="gpxTrack"><value>Multi</value></Data></ExtendedData>'
            . '<gx:MultiTrack>'
            . '<gx:Track><when>2026-01-01T00:00:00Z</when><gx:coord>1 2 3</gx:coord></gx:Track>'
            . '<gx:Track><when>2026-01-01T00:05:00Z</when><gx:coord>4 5 6</gx:coord>'
            . '<when>2026-01-01T00:10:00Z</when><gx:coord>7 8 9</gx:coord></gx:Track>'
            . '</gx:MultiTrack></Placemark></kml>';

        $document = (new GPXReader())->readString(
            (new GPXWriter())->writeString($this->reader->readString($kml))
        );
        $tracks = $this->features($document, Track::class);

        $this->assertCount(1, $tracks);
        $this->assertCount(2, $tracks[0]->getSegments());
        $this->assertSame('2026-01-01T00:00:00Z', $tracks[0]->getSegments()[0]->getPoints()[0]->getTimeString());
        $this->assertSame('2026-01-01T00:05:00Z', $tracks[0]->getSegments()[1]->getPoints()[0]->getTimeString());
    }

    public function testGeoJsonKmlGeoJsonRoundTrip(): void
    {
        $json = '{"type":"FeatureCollection","features":['
            . '{"type":"Feature","id":"peak","geometry":{"type":"Point","coordinates":[19.9,50.0,220.0]},'
            . '"properties":{"name":"Peak"}},'
            . '{"type":"Feature","geometry":{"type":"LineString","coordinates":[[1,2],[3,4]]},'
            . '"properties":{"name":"Line"}}]}';

        $source = (new GeoJSONReader())->readString($json);
        $kml = $this->writer->writeString($source);
        $back = (new GeoJSONWriter())->writeString($this->reader->readString($kml));
        $document = (new GeoJSONReader())->readString($back);

        $this->assertCount(2, $document->getFeatures());
        $this->assertSame('Peak', $document->getFeatures()[0]->getProperty('name'));
        $this->assertSame('peak', $document->getFeatures()[0]->getId());
        $this->assertSame(220.0, $document->getFeatures()[0]->getGeometry()?->getPosition()?->getAltitude());
        $this->assertInstanceOf(LineString::class, $document->getFeatures()[1]->getGeometry());
    }

    public function testStreamsOnlyFeatures(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-kml-');
        $this->assertNotFalse($path);

        try {
            file_put_contents($path, $this->document());
            $features = iterator_to_array($this->reader->streamFeatures($path), false);
            $this->assertCount(3, $features);
            $this->assertSame('Peak', $features[0]->getProperty('name'));
        } finally {
            unlink($path);
        }
    }

    public function testRejectsDtdWrongRootAndTrailingContent(): void
    {
        try {
            $this->reader->readString('<!DOCTYPE kml><kml xmlns="' . self::NS . '"/>');
            $this->fail('DTDs must be rejected');
        } catch (ParseException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->reader->readString('<foo xmlns="' . self::NS . '"/>');
            $this->fail('a wrong root must be rejected');
        } catch (ParseException) {
            $this->addToAssertionCount(1);
        }

        try {
            $this->reader->readString('<kml xmlns="' . self::NS . '"/> trailing');
            $this->fail('trailing content must be rejected');
        } catch (ParseException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testRejectsInvalidCoordinates(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<kml xmlns="' . self::NS . '"><Placemark><LineString>'
            . '<coordinates>1,2</coordinates></LineString></Placemark></kml>'
        );
    }

    public function testStylesAndNetworkLinksAreIgnored(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::NS . '"><Document>'
            . '<Style id="s"><LineStyle><color>ff0000ff</color></LineStyle></Style>'
            . '<NetworkLink><name>Remote</name><Link><href>https://example.com/a.kml</href></Link></NetworkLink>'
            . '<Placemark><name>Kept</name><Point><coordinates>1,2</coordinates></Point></Placemark>'
            . '</Document></kml>'
        );

        $this->assertCount(1, $document->getFeatures());
        $this->assertSame('Kept', $document->getFeatures()[0]->getProperty('name'));
    }

    public function testWritesAFileAndValidatesIt(): void
    {
        $document = $this->reader->readString($this->document());
        $path = tempnam(sys_get_temp_dir(), 'geo-kml-');
        $this->assertNotFalse($path);

        try {
            $this->writer->writeFile($document, $path);
            $reloaded = $this->reader->readFile($path);
            $this->assertSame('Doc', $reloaded->getMetadata()?->getName());
            $this->assertSame([], XmlSchemas::errors((string) file_get_contents($path), XmlSchemas::kml()));
        } finally {
            unlink($path);
        }
    }

    public function testWritesAtMostThreeCoordinateOrdinates(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0, 3.0, [4.0, 5.0]))));
        $document->addFeature(new Feature(new LineString([
            new Position(1.0, 2.0, 3.0, [4.0]),
            new Position(5.0, 6.0),
        ])));

        $xml = $this->writer->writeString($document);

        $this->assertStringContainsString('<coordinates>1.0,2.0,3.0</coordinates>', $xml);
        $this->assertStringContainsString('<coordinates>1.0,2.0,3.0 5.0,6.0</coordinates>', $xml);
        $this->assertStringNotContainsString('1.0,2.0,3.0,4.0', $xml);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
    }

    public function testRejectsInvalidKmlTimeValues(): void
    {
        foreach ([
            ['time', 'not-a-time'],
            ['time', ''],
            ['time', 123],
            ['begin', 'not-a-time'],
            ['end', '2026-02-30'],
        ] as [$name, $value]) {
            $document = new Document();
            $document->addFeature(new Feature(
                new Point(new Position(1.0, 2.0)),
                (object) [$name => $value]
            ));

            try {
                $this->writer->writeString($document);
                $this->fail(sprintf('KML %s "%s" must be rejected.', $name, (string) $value));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAcceptsKmlDateAndGYearTimes(): void
    {
        foreach (['2026-01-02', '2026-01', '2026', '2026-01-02T03:04:05+01:00'] as $value) {
            $document = new Document();
            $document->addFeature(new Feature(
                new Point(new Position(1.0, 2.0)),
                (object) ['time' => $value]
            ));

            $xml = $this->writer->writeString($document);
            $this->assertStringContainsString('<when>' . $value . '</when>', $xml);
            $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        }
    }

    public function testRejectsInvalidCoordTimes(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) ['coordTimes' => ['not-a-time', '2026-01-01T00:00:00Z']]
        ));

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testEmptyTimeElementsAreIgnoredOnRead(): void
    {
        $kml = '<kml xmlns="' . self::NS . '"><Document><Placemark>'
            . '<TimeStamp><when>  </when></TimeStamp>'
            . '<Point><coordinates>1,2</coordinates></Point>'
            . '</Placemark></Document></kml>';

        $document = $this->reader->readString($kml);
        $this->assertNull($document->getFeatures()[0]->getProperty('time'));
        $this->assertSame([], XmlSchemas::errors($this->writer->writeString($document), XmlSchemas::kml()));
    }

    public function testInteriorNullTimesFallBackWithoutShifting(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0), new Position(5.0, 6.0)]),
            (object) [
                'name' => 'Interior',
                'coordTimes' => ['2026-01-01T00:00:00Z', null, '2026-01-01T00:02:00Z'],
            ]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringNotContainsString('<gx:Track>', $xml);
        $this->assertSame(0, substr_count($xml, '<when>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(LineString::class, $feature->getGeometry());
        $this->assertCount(3, $feature->getGeometry()->getPositions());
        $this->assertNull($feature->getProperty('coordTimes'));
    }

    public function testTrailingNullTimesStayInGxTrack(): void
    {
        $times = ['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z', null];
        $document = new Document();
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0), new Position(5.0, 6.0)]),
            (object) ['name' => 'Trailing', 'coordTimes' => $times]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringContainsString('<gx:Track>', $xml);
        $this->assertSame(2, substr_count($xml, '<when>'));
        $this->assertSame(3, substr_count($xml, '<gx:coord>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertSame($times, $feature->getProperty('coordTimes'));
    }

    public function testFlatCoordTimesOnMultiLineStringBecomeGxMultiTrack(): void
    {
        $times = [
            '2026-01-01T00:00:00Z',
            '2026-01-01T00:01:00Z',
            '2026-01-01T00:02:00Z',
            '2026-01-01T00:03:00Z',
        ];
        $document = new Document();
        $document->addFeature(new Feature(
            new MultiLineString([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
            ]),
            (object) ['coordTimes' => $times]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringContainsString('<gx:MultiTrack>', $xml);
        $this->assertSame(4, substr_count($xml, '<when>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(MultiLineString::class, $feature->getGeometry());
        $this->assertSame(
            [[$times[0], $times[1]], [$times[2], $times[3]]],
            $feature->getProperty('coordTimes')
        );
    }

    public function testFlatCoordTimesOnGeometryCollectionAreSplitPerChild(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new GeometryCollection([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new Point(new Position(5.0, 6.0)),
            ]),
            (object) ['coordTimes' => [
                '2026-01-01T00:00:00Z',
                '2026-01-01T00:01:00Z',
                '2026-01-01T00:02:00Z',
            ]]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertSame(3, substr_count($xml, '<when>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(GeometryCollection::class, $feature->getGeometry());
        $this->assertCount(2, $feature->getGeometry()->getGeometries());
    }

    public function testWriterNormalizesPolygonWinding(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new Polygon([
            new LinearRing([
                new Position(0.0, 0.0),
                new Position(0.0, 1.0),
                new Position(1.0, 0.0),
                new Position(0.0, 0.0),
            ]),
            new LinearRing([
                new Position(0.2, 0.2),
                new Position(0.4, 0.2),
                new Position(0.3, 0.4),
                new Position(0.2, 0.2),
            ]),
        ])));

        $xml = $this->writer->writeString($document);

        $this->assertMatchesRegularExpression(
            '#<outerBoundaryIs>.*?<coordinates>0,0 1\.0,0 0,1\.0 0,0</coordinates>#s',
            $xml
        );
        $this->assertMatchesRegularExpression(
            '#<innerBoundaryIs>.*?<coordinates>0\.2,0\.2 0\.3,0\.4 0\.4,0\.2 0\.2,0\.2</coordinates>#s',
            $xml
        );
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
    }

    public function testTwoSameNamedGpxTracksStaySeparateThroughKml(): void
    {
        $gpx = '<gpx version="1.1" creator="KML tests" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<trk><name>Ride</name><trkseg>'
            . '<trkpt lat="1" lon="2"><time>2026-01-01T00:00:00Z</time></trkpt>'
            . '</trkseg></trk>'
            . '<trk><name>Ride</name><trkseg>'
            . '<trkpt lat="3" lon="4"><time>2026-01-02T00:00:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>';

        $kml = $this->writer->writeString((new GPXReader())->readString($gpx));
        $this->assertSame([], XmlSchemas::errors($kml, XmlSchemas::kml()));
        preg_match_all('/<Data name="gpxTrack">\s*<value>([^<]+)<\/value>/', $kml, $matches);
        $this->assertCount(2, $matches[1]);
        $this->assertCount(2, array_unique($matches[1]));

        $back = (new GPXWriter())->writeString($this->reader->readString($kml));
        $this->assertSame([], XmlSchemas::errors($back, XmlSchemas::gpx()));

        $tracks = $this->features((new GPXReader())->readString($back), Track::class);
        $this->assertCount(2, $tracks);
        $this->assertSame(['Ride', 'Ride'], array_map(
            static fn (Track $track): ?string => $track->getName(),
            $tracks
        ));
    }

    public function testMixedTimedMultiLineUsesValidMultiGeometry(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new MultiLineString([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
                new LineString([new Position(9.0, 10.0), new Position(11.0, 12.0), new Position(13.0, 14.0)]),
            ]),
            (object) [
                'name' => 'Mixed',
                'coordTimes' => [
                    ['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z'],
                    [null, null],
                    ['2026-01-01T00:02:00Z', null, '2026-01-01T00:04:00Z'],
                ],
            ]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringNotContainsString('<gx:MultiTrack>', $xml);
        $this->assertSame(1, substr_count($xml, '<gx:Track>'));
        $this->assertSame(2, substr_count($xml, '<LineString>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(GeometryCollection::class, $feature->getGeometry());
        $this->assertCount(3, $feature->getGeometry()->getGeometries());
        $this->assertSame(
            [['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z'], null, null],
            $feature->getProperty('coordTimes')
        );

        $again = $this->writer->writeString($this->reader->readString($xml));
        $this->assertSame([], XmlSchemas::errors($again, XmlSchemas::kml()));
        $this->assertSame(1, substr_count($again, '<gx:Track>'));
        $this->assertSame(2, substr_count($again, '<LineString>'));
    }

    public function testAllUntimedMultiLineStaysValidWithGxMultiTrack(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new MultiLineString([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new LineString([new Position(5.0, 6.0), new Position(7.0, 8.0)]),
            ]),
            (object) ['name' => 'Untimed', 'coordTimes' => [[null, null], [null, null]]]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringContainsString('<gx:MultiTrack>', $xml);
        $this->assertSame(2, substr_count($xml, '<gx:Track>'));
        $this->assertSame(0, substr_count($xml, '<LineString>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(MultiLineString::class, $feature->getGeometry());
        $this->assertCount(2, $feature->getGeometry()->getLineStrings());
        $this->assertSame([[null, null], [null, null]], $feature->getProperty('coordTimes'));
    }

    public function testEmptyGeometryTypesRoundTrip(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new Point(null), (object) ['name' => 'Empty point']));
        $document->addFeature(new Feature(new LineString([]), (object) ['name' => 'Empty line']));
        $document->addFeature(new Feature(new Polygon([]), (object) ['name' => 'Empty polygon']));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertSame(3, substr_count($xml, '<Placemark>'));

        $features = $this->reader->readString($xml)->getFeatures();
        $this->assertCount(3, $features);
        $this->assertInstanceOf(Point::class, $features[0]->getGeometry());
        $this->assertTrue($features[0]->getGeometry()->isEmpty());
        $this->assertInstanceOf(LineString::class, $features[1]->getGeometry());
        $this->assertCount(0, $features[1]->getGeometry()->getPositions());
        $this->assertInstanceOf(Polygon::class, $features[2]->getGeometry());
        $this->assertSame([], $features[2]->getGeometry()->getRings());
    }

    public function testBareDocumentGeometryIsWrittenAsPlacemark(): void
    {
        $document = new Document();
        $document->setGeometry(new Point(new Position(19.9, 50.0, 220.0)));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertSame(1, substr_count($xml, '<Placemark>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(Point::class, $feature->getGeometry());
        $this->assertSame(19.9, $feature->getGeometry()->getPosition()?->getLongitude());
        $this->assertSame(220.0, $feature->getGeometry()->getPosition()?->getAltitude());
    }

    public function testLargeNumbersKeepEveryIntegerDigit(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new Point(new Position(1.0, 2.0, 1e20)),
            (object) ['name' => 'Big', 'big' => 1.2e20]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringContainsString('100000000000000000000', $xml);
        $this->assertStringContainsString('<value>120000000000000000000</value>', $xml);

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(Point::class, $feature->getGeometry());
        $this->assertSame(1e20, $feature->getGeometry()->getPosition()?->getAltitude());
        $this->assertSame('120000000000000000000', $feature->getProperty('big'));
    }

    #[DataProvider('invalidPlacemarkIds')]
    public function testRejectsInvalidPlacemarkIds(mixed $id): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new Point(new Position(1.0, 2.0)),
            (object) ['name' => 'Invalid'],
            $id
        ));

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPlacemarkIds(): array
    {
        return [
            'numeric string' => ['123'],
            'integer' => [123],
            'space' => ['has space'],
            'colon' => ['a:b'],
        ];
    }

    public function testWritesValidPlacemarkId(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new Point(new Position(1.0, 2.0)),
            (object) ['name' => 'Valid'],
            'peak_1.a-b'
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringContainsString('id="peak_1.a-b"', $xml);
    }

    public function testStreamFeaturesReindexesNestedContainers(): void
    {
        $kml = '<kml xmlns="' . self::NS . '"><Document>'
            . '<Placemark><name>A</name><Point><coordinates>1,2</coordinates></Point></Placemark>'
            . '<Document><Placemark><name>B</name><Point><coordinates>3,4</coordinates></Point></Placemark>'
            . '</Document>'
            . '<Folder><Placemark><name>C</name><Point><coordinates>5,6</coordinates></Point></Placemark>'
            . '</Folder></Document></kml>';
        $path = tempnam(sys_get_temp_dir(), 'geo-kml-');
        $this->assertNotFalse($path);

        try {
            file_put_contents($path, $kml);
            $features = iterator_to_array($this->reader->streamFeatures($path));
            $this->assertSame([0, 1, 2], array_keys($features));
            $this->assertSame('A', $features[0]->getProperty('name'));
            $this->assertSame('B', $features[1]->getProperty('name'));
            $this->assertSame('C', $features[2]->getProperty('name'));
        } finally {
            unlink($path);
        }
    }

    public function testNestedDocumentDoesNotOverwriteRootMetadata(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::NS . '"><Document>'
            . '<name>Outer</name><description>Root description</description>'
            . '<Document><name>Inner</name><description>Inner description</description>'
            . '<Placemark><name>Kept</name><Point><coordinates>1,2</coordinates></Point></Placemark>'
            . '</Document></Document></kml>'
        );

        $this->assertSame('Outer', $document->getMetadata()?->getName());
        $this->assertSame('Root description', $document->getMetadata()?->getDescription());
        $this->assertCount(1, $document->getFeatures());
        $this->assertSame('Kept', $document->getFeatures()[0]->getProperty('name'));
    }

    public function testTimeArraysSurviveMultiGeometryAndOnePointTrack(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new GeometryCollection([
                new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
                new Point(new Position(5.0, 6.0)),
            ]),
            (object) [
                'name' => 'Mixed parts',
                'coordTimes' => [
                    ['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z'],
                    ['2026-01-01T00:02:00Z'],
                ],
            ]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertSame(2, substr_count($xml, '<gx:Track>'));

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertInstanceOf(GeometryCollection::class, $feature->getGeometry());
        $this->assertCount(2, $feature->getGeometry()->getGeometries());
        $this->assertSame(
            [
                ['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z'],
                ['2026-01-01T00:02:00Z'],
            ],
            $feature->getProperty('coordTimes')
        );

        $again = $this->writer->writeString($this->reader->readString($xml));
        $this->assertSame([], XmlSchemas::errors($again, XmlSchemas::kml()));
        $this->assertSame(2, substr_count($again, '<gx:Track>'));
    }

    public function testOnePointTrackKeepsTimeThroughGpx(): void
    {
        $gpx = '<gpx version="1.1" creator="KML tests" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<trk><name>One</name><trkseg>'
            . '<trkpt lat="1" lon="2"><ele>3</ele><time>2026-01-01T00:00:00Z</time></trkpt>'
            . '</trkseg></trk></gpx>';

        $kml = $this->writer->writeString((new GPXReader())->readString($gpx));
        $this->assertSame([], XmlSchemas::errors($kml, XmlSchemas::kml()));

        $back = (new GPXWriter())->writeString($this->reader->readString($kml));
        $this->assertSame([], XmlSchemas::errors($back, XmlSchemas::gpx()));

        $tracks = $this->features((new GPXReader())->readString($back), Track::class);
        $this->assertCount(1, $tracks);
        $points = $tracks[0]->getSegments()[0]->getPoints();
        $this->assertCount(1, $points);
        $this->assertSame('2026-01-01T00:00:00Z', $points[0]->getTimeString());
    }

    public function testRejectsExtraWhenEntries(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<kml xmlns="' . self::NS . '" xmlns:gx="' . self::GX . '"><Placemark>'
            . '<gx:Track><when>2026-01-01T00:00:00Z</when><gx:coord>1 2 3</gx:coord>'
            . '<when>2026-01-01T00:01:00Z</when></gx:Track></Placemark></kml>'
        );
    }

    public function testMultiTrackFiltersEmptyTracksWithTheirTimes(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::NS . '" xmlns:gx="' . self::GX . '"><Placemark>'
            . '<gx:MultiTrack><gx:Track></gx:Track><gx:Track>'
            . '<when>2026-01-01T00:00:00Z</when><gx:coord>1 2 3</gx:coord>'
            . '<when>2026-01-01T00:01:00Z</when><gx:coord>4 5 6</gx:coord>'
            . '</gx:Track></gx:MultiTrack></Placemark></kml>'
        );

        $feature = $document->getFeatures()[0];
        $this->assertInstanceOf(MultiLineString::class, $feature->getGeometry());
        $this->assertCount(1, $feature->getGeometry()->getLineStrings());
        $this->assertSame(
            [['2026-01-01T00:00:00Z', '2026-01-01T00:01:00Z']],
            $feature->getProperty('coordTimes')
        );
    }

    public function testScalarExtendedDataNamedLinksAndCoordTimesIsKept(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(
            new Point(new Position(1.0, 2.0)),
            (object) [
                'name' => 'Scalar',
                'links' => 'https://example.com/a',
                'coordTimes' => '2026-01-01T00:00:00Z',
            ]
        ));

        $xml = $this->writer->writeString($document);
        $this->assertSame([], XmlSchemas::errors($xml, XmlSchemas::kml()));
        $this->assertStringContainsString('<Data name="links">', $xml);
        $this->assertStringContainsString('<Data name="coordTimes">', $xml);

        $feature = $this->reader->readString($xml)->getFeatures()[0];
        $this->assertSame('https://example.com/a', $feature->getProperty('links'));
        $this->assertSame('2026-01-01T00:00:00Z', $feature->getProperty('coordTimes'));
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return list<T>
     */
    public function testRejectsExcessiveContainerNesting(): void
    {
        $folders = str_repeat('<Folder>', 130) . str_repeat('</Folder>', 130);
        $kml = '<kml xmlns="' . self::NS . '"><Document>' . $folders . '</Document></kml>';

        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('container nesting exceeds');
        $this->reader->readString($kml);
    }

    public function testRejectsExcessiveGeometryNesting(): void
    {
        $kml = '<kml xmlns="' . self::NS . '"><Placemark>'
            . str_repeat('<MultiGeometry>', 130)
            . '<Point><coordinates>1,2</coordinates></Point>'
            . str_repeat('</MultiGeometry>', 130)
            . '</Placemark></kml>';

        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('geometry nesting exceeds');
        $this->reader->readString($kml);
    }

    private function features(Document $document, string $class): array
    {
        return array_values(array_filter(
            $document->getFeatures(),
            static fn (object $feature): bool => $feature instanceof $class
        ));
    }

    private function document(): string
    {
        return '<kml xmlns="' . self::NS . '"><Document>'
            . '<name>Doc</name><description>Document description</description>'
            . '<Placemark id="p1"><name>Peak</name><description>Point description</description>'
            . '<TimeStamp><when>2026-01-01T00:00:00Z</when></TimeStamp>'
            . '<ExtendedData><Data name="elevation"><value>100</value></Data>'
            . '<SchemaData><SimpleData name="type">summit</SimpleData></SchemaData></ExtendedData>'
            . '<Point><coordinates>19.9,50.0,100</coordinates></Point></Placemark>'
            . '<Folder><name>Inner</name>'
            . '<Placemark id="p2"><name>Path</name>'
            . '<LineString><coordinates>1,2,3 4,5,6</coordinates></LineString></Placemark>'
            . '<Placemark><name>Shape</name><Polygon><outerBoundaryIs><LinearRing>'
            . '<coordinates>0,0,0 1,0,0 1,1,0 0,0,0</coordinates>'
            . '</LinearRing></outerBoundaryIs></Polygon></Placemark>'
            . '</Folder></Document></kml>';
    }

    private function gpxDocument(): string
    {
        return '<gpx version="1.1" creator="KML tests" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<wpt lat="50" lon="19"><ele>100</ele><time>2026-01-01T10:00:00Z</time><name>Summit</name></wpt>'
            . '<rte><name>Road</name>'
            . '<rtept lat="50.1" lon="19.1"><ele>101</ele><time>2026-01-01T10:01:00Z</time></rtept>'
            . '<rtept lat="50.2" lon="19.2"><ele>102</ele></rtept></rte>'
            . '<trk><name>Ride</name>'
            . '<trkseg><trkpt lat="50.3" lon="19.3"><ele>200</ele><time>2026-01-01T10:02:00Z</time></trkpt>'
            . '<trkpt lat="50.4" lon="19.4"><ele>210</ele><time>2026-01-01T10:03:00Z</time></trkpt></trkseg>'
            . '<trkseg><trkpt lat="50.5" lon="19.5"><ele>220</ele><time>2026-01-01T10:04:00Z</time></trkpt></trkseg>'
            . '</trk></gpx>';
    }
}
