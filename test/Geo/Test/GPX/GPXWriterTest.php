<?php

namespace Tests\Geo\GPX;

use Geo\Exception\GeoException;
use Geo\Exception\InvalidArgumentException;
use Geo\Exception\LogicException;
use Geo\GPX\GPXReader;
use Geo\GPX\GPXWriter;
use Geo\Model\Document;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\XmlElement;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Geometry\Position;
use Geo\Model\Metadata;
use Geo\Model\Metadata\Bounds;
use Geo\Model\Metadata\Copyright;
use Geo\Model\Metadata\Link;
use Geo\Model\Metadata\Person;
use PHPUnit\Framework\TestCase;
use Tests\Geo\Support\XmlSchemas;

final class GPXWriterTest extends TestCase
{
    private const CORE = 'http://www.topografix.com/GPX/1/1';
    private const GARMIN = 'http://www.garmin.com/xmlschemas/TrackPointExtension/v1';

    private GPXReader $reader;
    private GPXWriter $writer;

    protected function setUp(): void
    {
        $this->reader = new GPXReader();
        $this->writer = new GPXWriter();
    }

    public function testWriteThenReadKeepsCoreDocument(): void
    {
        $first = $this->reader->readString($this->coreDocument());
        $second = $this->reader->readString($this->writer->writeString($first));

        $this->assertSame('Sample', $second->getMetadata()?->getName());
        $this->assertSame('jane@example.com', $second->getMetadata()?->getAuthor()?->getEmail());
        $this->assertSame('2026-01-02T03:04:05Z', $second->getMetadata()?->getTimeString());
        $waypoints = $this->waypoints($second);
        $this->assertCount(1, $waypoints);
        $this->assertSame(100.0, $waypoints[0]->getPosition()->getAltitude());
        $this->assertSame(9, $waypoints[0]->getSatellites());
        $this->assertSame(1023, $waypoints[0]->getDgpsStationId());
        $this->assertCount(1, $this->routes($second));
        $tracks = $this->tracks($second);
        $this->assertCount(1, $tracks);
        $this->assertCount(2, $tracks[0]->getSegments());
    }

    public function testExtensionRoundTripPreservesNamespacesAndValues(): void
    {
        $first = $this->reader->readString($this->extensionDocument());
        $xml = $this->writer->writeString($first);

        $this->assertStringContainsString('xmlns:ns3', $xml);
        $this->assertStringContainsString('ns3:hr', $xml);

        $second = $this->reader->readString($xml);
        $point = $this->tracks($second)[0]->getSegments()[0]->getPoints()[0];

        $this->assertSame(2, $point->getExtensions()->count());
        $garmin = $point->getExtensions()->findByNamespace(self::GARMIN);
        $this->assertCount(1, $garmin);
        $this->assertSame('148', $garmin[0]->findChild('hr')?->getText());
        $this->assertSame('250', $point->getExtensions()->findByNamespace('urn:custom')[0]->getText());
    }

    public function testSubSecondTimeRoundTrip(): void
    {
        $document = new Document();
        $track = new Track();
        $segment = new TrackSegment();
        $point = new TrackPoint(new Position(1.0, 2.0));
        $point->setTime(new \DateTimeImmutable('2026-01-02T03:04:05.102300Z'));
        $segment->addPoint($point);
        $track->addSegment($segment);
        $document->addFeature($track);

        $xml = $this->writer->writeString($document);
        $this->assertStringContainsString('2026-01-02T03:04:05.1023Z', $xml);

        $reloaded = $this->reader->readString($xml);
        $this->assertSame(
            '102300',
            $this->tracks($reloaded)[0]->getSegments()[0]->getPoints()[0]->getTime()?->format('u')
        );
    }

    public function testWritesWaypointWithNullableFieldsOmitted(): void
    {
        $document = new Document();
        $document->addFeature(new Waypoint(new Position(19.9449799, 50.0646501)));

        $xml = $this->writer->writeString($document);

        $this->assertStringContainsString('lat="50.0646501"', $xml);
        $this->assertStringContainsString('lon="19.9449799"', $xml);
        $this->assertStringNotContainsString('<ele>', $xml);
        $this->assertStringNotContainsString('<time>', $xml);
    }

    public function testWritesFile(): void
    {
        $document = $this->reader->readString($this->coreDocument());
        $path = tempnam(sys_get_temp_dir(), 'geo-gpx-');
        $this->assertNotFalse($path);

        try {
            $this->writer->writeFile($document, $path);
            $reloaded = $this->reader->readFile($path);
            $this->assertSame('Sample', $reloaded->getMetadata()?->getName());
        } finally {
            unlink($path);
        }
    }

    public function testFailedWritePreservesExistingFile(): void
    {
        $document = $this->reader->readString($this->coreDocument());
        $path = tempnam(sys_get_temp_dir(), 'geo-gpx-');
        $this->assertNotFalse($path);

        try {
            $this->writer->writeFile($document, $path);
            $before = file_get_contents($path);
            $this->assertIsString($before);

            $invalid = new Document();
            $waypoint = new Waypoint(new Position(1.0, 2.0));
            $waypoint->setName("\xC3\x28");
            $invalid->addFeature($waypoint);

            try {
                $this->writer->writeFile($invalid, $path);
                $this->fail('Expected the invalid document to be rejected.');
            } catch (InvalidArgumentException) {
            }

            $this->assertSame($before, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function testIncrementalWriteReplacesFileOnlyAtEnd(): void
    {
        $document = $this->reader->readString($this->coreDocument());
        $path = tempnam(sys_get_temp_dir(), 'geo-gpx-');
        $this->assertNotFalse($path);

        try {
            $this->writer->writeFile($document, $path);
            $before = file_get_contents($path);

            $this->writer->start($path);
            $this->writer->writeWaypoint(new Waypoint(new Position(1.0, 2.0)));
            $this->assertSame($before, file_get_contents($path));

            $this->writer->end();
            $reloaded = $this->reader->readFile($path);
            $this->assertCount(1, $this->waypoints($reloaded));
        } finally {
            unlink($path);
        }
    }

    public function testWriterOutputValidatesAgainstGpxSchema(): void
    {
        $document = $this->reader->readString($this->coreDocument());

        $this->assertSame([], XmlSchemas::errors($this->writer->writeString($document), XmlSchemas::gpx()));
    }

    public function testWritesTinyNonzeroNumbers(): void
    {
        $document = new Document();
        $document->addFeature(new Waypoint(new Position(1e-40, 2.0)));

        $xml = $this->writer->writeString($document);
        $this->assertMatchesRegularExpression('/lon="0\.0+1"/', $xml);
        $this->assertStringNotContainsString('lon="0"', $xml);
    }

    public function testWriterRejectsInvalidUtf8(): void
    {
        $document = new Document();
        $waypoint = new Waypoint(new Position(1.0, 2.0));
        $waypoint->setName("\xC3\x28");
        $document->addFeature($waypoint);

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testWriterRejectsInvalidXmlCharacters(): void
    {
        $document = new Document();
        $waypoint = new Waypoint(new Position(1.0, 2.0));
        $waypoint->setName("bad\x01value");
        $document->addFeature($waypoint);

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testWriterRejectsNonGpx11VersionAndLongitude180(): void
    {
        $document = new Document();
        $document->setVersion('1.0');
        $document->addFeature(new Waypoint(new Position(1.0, 2.0)));

        try {
            $this->writer->writeString($document);
            $this->fail('version 1.0 must be rejected');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('1.1', $exception->getMessage());
        }

        $document->setVersion('1.1');
        $document->setFeatures([new Waypoint(new Position(180.0, 1.0))]);

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testWriterIsReusableAfterValidationFailure(): void
    {
        $invalid = new Document();
        $invalid->addFeature(new Waypoint(new Position(180.0, 2.0)));

        try {
            $this->writer->writeString($invalid);
            $this->fail('Expected a validation failure.');
        } catch (InvalidArgumentException) {
            // Expected.
        }

        $valid = new Document();
        $valid->addFeature(new Waypoint(new Position(1.0, 2.0)));
        $this->assertStringContainsString('lon="1.0"', $this->writer->writeString($valid));
    }

    public function testWriterRejectsNestedRouteAndTrack(): void
    {
        $this->writer->startString();
        $this->writer->startRoute(new Route());

        try {
            $this->writer->startRoute(new Route());
            $this->fail('nested route must be rejected');
        } catch (LogicException) {
            // Expected.
        }

        $this->expectException(LogicException::class);
        $this->writer->startTrack(new Track());
    }

    public function testWriterRejectsDuplicateRootExtensions(): void
    {
        $this->writer->startString();
        $this->writer->writeExtensions(new ExtensionBag());

        $this->expectException(LogicException::class);
        $this->writer->writeExtensions(new ExtensionBag());
    }

    public function testWriterRejectsPartialEmail(): void
    {
        $document = new Document();
        $metadata = new Metadata();
        $metadata->setAuthor(new Person(null, 'a', null));
        $document->setMetadata($metadata);

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testNamespacePrefixCollisionAndInheritedQNameStayWellFormed(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:t="urn:type">'
            . '<extensions><root xmlns="urn:a" xmlns:ns1="urn:b" ns1:kind="x"/></extensions>'
            . '<trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<c:item xmlns:c="urn:c" xsi:type="t:Thing">value</c:item>'
            . '</extensions></trkpt></trkseg></trk></gpx>';

        $document = $this->reader->readString($xml);
        $written = $this->writer->writeString($document);
        $roundTripped = $this->reader->readString($written);

        $this->assertSame('urn:a', $roundTripped->getExtensions()->first()?->getNamespace());
        $this->assertSame('x', $roundTripped->getExtensions()->first()?->getAttribute('kind', 'urn:b'));
        $item = $this->tracks($roundTripped)[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertSame('t:Thing', $item?->getAttribute('type', 'http://www.w3.org/2001/XMLSchema-instance'));
    }

    public function testNoNamespaceExtensionKeepsEmptyNamespace(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><extensions>'
            . '<plain xmlns="">v</plain>'
            . '</extensions></gpx>';

        $written = $this->writer->writeString($this->reader->readString($xml));
        $this->assertStringContainsString('<plain xmlns="">v</plain>', $written);
    }

    public function testIncrementalOutputMatchesDocumentOutput(): void
    {
        $document = $this->sampleDocument();
        $documentOutput = $this->writer->writeString($document);

        $writer = new GPXWriter();
        $writer->startString($document->getCreator());
        $this->writeIncrementally($writer, $document);

        $this->assertSame($documentOutput, $writer->end());
    }

    public function testAppliesReaderEventsAndRoundTrips(): void
    {
        $source = $this->tempFile('source');
        file_put_contents($source, $this->writer->writeString($this->sampleDocument()));
        $target = $this->tempFile('target');

        $writer = new GPXWriter();
        $writer->start($target, 'Geo tests');
        foreach ($this->reader->stream($source) as $event) {
            $writer->apply($event);
        }
        $this->assertNull($writer->end());

        $document = $this->reader->readFile($target);
        $this->assertSame('Geo tests', $document->getCreator());
        $this->assertSame('Sample', $document->getMetadata()?->getName());
        $this->assertCount(1, $this->waypoints($document));
        $this->assertCount(2, $this->routes($document)[0]->getPoints());
        $tracks = $this->tracks($document);
        $this->assertCount(2, $tracks[0]->getSegments());
        $this->assertSame(
            self::GARMIN,
            $tracks[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first()?->getNamespace()
        );
        $this->assertSame('urn:example', $document->getExtensions()->first()?->getNamespace());
    }

    public function testStreamCopyMatchesDocumentWriterOutput(): void
    {
        $source = $this->tempFile('source');
        file_put_contents($source, $this->writer->writeString($this->sampleDocument()));

        $writer = new GPXWriter();
        $writer->startString('Geo tests');
        foreach ($this->reader->stream($source) as $event) {
            $writer->apply($event);
        }

        $this->assertSame((string) file_get_contents($source), (string) $writer->end());
    }

    public function testRejectsPointOutsideOpenSegmentAndOutOfOrderContent(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');
        $writer->startTrack(new Track());

        try {
            $writer->writeTrackPoint(new TrackPoint(new Position(1.0, 2.0)));
            $this->fail('a point outside a segment must be rejected');
        } catch (LogicException) {
            // Expected.
        }

        $writer->endTrack();

        $this->expectException(LogicException::class);
        $writer->writeWaypoint(new Waypoint(new Position(1.0, 2.0)));
    }

    public function testRejectsEndingWithUnclosedElementsAndUnknownEvents(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');
        $writer->startTrack(new Track());
        $writer->startSegment();

        try {
            $writer->end();
            $this->fail('unclosed elements must be rejected');
        } catch (LogicException) {
            // Expected.
        }

        $writer = new GPXWriter();
        $writer->startString('x');

        try {
            $writer->apply(['event' => 'bogus', 'value' => null]);
            $this->fail('unknown events must be rejected');
        } catch (GeoException) {
            // Expected.
        }

        $this->expectException(GeoException::class);
        $writer->apply(['event' => GPXReader::WAYPOINT, 'value' => new Track()]);
    }

    public function testRejectsSecondDocumentUntilEndedAndOperationsWithoutDocument(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');

        try {
            $writer->startString('y');
            $this->fail('a second document must be rejected');
        } catch (LogicException) {
            // Expected.
        }

        try {
            (new GPXWriter())->writeWaypoint(new Waypoint(new Position(1.0, 2.0)));
            $this->fail('writing without a document must be rejected');
        } catch (LogicException) {
            // Expected.
        }

        $this->expectException(LogicException::class);
        (new GPXWriter())->apply([
            'event' => GPXReader::WAYPOINT,
            'value' => new Waypoint(new Position(1.0, 2.0)),
        ]);
    }

    public function testStartIsReusableAfterAnInvalidCreator(): void
    {
        try {
            $this->writer->startString("\x01");
            $this->fail('an invalid creator must be rejected');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('creator', $exception->getMessage());
        }

        $this->writer->startString('valid');
        $output = $this->writer->end();
        $this->assertStringContainsString('creator="valid"', (string) $output);
    }

    public function testWriterMapsPlainGeoJsonPointToWaypoint(): void
    {
        $document = new Document();
        $document->addFeature(new \Geo\Model\Feature(new \Geo\Model\Geometry\Point(new Position(1.0, 2.0))));

        $reloaded = $this->reader->readString($this->writer->writeString($document));

        $this->assertCount(1, $this->waypoints($reloaded));
    }

    private function writeIncrementally(GPXWriter $writer, Document $document): void
    {
        $metadata = $document->getMetadata();
        if ($metadata !== null) {
            $writer->writeMetadata($metadata);
        }
        foreach ($document->getFeatures() as $feature) {
            if ($feature instanceof Waypoint) {
                $writer->writeWaypoint($feature);
            } elseif ($feature instanceof Route) {
                $writer->startRoute($feature);
                foreach ($feature->getPoints() as $point) {
                    $writer->writeRoutePoint($point);
                }
                $writer->endRoute();
            } elseif ($feature instanceof Track) {
                $writer->startTrack($feature);
                foreach ($feature->getSegments() as $segment) {
                    $writer->startSegment();
                    foreach ($segment->getPoints() as $point) {
                        $writer->writeTrackPoint($point);
                    }
                    $writer->endSegment($segment);
                }
                $writer->endTrack();
            }
        }
        $writer->writeExtensions($document->getExtensions());
    }

    private function tempFile(string $label): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-' . $label . '-');
        $this->assertNotFalse($path);
        $this->paths[] = $path;

        return $path;
    }

    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->paths = [];
    }

    private function sampleDocument(): Document
    {
        $document = new Document();
        $document->setCreator('Geo tests');
        $document->setVersion('1.1');

        $metadata = new Metadata();
        $metadata->setName('Sample');
        $metadata->setDescription('Streamed');
        $metadata->setAuthor(new Person('Jane Doe', 'jane', 'example.com'));
        $metadata->setCopyright(new Copyright('Hellworx', '2026'));
        $metadata->addLink(new Link('https://example.com', 'Example'));
        $metadata->setKeywords('test, gpx');
        $metadata->setTime(new \DateTimeImmutable('2026-01-02T03:04:05Z'));
        $metadata->setBounds(new Bounds(50.0, 19.0, 51.0, 20.0));
        $document->setMetadata($metadata);

        $document->addFeature($this->waypoint(1.0, 2.0, 'Waypoint'));

        $route = new Route();
        $route->setName('Route');
        $route->setNumber(3);
        $route->setType('exercise');
        $route->addPoint(new RoutePoint(new Position(1.0, 2.0)));
        $route->addPoint(new RoutePoint(new Position(1.5, 2.5)));
        $document->addFeature($route);

        $track = new Track();
        $track->setName('Track');
        $track->setDescription('Streamed track');
        $track->addSegment(new TrackSegment([
            $this->trackPoint(1.0, 2.0, 10.0),
            $this->trackPoint(1.5, 2.5, 12.0),
        ]));
        $track->addSegment(new TrackSegment([$this->trackPoint(2.0, 3.0, 14.0)]));
        $document->addFeature($track);

        $note = new XmlElement('urn:example', 'note');
        $note->addChild('root');
        $document->getExtensions()->add($note);

        return $document;
    }

    private function waypoint(float $longitude, float $latitude, ?string $name): Waypoint
    {
        $waypoint = new Waypoint(new Position($longitude, $latitude, 100.0));
        $waypoint->setName($name);
        $waypoint->setFix('3d');

        return $waypoint;
    }

    private function trackPoint(float $longitude, float $latitude, float $altitude): TrackPoint
    {
        $point = new TrackPoint(new Position($longitude, $latitude, $altitude));
        $point->setTime(new \DateTimeImmutable('2026-01-02T03:04:05Z'));

        $heartRate = new XmlElement(self::GARMIN, 'hr');
        $heartRate->addChild('120');
        $wrapper = new XmlElement(self::GARMIN, 'TrackPointExtension');
        $wrapper->addChild($heartRate);
        $point->getExtensions()->add($wrapper);

        return $point;
    }

    private function coreDocument(): string
    {
        return '<gpx version="1.1" creator="Geo tests" xmlns="' . self::CORE . '">'
            . '<metadata><name>Sample</name><author><name>Jane Doe</name>'
            . '<email id="jane" domain="example.com"/></author>'
            . '<time>2026-01-02T03:04:05Z</time>'
            . '<bounds minlat="50" minlon="19" maxlat="51" maxlon="20"/></metadata>'
            . '<wpt lat="50" lon="19"><ele>100</ele><name>Waypoint</name><fix>3d</fix><sat>9</sat>'
            . '<hdop>0.9</hdop><dgpsid>1023</dgpsid></wpt>'
            . '<rte><name>Route</name><number>1</number><rtept lat="50.1" lon="19.1"><ele>101</ele></rtept></rte>'
            . '<trk><name>Track</name><number>2</number>'
            . '<trkseg><trkpt lat="50.2" lon="19.2"><ele>200</ele></trkpt></trkseg>'
            . '<trkseg><trkpt lat="50.3" lon="19.3"><ele>300</ele></trkpt></trkseg></trk></gpx>';
    }

    private function extensionDocument(): string
    {
        return '<gpx version="1.1" creator="Garmin" xmlns="' . self::CORE . '"'
            . ' xmlns:ns3="http://www.garmin.com/xmlschemas/TrackPointExtension/v1"'
            . ' xmlns:custom="urn:custom"><trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<ns3:TrackPointExtension><ns3:hr>148</ns3:hr><ns3:cad>86</ns3:cad></ns3:TrackPointExtension>'
            . '<custom:power unit="1">250</custom:power>'
            . '</extensions></trkpt></trkseg></trk></gpx>';
    }

    /**
     * @return list<Waypoint>
     */
    private function waypoints(Document $document): array
    {
        return array_values(array_filter(
            $document->getFeatures(),
            static fn (object $feature): bool => $feature instanceof Waypoint
        ));
    }

    /**
     * @return list<Route>
     */
    private function routes(Document $document): array
    {
        return array_values(array_filter(
            $document->getFeatures(),
            static fn (object $feature): bool => $feature instanceof Route
        ));
    }

    /**
     * @return list<Track>
     */
    private function tracks(Document $document): array
    {
        return array_values(array_filter(
            $document->getFeatures(),
            static fn (object $feature): bool => $feature instanceof Track
        ));
    }
}
