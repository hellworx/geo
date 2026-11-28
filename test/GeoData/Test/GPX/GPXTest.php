<?php

namespace Tests\GeoData\GPX;

use GeoData\Exception\ParseException;
use GeoData\Model\Extension\TrackPointExtension;
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;
use GeoData\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

class GPXTest extends TestCase
{
    private const CORE = 'http://www.topografix.com/GPX/1/1';
    private const TPX = 'http://www.garmin.com/xmlschemas/TrackPointExtension/v1';

    private GPXReader $reader;
    private GPXWriter $writer;

    protected function setUp(): void
    {
        $this->reader = new GPXReader();
        $this->writer = new GPXWriter();
    }

    public function testReadsCompleteCoreDocument(): void
    {
        $document = $this->reader->readString($this->coreDocument());

        $this->assertSame('1.1', $document->getVersion());
        $this->assertSame('GeoData tests', $document->getCreator());

        $metadata = $document->getMetadata();
        $this->assertNotNull($metadata);
        $this->assertSame('Sample', $metadata->getName());
        $this->assertSame('Description', $metadata->getDescription());
        $this->assertSame('Jane Doe', $metadata->getAuthor()?->getName());
        $this->assertSame('jane@example.com', $metadata->getAuthor()?->getEmail());
        $this->assertSame('Hellworx', $metadata->getCopyright()?->getAuthor());
        $this->assertSame('2026', $metadata->getCopyright()?->getYear());
        $this->assertCount(1, $metadata->getLinks());
        $this->assertSame('https://example.com', $metadata->getLinks()[0]->getHref());
        $this->assertSame('2026-01-02T03:04:05Z', $metadata->getTime()?->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame('test, gpx', $metadata->getKeywords());
        $this->assertNotNull($metadata->getBounds());
        $this->assertSame(50.0, $metadata->getBounds()?->getMinLatitude());

        $this->assertCount(1, $document->getWaypoints());
        $waypoint = $document->getWaypoints()[0];
        $this->assertSame('Waypoint', $waypoint->getName());
        $this->assertSame(100.0, $waypoint->getPosition()->getAltitude());
        $this->assertSame('3d', $waypoint->getFix());
        $this->assertSame(9, $waypoint->getSatellites());
        $this->assertSame(0.9, $waypoint->getHdop());
        $this->assertSame(1023, $waypoint->getDgpsStationId());

        $this->assertCount(1, $document->getRoutes());
        $route = $document->getRoutes()[0];
        $this->assertSame('Route', $route->getName());
        $this->assertSame(1, $route->getNumber());
        $this->assertCount(1, $route->getPoints());

        $this->assertCount(1, $document->getTracks());
        $track = $document->getTracks()[0];
        $this->assertSame('Track', $track->getName());
        $this->assertCount(2, $track->getSegments());
        $this->assertCount(1, $track->getSegments()[0]->getPoints());
        $this->assertCount(1, $track->getSegments()[1]->getPoints());
        $this->assertSame(200.0, $track->getSegments()[0]->getPoints()[0]->getPosition()->getAltitude());
    }

    public function testReadsGarminExtensionsWithArbitraryPrefix(): void
    {
        $document = $this->reader->readString($this->extensionDocument());

        $track = $document->getTracks()[0];
        $point = $track->getSegments()[0]->getPoints()[0];

        $this->assertSame(2, $point->getExtensions()->count());
        $garmin = $point->getExtensions()->findByNamespace(self::TPX);
        $this->assertCount(1, $garmin);
        $this->assertSame('148', $garmin[0]->findChild('hr')?->getText());
        $this->assertSame('86', $garmin[0]->findChild('cad')?->getText());

        $custom = $point->getExtensions()->findByNamespace('urn:custom');
        $this->assertCount(1, $custom);
        $this->assertSame('250', $custom[0]->getText());
        $this->assertSame('1', $custom[0]->getAttribute('unit'));

        $metadata = $document->getMetadata();
        $this->assertNotNull($metadata);
        $this->assertSame(1, $metadata->getExtensions()->count());
        $this->assertSame('v', $metadata->getExtensions()->first()?->findChild('child')?->getText());
    }

    public function testExtensionRoundTripPreservesNamespacesAndValues(): void
    {
        $first = $this->reader->readString($this->extensionDocument());
        $xml = $this->writer->writeString($first);

        $this->assertStringContainsString('xmlns:ns3', $xml);
        $this->assertStringContainsString('ns3:hr', $xml);

        $second = $this->reader->readString($xml);
        $point = $second->getTracks()[0]->getSegments()[0]->getPoints()[0];

        $this->assertSame(2, $point->getExtensions()->count());
        $garmin = $point->getExtensions()->findByNamespace(self::TPX);
        $this->assertCount(1, $garmin);
        $this->assertSame('148', $garmin[0]->findChild('hr')?->getText());
        $this->assertSame('250', $point->getExtensions()->findByNamespace('urn:custom')[0]->getText());
    }

    public function testWriteThenReadKeepsCoreDocument(): void
    {
        $first = $this->reader->readString($this->coreDocument());
        $second = $this->reader->readString($this->writer->writeString($first));

        $this->assertSame('Sample', $second->getMetadata()?->getName());
        $this->assertSame('jane@example.com', $second->getMetadata()?->getAuthor()?->getEmail());
        $this->assertSame('2026-01-02T03:04:05Z', $second->getMetadata()?->getTime()?->format('Y-m-d\TH:i:s\Z'));
        $this->assertCount(1, $second->getWaypoints());
        $this->assertCount(1, $second->getRoutes());
        $this->assertCount(1, $second->getTracks());
        $this->assertCount(2, $second->getTracks()[0]->getSegments());
        $this->assertSame(100.0, $second->getWaypoints()[0]->getPosition()->getAltitude());
        $this->assertSame(9, $second->getWaypoints()[0]->getSatellites());
        $this->assertSame(1023, $second->getWaypoints()[0]->getDgpsStationId());
    }

    public function testSubSecondTimeRoundTrip(): void
    {
        $document = new \GeoData\Model\Document();
        $track = new Track();
        $segment = new TrackSegment();
        $point = new TrackPoint(new Position(1.0, 2.0));
        $point->setTime(new \DateTimeImmutable('2026-01-02T03:04:05.102300Z'));
        $segment->addPoint($point);
        $track->addSegment($segment);
        $document->addTrack($track);

        $xml = $this->writer->writeString($document);
        $this->assertStringContainsString('2026-01-02T03:04:05.1023Z', $xml);

        $reloaded = $this->reader->readString($xml);
        $this->assertSame('102300', $reloaded->getTracks()[0]->getSegments()[0]->getPoints()[0]->getTime()?->format('u'));
    }

    public function testWritesWaypointWithNullableFieldsOmitted(): void
    {
        $document = new \GeoData\Model\Document();
        $document->addWaypoint(new Waypoint(new Position(19.9449799, 50.0646501)));

        $xml = $this->writer->writeString($document);

        $this->assertStringContainsString('lat="50.0646501"', $xml);
        $this->assertStringContainsString('lon="19.9449799"', $xml);
        $this->assertStringNotContainsString('<ele>', $xml);
        $this->assertStringNotContainsString('<time>', $xml);
    }

    public function testWritesFile(): void
    {
        $document = $this->reader->readString($this->coreDocument());
        $path = tempnam(sys_get_temp_dir(), 'geodata-gpx-');
        $this->assertNotFalse($path);

        try {
            $this->writer->writeFile($document, $path);
            $reloaded = $this->reader->readFile($path);
            $this->assertSame('Sample', $reloaded->getMetadata()?->getName());
        } finally {
            unlink($path);
        }
    }

    public function testRejectsDoctype(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<!DOCTYPE gpx [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>' .
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><metadata><name>&xxe;</name></metadata></gpx>'
        );
    }

    public function testRejectsMissingRoot(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<notgpx/>');
    }

    public function testRejectsMissingLatitude(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lon="1"/></gpx>'
        );
    }

    public function testRejectsInvalidTime(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><time>not-a-time</time></wpt></gpx>'
        );
    }

    public function testRejectsUnexpectedEndOfDocument(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><trk>');
    }

    public function testEmptyTrackAndSegmentAreKept(): void
    {
        $document = $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><trk><trkseg/></trk></gpx>'
        );

        $this->assertCount(1, $document->getTracks());
        $this->assertCount(1, $document->getTracks()[0]->getSegments());
        $this->assertSame([], $document->getTracks()[0]->getSegments()[0]->getPoints());
    }

    public function testStravaAndCluetrustStyleExtensionsArePreserved(): void
    {
        $xml = '<gpx version="1.1" creator="Strava" xmlns="http://www.topografix.com/GPX/1/1"'
            . ' xmlns:clue="http://www.cluetrust.com/XML/GPXDATA/1/0" xmlns:g="urn:general">'
            . '<trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<clue:distance>123.4</clue:distance>'
            . '<clue:cadence>80</clue:cadence>'
            . '<g:power>250</g:power>'
            . '</extensions></trkpt></trkseg></trk></gpx>';

        $document = $this->reader->readString($xml);
        $point = $document->getTracks()[0]->getSegments()[0]->getPoints()[0];
        $this->assertSame(3, $point->getExtensions()->count());
        $this->assertSame('123.4', $point->getExtensions()->findByNamespace('http://www.cluetrust.com/XML/GPXDATA/1/0')[0]->getText());

        $roundTripped = $this->reader->readString($this->writer->writeString($document));
        $point = $roundTripped->getTracks()[0]->getSegments()[0]->getPoints()[0];
        $this->assertSame(3, $point->getExtensions()->count());
        $this->assertSame('250', $point->getExtensions()->findByNamespace('urn:general')[0]->getText());
    }

    public function testGarminSensorExtensionCodecAndFactory(): void
    {
        $extension = TrackPointExtension::create(148, 86, 21.5);
        $this->assertSame('148', $extension->findChild('hr')?->getText());
        $this->assertSame(148, TrackPointExtension::heartRate($extension));
        $this->assertSame(86, TrackPointExtension::cadence($extension));
        $this->assertSame(21.5, TrackPointExtension::temperature($extension));

        $point = $this->reader->readString($this->extensionDocument())
            ->getTracks()[0]->getSegments()[0]->getPoints()[0];
        $parsed = TrackPointExtension::findIn($point->getExtensions());
        $this->assertNotNull($parsed);
        $this->assertSame(148, TrackPointExtension::heartRate($parsed));
    }

    public function testAuthorLinksArePreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><metadata><author>'
            . '<name>Jane</name><link href="https://example.com/jane"><text>Jane</text><type>text/html</type></link>'
            . '</author></metadata></gpx>';

        $document = $this->reader->readString($xml);
        $author = $document->getMetadata()?->getAuthor();
        $this->assertNotNull($author);
        $this->assertCount(1, $author->getLinks());
        $this->assertSame('https://example.com/jane', $author->getLinks()[0]->getHref());
        $this->assertSame('Jane', $author->getLinks()[0]->getText());
        $this->assertSame('text/html', $author->getLinks()[0]->getType());

        $roundTripped = $this->reader->readString($this->writer->writeString($document));
        $author = $roundTripped->getMetadata()?->getAuthor();
        $this->assertNotNull($author);
        $this->assertCount(1, $author->getLinks());
        $this->assertSame('https://example.com/jane', $author->getLinks()[0]->getHref());
    }

    public function testMixedContentExtensionsRoundTripWithoutInjectedWhitespace(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><trk><trkseg><trkpt lat="1" lon="2">'
            . '<extensions><c:note xmlns:c="urn:c">before<c:child/>after</c:note></extensions>'
            . '</trkpt></trkseg></trk></gpx>';

        $document = $this->reader->readString($xml);
        $note = $document->getTracks()[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertNotNull($note);
        $this->assertSame('before', $note->getChildren()[0]);
        $this->assertSame('after', $note->getChildren()[2]);

        $roundTripped = $this->reader->readString($this->writer->writeString($document));
        $note = $roundTripped->getTracks()[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertNotNull($note);
        $this->assertCount(3, $note->getChildren());
        $this->assertSame('before', $note->getChildren()[0]);
        $this->assertSame('after', $note->getChildren()[2]);
        $this->assertSame('beforeafter', $note->getText());
    }

    public function testQNameAttributeNamespaceDeclarationIsPreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<c:item xmlns:c="urn:c" xmlns:t="urn:type" xsi:type="t:Thing">value</c:item>'
            . '</extensions></trkpt></trkseg></trk></gpx>';

        $document = $this->reader->readString($xml);
        $written = $this->writer->writeString($document);
        $this->assertStringContainsString('xmlns:t="urn:type"', $written);
        $this->assertStringContainsString('xsi:type="t:Thing"', $written);

        $roundTripped = $this->reader->readString($written);
        $item = $roundTripped->getTracks()[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertNotNull($item);
        $this->assertSame('t:Thing', $item->getAttribute('type', 'http://www.w3.org/2001/XMLSchema-instance'));
    }

    public function testForeignNamespaceElementsAreIgnoredAsCoreData(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '" xmlns:f="urn:foreign">'
            . '<f:wpt lat="1" lon="2"/><f:metadata><f:name>Nope</f:name></f:metadata></gpx>';

        $document = $this->reader->readString($xml);
        $this->assertSame([], $document->getWaypoints());
        $this->assertNull($document->getMetadata());
    }

    public function testRejectsInvalidVersionAndCreator(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<gpx version="1.0" creator="x" xmlns="' . self::CORE . '"/>');
    }

    public function testRejectsMissingCreator(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<gpx version="1.1" xmlns="' . self::CORE . '"/>');
    }

    public function testRejectsOutOfRangeCoordinatesAsParseException(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="100" lon="2"/></gpx>'
        );
    }

    public function testRejectsFractionalIntegerFields(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="1" lon="2"><sat>1.5</sat></wpt></gpx>'
        );
    }

    public function testSignificantTextWhitespaceIsPreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><name>  padded  </name><sym> flag </sym></wpt></gpx>';

        $document = $this->reader->readString($xml);
        $waypoint = $document->getWaypoints()[0];
        $this->assertSame('  padded  ', $waypoint->getName());
        $this->assertSame(' flag ', $waypoint->getSymbol());

        $roundTripped = $this->reader->readString($this->writer->writeString($document));
        $this->assertSame('  padded  ', $roundTripped->getWaypoints()[0]->getName());
    }

    public function testRejectsOutOfRangeDgpsStation(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="1" lon="2"><dgpsid>1024</dgpsid></wpt></gpx>'
        );
    }

    public function testWriterRejectsInvalidUtf8(): void
    {
        $document = new \GeoData\Model\Document();
        $waypoint = new Waypoint(new Position(1.0, 2.0));
        $waypoint->setName("\xC3\x28");
        $document->addWaypoint($waypoint);

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testInheritedQNameNamespaceIsPreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:t="urn:type">'
            . '<trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<c:item xmlns:c="urn:c" xsi:type="t:Thing">value</c:item>'
            . '</extensions></trkpt></trkseg></trk></gpx>';

        $document = $this->reader->readString($xml);
        $written = $this->writer->writeString($document);
        $this->assertStringContainsString('xmlns:t="urn:type"', $written);
        $this->assertStringContainsString('xsi:type="t:Thing"', $written);

        $roundTripped = $this->reader->readString($written);
        $item = $roundTripped->getTracks()[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertSame('t:Thing', $item?->getAttribute('type', 'http://www.w3.org/2001/XMLSchema-instance'));
    }

    public function testWriterRejectsInvalidXmlCharacters(): void
    {
        $document = new \GeoData\Model\Document();
        $waypoint = new Waypoint(new Position(1.0, 2.0));
        $waypoint->setName("bad\x01value");
        $document->addWaypoint($waypoint);

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testWriterRejectsNonGpx11Version(): void
    {
        $document = new \GeoData\Model\Document();
        $document->setVersion('1.0');

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testRejectsLongitude180(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="1" lon="180"/></gpx>'
        );
    }

    public function testWriterRejectsLongitude180(): void
    {
        $document = new \GeoData\Model\Document();
        $document->addWaypoint(new Waypoint(new Position(180.0, 1.0)));

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testRejectsInvalidCalendarDate(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><time>2026-02-30T00:00:00Z</time></wpt></gpx>'
        );
    }

    public function testPreservesFractionalSecondPrecision(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><time>2026-01-01T00:00:00.123456789Z</time></wpt></gpx>';

        $document = $this->reader->readString($xml);
        $this->assertSame(
            '2026-01-01T00:00:00.123456789Z',
            $document->getWaypoints()[0]->getTimeString()
        );
        $this->assertStringContainsString(
            '<time>2026-01-01T00:00:00.123456789Z</time>',
            $this->writer->writeString($document)
        );
    }

    public function testRejectsOversizedIntegerFields(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<rte><number>999999999999999999999999</number></rte></gpx>'
        );
    }

    public function testRejectsTrailingContent(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"/><extra/>');
    }

    public function testRejectsInvalidFixAndMagneticVariation(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="1" lon="2"><fix>invalid</fix></wpt></gpx>'
        );
    }

    public function testRejectsOutOfRangeMagneticVariation(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="1" lon="2"><magvar>360</magvar></wpt></gpx>'
        );
    }

    public function testWritesTinyNonzeroNumbers(): void
    {
        $document = new \GeoData\Model\Document();
        $document->addWaypoint(new Waypoint(new Position(1e-40, 2.0)));

        $xml = $this->writer->writeString($document);
        $this->assertMatchesRegularExpression('/lon="0\.0+1"/', $xml);
        $this->assertStringNotContainsString('lon="0"', $xml);
    }

    public function testExtensionPrefixCollisionProducesWellFormedXml(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><extensions>'
            . '<root xmlns="urn:a" xmlns:ns1="urn:b" ns1:kind="x"/>'
            . '</extensions></gpx>';

        $document = $this->reader->readString($xml);
        $written = $this->writer->writeString($document);

        // Re-reading proves the output is well formed and namespace-correct.
        $roundTripped = $this->reader->readString($written);
        $root = $roundTripped->getExtensions()->first();
        $this->assertNotNull($root);
        $this->assertSame('urn:a', $root->getNamespace());
        $this->assertSame('x', $root->getAttribute('kind', 'urn:b'));
    }

    public function testNamespaceAttributeSharingDefaultNamespaceStaysValid(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><extensions>'
            . '<e xmlns="urn:a" xmlns:q="urn:a" q:k="1">v</e>'
            . '</extensions></gpx>';

        $document = $this->reader->readString($xml);
        $written = $this->writer->writeString($document);

        $roundTripped = $this->reader->readString($written);
        $element = $roundTripped->getExtensions()->first();
        $this->assertNotNull($element);
        $this->assertSame('urn:a', $element->getNamespace());
        $this->assertSame('1', $element->getAttribute('k', 'urn:a'));
    }

    public function testNoNamespaceExtensionKeepsEmptyNamespace(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><extensions>'
            . '<plain xmlns="">v</plain>'
            . '</extensions></gpx>';

        $document = $this->reader->readString($xml);
        $written = $this->writer->writeString($document);
        $this->assertStringContainsString('<plain xmlns="">v</plain>', $written);

        $element = $this->reader->readString($written)->getExtensions()->first();
        $this->assertNotNull($element);
        $this->assertSame('', $element->getNamespace());
        $this->assertSame('v', $element->getText());
    }

    public function testWriterIsReusableAfterValidationFailure(): void
    {
        $invalid = new \GeoData\Model\Document();
        // GPX forbids longitude 180 exactly, so this fails during writing.
        $invalid->addWaypoint(new Waypoint(new Position(180.0, 2.0)));

        try {
            $this->writer->writeString($invalid);
            $this->fail('Expected a validation failure.');
        } catch (\InvalidArgumentException) {
            // Expected.
        }

        $valid = new \GeoData\Model\Document();
        $valid->addWaypoint(new Waypoint(new Position(1.0, 2.0)));
        $output = $this->writer->writeString($valid);
        $this->assertStringContainsString('lon="1.0"', $output);
    }

    public function testWriterRejectsNestedRoute(): void
    {
        $this->writer->startString();
        $this->writer->startRoute(new \GeoData\Model\GPS\Route());

        $this->expectException(\LogicException::class);
        $this->writer->startRoute(new \GeoData\Model\GPS\Route());
    }

    public function testWriterRejectsTrackInsideRoute(): void
    {
        $this->writer->startString();
        $this->writer->startRoute(new \GeoData\Model\GPS\Route());

        $this->expectException(\LogicException::class);
        $this->writer->startTrack(new Track());
    }

    public function testWriterRejectsDuplicateRootExtensions(): void
    {
        $this->writer->startString();
        $this->writer->writeExtensions(new \GeoData\Model\Extension\ExtensionBag());

        $this->expectException(\LogicException::class);
        $this->writer->writeExtensions(new \GeoData\Model\Extension\ExtensionBag());
    }

    public function testRejectsPartialEmail(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<metadata><author><email id="a"/></author></metadata></gpx>'
        );
    }

    public function testWriterRejectsPartialEmail(): void
    {
        $document = new \GeoData\Model\Document();
        $metadata = new \GeoData\Model\Metadata();
        $metadata->setAuthor(new \GeoData\Model\Person(null, 'a', null));
        $document->setMetadata($metadata);

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    private function coreDocument(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="GeoData tests" xmlns="http://www.topografix.com/GPX/1/1">
  <metadata>
    <name>Sample</name>
    <desc>Description</desc>
    <author>
      <name>Jane Doe</name>
      <email id="jane" domain="example.com"/>
      <link href="https://example.com/jane"><text>Jane</text></link>
    </author>
    <copyright author="Hellworx">
      <year>2026</year>
      <license>https://opensource.org/license/mit/</license>
    </copyright>
    <link href="https://example.com"><text>Example</text><type>text/html</type></link>
    <time>2026-01-02T03:04:05Z</time>
    <keywords>test, gpx</keywords>
    <bounds minlat="50.0" minlon="19.0" maxlat="51.0" maxlon="20.0"/>
  </metadata>
  <wpt lat="50.0" lon="19.0">
    <ele>100.0</ele>
    <time>2026-01-02T03:04:05Z</time>
    <magvar>1.5</magvar>
    <geoidheight>2.5</geoidheight>
    <name>Waypoint</name>
    <cmt>Comment</cmt>
    <desc>Description</desc>
    <src>Source</src>
    <link href="https://example.com/wpt"><text>Wpt</text></link>
    <sym>Flag</sym>
    <type>POI</type>
    <fix>3d</fix>
    <sat>9</sat>
    <hdop>0.9</hdop>
    <vdop>1.1</vdop>
    <pdop>1.2</pdop>
    <ageofdgpsdata>4.0</ageofdgpsdata>
    <dgpsid>1023</dgpsid>
  </wpt>
  <rte>
    <name>Route</name>
    <cmt>Route comment</cmt>
    <desc>Route description</desc>
    <src>Route source</src>
    <link href="https://example.com/rte"><text>Rte</text></link>
    <number>1</number>
    <type>cycling</type>
    <rtept lat="50.1" lon="19.1"><ele>101.0</ele></rtept>
  </rte>
  <trk>
    <name>Track</name>
    <cmt>Track comment</cmt>
    <desc>Track description</desc>
    <src>Track source</src>
    <link href="https://example.com/trk"><text>Trk</text></link>
    <number>2</number>
    <type>running</type>
    <trkseg>
      <trkpt lat="50.2" lon="19.2"><ele>200.0</ele><time>2026-01-02T03:04:06Z</time></trkpt>
    </trkseg>
    <trkseg>
      <trkpt lat="50.3" lon="19.3"><ele>300.0</ele><time>2026-01-02T03:04:07Z</time></trkpt>
    </trkseg>
  </trk>
</gpx>
XML;
    }

    private function extensionDocument(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="Garmin"
     xmlns="http://www.topografix.com/GPX/1/1"
     xmlns:ns3="http://www.garmin.com/xmlschemas/TrackPointExtension/v1"
     xmlns:custom="urn:custom">
  <metadata>
    <name>Vendor</name>
    <extensions>
      <custom:meta a="1"><custom:child>v</custom:child></custom:meta>
    </extensions>
  </metadata>
  <trk>
    <name>Track</name>
    <trkseg>
      <trkpt lat="1.0" lon="2.0">
        <ele>3.0</ele>
        <time>2026-01-02T03:04:05Z</time>
        <extensions>
          <ns3:TrackPointExtension>
            <ns3:hr>148</ns3:hr>
            <ns3:cad>86</ns3:cad>
          </ns3:TrackPointExtension>
          <custom:power unit="1">250</custom:power>
        </extensions>
      </trkpt>
    </trkseg>
  </trk>
</gpx>
XML;
    }

    public function testAcceptsMinus180LongitudeAndBounds(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<metadata><bounds minlat="-90" minlon="-180" maxlat="90" maxlon="179"/></metadata>'
            . '<wpt lat="2" lon="-180"/></gpx>';

        $document = $this->reader->readString($xml);
        $this->assertSame(-180.0, $document->getWaypoints()[0]->getPosition()->getLongitude());
        $this->assertSame(-180.0, $document->getMetadata()?->getBounds()?->getMinLongitude());

        $written = $this->writer->writeString($document);
        $this->assertStringContainsString('lon="-180.0"', $written);
        $this->assertStringContainsString('minlon="-180.0"', $written);
        $this->assertSame(-180.0, $this->reader->readString($written)->getWaypoints()[0]->getPosition()->getLongitude());
    }

    public function testRejects180LongitudeOnReadAndWrite(): void
    {
        try {
            $this->reader->readString(
                '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><wpt lat="1" lon="180"/></gpx>'
            );
            $this->fail('the reader must reject longitude 180');
        } catch (ParseException $exception) {
            $this->assertStringContainsString('[-180, 180)', $exception->getMessage());
        }

        $document = new \GeoData\Model\Document();
        $document->addWaypoint(new Waypoint(new Position(180.0, 1.0)));
        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testStartIsReusableAfterAnInvalidCreator(): void
    {
        try {
            $this->writer->startString("\x01");
            $this->fail('an invalid creator must be rejected');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('creator', $exception->getMessage());
        }

        $this->writer->startString('valid');
        $output = $this->writer->end();
        $this->assertStringContainsString('creator="valid"', (string) $output);
    }

    public function testTimeStringMustBeAnXmlDateTime(): void
    {
        $point = new Waypoint(new Position(1.0, 2.0));
        $metadata = new \GeoData\Model\Metadata();

        foreach (['not-a-time', '2026-01-02', '2026-02-30T03:04:05Z', "\x01"] as $value) {
            foreach ([$point, $metadata] as $target) {
                try {
                    $target->setTimeString($value);
                    $this->fail('the time string "' . $value . '" must be rejected');
                } catch (\InvalidArgumentException $exception) {
                    $this->assertStringContainsString('time string', $exception->getMessage());
                }
            }
        }

        $point->setTimeString('2026-01-02T03:04:05.123456789Z');
        $this->assertSame('2026-01-02T03:04:05.123456789Z', $point->getTimeString());
    }
}
