<?php

namespace Tests\Geo\GPX;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\GPX\GPXReader;
use Geo\Model\Document;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\TrackPointExtension;
use Geo\Model\Extension\XmlElement;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

final class GPXReaderTest extends TestCase
{
    private const CORE = 'http://www.topografix.com/GPX/1/1';
    private const TPX = 'http://www.garmin.com/xmlschemas/TrackPointExtension/v1';

    private GPXReader $reader;

    protected function setUp(): void
    {
        $this->reader = new GPXReader();
    }

    public function testReadsCompleteCoreDocument(): void
    {
        $document = $this->reader->readString($this->coreDocument());

        $this->assertSame('1.1', $document->getVersion());
        $this->assertSame('Geo tests', $document->getCreator());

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
        $this->assertSame('2026-01-02T03:04:05Z', $metadata->getTimeString());
        $this->assertSame('2026-01-02T03:04:05', $metadata->getTime()?->format('Y-m-d\TH:i:s'));
        $this->assertSame('test, gpx', $metadata->getKeywords());
        $this->assertNotNull($metadata->getBounds());
        $this->assertSame(50.0, $metadata->getBounds()?->getMinLatitude());

        $waypoints = $this->waypoints($document);
        $this->assertCount(1, $waypoints);
        $waypoint = $waypoints[0];
        $this->assertSame('Waypoint', $waypoint->getName());
        $this->assertSame(100.0, $waypoint->getPosition()->getAltitude());
        $this->assertSame('3d', $waypoint->getFix());
        $this->assertSame(9, $waypoint->getSatellites());
        $this->assertSame(0.9, $waypoint->getHdop());
        $this->assertSame(1023, $waypoint->getDgpsStationId());

        $routes = $this->routes($document);
        $this->assertCount(1, $routes);
        $this->assertSame('Route', $routes[0]->getName());
        $this->assertSame(1, $routes[0]->getNumber());
        $this->assertCount(1, $routes[0]->getPoints());

        $tracks = $this->tracks($document);
        $this->assertCount(1, $tracks);
        $this->assertSame('Track', $tracks[0]->getName());
        $this->assertCount(2, $tracks[0]->getSegments());
        $this->assertCount(1, $tracks[0]->getSegments()[0]->getPoints());
        $this->assertCount(1, $tracks[0]->getSegments()[1]->getPoints());
        $this->assertSame(200.0, $tracks[0]->getSegments()[0]->getPoints()[0]->getPosition()->getAltitude());
    }

    public function testReadsGarminExtensionsWithArbitraryPrefix(): void
    {
        $document = $this->reader->readString($this->extensionDocument());

        $point = $this->tracks($document)[0]->getSegments()[0]->getPoints()[0];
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

    public function testStravaAndCluetrustStyleExtensionsArePreserved(): void
    {
        $xml = '<gpx version="1.1" creator="Strava" xmlns="' . self::CORE . '"'
            . ' xmlns:clue="http://www.cluetrust.com/XML/GPXDATA/1/0" xmlns:g="urn:general">'
            . '<trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<clue:distance>123.4</clue:distance>'
            . '<clue:cadence>80</clue:cadence>'
            . '<g:power>250</g:power>'
            . '</extensions></trkpt></trkseg></trk></gpx>';

        $document = $this->reader->readString($xml);
        $point = $this->tracks($document)[0]->getSegments()[0]->getPoints()[0];
        $this->assertSame(3, $point->getExtensions()->count());
        $this->assertSame(
            '123.4',
            $point->getExtensions()->findByNamespace('http://www.cluetrust.com/XML/GPXDATA/1/0')[0]->getText()
        );
    }

    public function testGarminSensorExtensionCodec(): void
    {
        $extension = TrackPointExtension::create(148, 86, 21.5);
        $this->assertSame('148', $extension->findChild('hr')?->getText());
        $this->assertSame(148, TrackPointExtension::heartRate($extension));
        $this->assertSame(86, TrackPointExtension::cadence($extension));
        $this->assertSame(21.5, TrackPointExtension::temperature($extension));

        $point = $this->tracks($this->reader->readString($this->extensionDocument()))[0]
            ->getSegments()[0]->getPoints()[0];
        $parsed = TrackPointExtension::findIn($point->getExtensions());
        $this->assertNotNull($parsed);
        $this->assertSame(148, TrackPointExtension::heartRate($parsed));
    }

    public function testTrackPointExtensionFindInIgnoresOtherLocalNames(): void
    {
        $other = new XmlElement(TrackPointExtension::NAMESPACE, 'Other', 'gpxtpx');
        $extension = TrackPointExtension::create(120);

        $bag = new ExtensionBag([$other, $extension]);

        $this->assertSame($extension, TrackPointExtension::findIn($bag));
        $this->assertNull(TrackPointExtension::findIn(new ExtensionBag([$other])));
    }

    public function testAuthorLinksArePreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><metadata><author>'
            . '<name>Jane</name><link href="https://example.com/jane"><text>Jane</text><type>text/html</type></link>'
            . '</author></metadata></gpx>';

        $author = $this->reader->readString($xml)->getMetadata()?->getAuthor();
        $this->assertNotNull($author);
        $this->assertCount(1, $author->getLinks());
        $this->assertSame('https://example.com/jane', $author->getLinks()[0]->getHref());
        $this->assertSame('Jane', $author->getLinks()[0]->getText());
        $this->assertSame('text/html', $author->getLinks()[0]->getType());
    }

    public function testMixedContentExtensionsArePreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><trk><trkseg><trkpt lat="1" lon="2">'
            . '<extensions><c:note xmlns:c="urn:c">before<c:child/>after</c:note></extensions>'
            . '</trkpt></trkseg></trk></gpx>';

        $note = $this->tracks($this->reader->readString($xml))[0]
            ->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertNotNull($note);
        $this->assertSame('before', $note->getChildren()[0]);
        $this->assertSame('after', $note->getChildren()[2]);
        $this->assertSame('beforeafter', $note->getText());
    }

    public function testQNameAttributeNamespaceDeclarationIsPreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<trk><trkseg><trkpt lat="1" lon="2"><extensions>'
            . '<c:item xmlns:c="urn:c" xmlns:t="urn:type" xsi:type="t:Thing">value</c:item>'
            . '</extensions></trkpt></trkseg></trk></gpx>';

        $item = $this->tracks($this->reader->readString($xml))[0]
            ->getSegments()[0]->getPoints()[0]->getExtensions()->first();
        $this->assertNotNull($item);
        $this->assertSame('t:Thing', $item->getAttribute('type', 'http://www.w3.org/2001/XMLSchema-instance'));
    }

    public function testForeignNamespaceElementsAreIgnoredAsCoreData(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '" xmlns:f="urn:foreign">'
            . '<f:wpt lat="1" lon="2"/><f:metadata><f:name>Nope</f:name></f:metadata></gpx>';

        $document = $this->reader->readString($xml);
        $this->assertSame([], $this->waypoints($document));
        $this->assertNull($document->getMetadata());
    }

    public function testEmptyTrackAndSegmentAreKept(): void
    {
        $document = $this->reader->readString(
            '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '"><trk><trkseg/></trk></gpx>'
        );

        $tracks = $this->tracks($document);
        $this->assertCount(1, $tracks);
        $this->assertCount(1, $tracks[0]->getSegments());
        $this->assertSame([], $tracks[0]->getSegments()[0]->getPoints());
    }

    public function testAcceptsMinus180LongitudeAndBounds(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<metadata><bounds minlat="-90" minlon="-180" maxlat="90" maxlon="179"/></metadata>'
            . '<wpt lat="2" lon="-180"/></gpx>';

        $document = $this->reader->readString($xml);
        $this->assertSame(-180.0, $this->waypoints($document)[0]->getPosition()->getLongitude());
        $this->assertSame(-180.0, $document->getMetadata()?->getBounds()?->getMinLongitude());
    }

    public function testPreservesFractionalSecondPrecision(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><time>2026-01-01T00:00:00.123456789Z</time></wpt></gpx>';

        $waypoint = $this->waypoints($this->reader->readString($xml))[0];
        $this->assertSame('2026-01-01T00:00:00.123456789Z', $waypoint->getTimeString());
        $this->assertSame('2026-01-01T00:00:00.123456', $waypoint->getTime()?->format('Y-m-d\TH:i:s.u'));
    }

    public function testSignificantTextWhitespaceIsPreserved(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><name>  padded  </name><sym> flag </sym></wpt></gpx>';

        $waypoint = $this->waypoints($this->reader->readString($xml))[0];
        $this->assertSame('  padded  ', $waypoint->getName());
        $this->assertSame(' flag ', $waypoint->getSymbol());
    }

    /**
     * @dataProvider invalidDocuments
     */
    public function testRejectsInvalidDocuments(string $xml): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString($xml);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDocuments(): iterable
    {
        $root = ' xmlns="' . self::CORE . '"';

        yield 'doctype' => [
            '<!DOCTYPE gpx [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            . '<gpx version="1.1" creator="x"' . $root . '><metadata><name>&xxe;</name></metadata></gpx>',
        ];
        yield 'wrong root' => ['<notgpx/>'];
        yield 'missing latitude' => ['<gpx version="1.1" creator="x"' . $root . '><wpt lon="1"/></gpx>'];
        yield 'invalid time' => [
            '<gpx version="1.1" creator="x"' . $root . '><wpt lat="1" lon="2"><time>not-a-time</time></wpt></gpx>',
        ];
        yield 'invalid calendar date' => [
            '<gpx version="1.1" creator="x"' . $root . '>'
            . '<wpt lat="1" lon="2"><time>2026-02-30T00:00:00Z</time></wpt></gpx>',
        ];
        yield 'truncated' => ['<gpx version="1.1" creator="x"' . $root . '><trk>'];
        yield 'version 1.0' => ['<gpx version="1.0" creator="x"' . $root . '/>'];
        yield 'missing creator' => ['<gpx version="1.1"' . $root . '/>'];
        yield 'latitude 100' => ['<gpx version="1.1" creator="x"' . $root . '><wpt lat="100" lon="2"/></gpx>'];
        yield 'longitude 180' => ['<gpx version="1.1" creator="x"' . $root . '><wpt lat="1" lon="180"/></gpx>'];
        yield 'fractional integer' => [
            '<gpx version="1.1" creator="x"' . $root . '><wpt lat="1" lon="2"><sat>1.5</sat></wpt></gpx>',
        ];
        yield 'dgps out of range' => [
            '<gpx version="1.1" creator="x"' . $root . '><wpt lat="1" lon="2"><dgpsid>1024</dgpsid></wpt></gpx>',
        ];
        yield 'invalid fix' => [
            '<gpx version="1.1" creator="x"' . $root . '><wpt lat="1" lon="2"><fix>invalid</fix></wpt></gpx>',
        ];
        yield 'magvar 360' => [
            '<gpx version="1.1" creator="x"' . $root . '><wpt lat="1" lon="2"><magvar>360</magvar></wpt></gpx>',
        ];
        yield 'oversized integer' => [
            '<gpx version="1.1" creator="x"' . $root . '><rte><number>999999999999999999999999</number></rte></gpx>',
        ];
        yield 'trailing content' => ['<gpx version="1.1" creator="x"' . $root . '/><extra/>'];
        yield 'partial email' => [
            '<gpx version="1.1" creator="x"' . $root . '><metadata><author><email id="a"/></author></metadata></gpx>',
        ];
    }

    public function testTimeStringAcceptsOptionalTimezone(): void
    {
        $xml = '<gpx version="1.1" creator="x" xmlns="' . self::CORE . '">'
            . '<wpt lat="1" lon="2"><time>2026-01-02T03:04:05</time></wpt></gpx>';

        $waypoint = $this->waypoints($this->reader->readString($xml))[0];
        $this->assertSame('2026-01-02T03:04:05', $waypoint->getTime()?->format('Y-m-d\TH:i:s'));
    }

    public function testTimeStringRejectsNonDateTimeText(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $waypoint = new Waypoint(new Position(1.0, 2.0));
        $waypoint->setTimeString('2026-01-02');
    }

    private function coreDocument(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="Geo tests" xmlns="http://www.topografix.com/GPX/1/1">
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
