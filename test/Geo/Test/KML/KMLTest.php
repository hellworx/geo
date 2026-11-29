<?php

namespace Tests\Geo\KML;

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
