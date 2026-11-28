<?php

namespace Tests\GeoData\KML;

use GeoData\Exception\ParseException;
use GeoData\KML\Reader;
use GeoData\KML\Writer;
use GeoData\Model\Data\ExtendedData;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Kml\Document as KmlDocument;
use GeoData\Model\Kml\Folder;
use GeoData\Model\Kml\Geometry\GxMultiTrack;
use GeoData\Model\Kml\Geometry\GxTrack;
use GeoData\Model\Kml\Geometry\LineString;
use GeoData\Model\Kml\Geometry\Model as KmlModel;
use GeoData\Model\Kml\Geometry\MultiGeometry;
use GeoData\Model\Kml\Geometry\Point;
use GeoData\Model\Kml\Geometry\Polygon;
use GeoData\Model\Kml\GroundOverlay;
use GeoData\Model\Kml\NetworkLink;
use GeoData\Model\Kml\PhotoOverlay;
use GeoData\Model\Kml\Placemark;
use GeoData\Model\Kml\ScreenOverlay;
use GeoData\Model\Kml\Tour;
use GeoData\Model\Presentation\BalloonStyle;
use GeoData\Model\Presentation\Camera;
use GeoData\Model\Presentation\IconStyle;
use GeoData\Model\Presentation\LineStyle;
use GeoData\Model\Presentation\ListStyle;
use GeoData\Model\Presentation\PolyStyle;
use GeoData\Model\Presentation\Style;
use GeoData\Model\Presentation\StyleMap;
use GeoData\Model\Presentation\TimeSpan;
use GeoData\Model\Presentation\TimeStamp;
use PHPUnit\Framework\TestCase;

final class KMLTest extends TestCase
{
    private const KML = 'http://www.opengis.net/kml/2.2';
    private const GX = 'http://www.google.com/kml/ext/2.2';

    private Reader $reader;
    private Writer $writer;

    protected function setUp(): void
    {
        $this->reader = new Reader();
        $this->writer = new Writer();
    }

    public function testReadsCompleteDocumentAndRoundTrips(): void
    {
        $document = $this->reader->readString($this->fixture());
        $root = $document->getKml();
        $this->assertNotNull($root);
        $this->assertSame('target=earth', $root->getHint());
        $this->assertSame(self::KML, $root->getNamespaces()['']);
        $this->assertSame(self::GX, $root->getNamespaces()['gx']);

        $control = $root->getNetworkLinkControl();
        $this->assertNotNull($control);
        $this->assertSame(10.0, $control->getMinRefreshPeriod());
        $this->assertSame('cookie-value', $control->getCookie());
        $this->assertSame('hello', $control->getMessage());
        $this->assertSame('snippet', $control->getLinkSnippet()->getText());
        $this->assertSame(2, $control->getLinkSnippetMaxLines());
        $this->assertSame('2026-01-02T03:04:05Z', $control->getExpires()?->getText());
        $update = $control->getUpdate();
        $this->assertNotNull($update);
        $this->assertSame('http://example.com/x.kml', $update->getTargetHref());
        $this->assertCount(3, $update->getGroups());
        $this->assertSame('Change', $update->getGroups()[0]->getKind());
        $this->assertInstanceOf(Placemark::class, $update->getGroups()[0]->getObjects()[0]);
        $this->assertSame('p1', $update->getGroups()[0]->getObjects()[0]->getTargetId());

        $this->assertCount(1, $root->getFeatures());
        $container = $root->getFeatures()[0];
        $this->assertInstanceOf(KmlDocument::class, $container);
        $this->assertSame('doc', $container->getId());
        $this->assertSame('Doc', $container->getName());
        $this->assertTrue($container->getVisibility());
        $this->assertFalse($container->getOpen());
        $this->assertSame('Street 1', $container->getAddress());
        $this->assertSame('123', $container->getPhoneNumber());
        $this->assertSame('short', $container->getSnippet());
        $this->assertSame(1, $container->getSnippetMaxLines());
        $this->assertSame('<b>Bold</b> tail', $container->getDescription()?->getText());
        $this->assertSame('Jane', $container->getAtomAuthor()?->findChild('name')?->getText());
        $this->assertSame('https://example.com/atom', $container->getAtomLink()?->getAttribute('href'));
        $this->assertSame(
            'PL',
            $container->getAddressDetails()?->findChild('Country')?->findChild('CountryName')?->getText()
        );

        $camera = $container->getView();
        $this->assertInstanceOf(Camera::class, $camera);
        $this->assertSame(1.0, $camera->getLongitude());
        $this->assertSame(6.0, $camera->getRoll());
        $this->assertSame('absolute', $camera->getAltitudeMode());

        $time = $container->getTimePrimitive();
        $this->assertInstanceOf(TimeSpan::class, $time);
        $this->assertTrue($time->getBegin()?->isPartialDate() ?? false);
        $this->assertSame('2025', $time->getBegin()?->getText());

        $this->assertNull($container->getStyle());
        $inline = $container->getStyles()[0];
        $this->assertInstanceOf(Style::class, $inline);
        $this->assertSame('inline', $inline->getId());
        $operands = $inline->getOperands();
        $this->assertCount(6, $operands);
        $this->assertInstanceOf(IconStyle::class, $operands[0]);
        $this->assertSame('7f0000ff', $operands[0]->getColor()?->getValue());
        $this->assertSame('random', $operands[0]->getColorMode());
        $this->assertSame(0.5, $operands[0]->getHotSpot()?->getX());
        $this->assertSame('fraction', $operands[0]->getHotSpot()?->getXUnits());
        $this->assertInstanceOf(LineStyle::class, $operands[2]);
        $this->assertSame('7f00ff00', $operands[2]->getOuterColor()?->getValue());
        $this->assertTrue($operands[2]->getLabelVisibility());
        $this->assertInstanceOf(PolyStyle::class, $operands[3]);
        $this->assertFalse($operands[3]->getOutline());
        $this->assertInstanceOf(BalloonStyle::class, $operands[4]);
        $this->assertSame('Hello ', $operands[4]->getText()?->getText());
        $this->assertSame('world', $operands[4]->getText()?->getChildElements()[0]->getText());
        $this->assertInstanceOf(ListStyle::class, $operands[5]);
        $this->assertSame('open', $operands[5]->getItemIcons()[0]->getState());

        $region = $container->getRegion();
        $this->assertSame(10.0, $region?->getLatLonAltBox()?->getNorth());
        $this->assertSame(2048.0, $region?->getLod()?->getMaxLodPixels());

        $extended = $container->getExtendedData();
        $this->assertInstanceOf(ExtendedData::class, $extended);
        $this->assertSame('a', $extended->getData()[0]->getName());
        $this->assertSame('1', $extended->getData()[0]->getValue());
        $this->assertSame('v', $extended->getSchemaData()[0]->getSimpleData()[0]->getValue());
        $this->assertSame(['120', '121'], $extended->getSchemaData()[0]->getArrays()[0]->getValues());
        $this->assertFalse($extended->getUnknown()->isEmpty());

        $this->assertCount(1, $container->getSchemas());
        $this->assertSame('schema', $container->getSchemas()[0]->getId());
        $this->assertSame('s', $container->getSchemas()[0]->getFields()[0]->getName());
        $this->assertSame('hr', $container->getSchemas()[0]->getArrayFields()[0]->getName());

        $this->assertCount(3, $container->getStyles());
        $this->assertInstanceOf(StyleMap::class, $container->getStyles()[2]);
        $this->assertSame('normal', $container->getStyles()[2]->getPairs()[0]->getKey());

        $this->assertCount(1, $container->getTours());
        $this->assertInstanceOf(Tour::class, $container->getTours()[0]);
        $this->assertSame('Tour', $container->getTours()[0]->getName());
        $this->assertCount(5, $container->getTours()[0]->getPlaylist()?->getPrimitives() ?? []);

        $this->assertCount(5, $container->getFeatures());
        $folder = $container->getFeatures()[0];
        $this->assertInstanceOf(Folder::class, $folder);
        $this->assertCount(1, $folder->getFeatures());
        $placemark = $folder->getFeatures()[0];
        $this->assertInstanceOf(Placemark::class, $placemark);
        $this->assertSame('Placemark', $placemark->getName());
        $this->assertInstanceOf(TimeStamp::class, $placemark->getTimePrimitive());
        $this->assertFalse($placemark->getUnknown()->isEmpty());

        $multi = $placemark->getGeometry();
        $this->assertInstanceOf(MultiGeometry::class, $multi);
        $this->assertCount(6, $multi->getGeometries());
        $this->assertInstanceOf(Point::class, $multi->getGeometries()[0]);
        $this->assertInstanceOf(LineString::class, $multi->getGeometries()[1]);
        $this->assertSame(2, count($multi->getGeometries()[1]->getPositions()));
        $this->assertInstanceOf(Polygon::class, $multi->getGeometries()[2]);
        $this->assertCount(1, $multi->getGeometries()[2]->getInnerBoundaries());
        $this->assertInstanceOf(GxTrack::class, $multi->getGeometries()[3]);
        $this->assertCount(2, $multi->getGeometries()[3]->getWhens());
        $this->assertCount(2, $multi->getGeometries()[3]->getAngles());
        $this->assertInstanceOf(GxMultiTrack::class, $multi->getGeometries()[4]);
        $this->assertTrue($multi->getGeometries()[4]->getInterpolate());
        $this->assertInstanceOf(KmlModel::class, $multi->getGeometries()[5]);
        $this->assertSame('model.dae', $multi->getGeometries()[5]->getModel()?->getLink()?->getHref());

        $ground = $container->getFeatures()[1];
        $this->assertInstanceOf(GroundOverlay::class, $ground);
        $this->assertSame('ground.png', $ground->getIcon()?->getHref());
        $this->assertSame(10, $ground->getIcon()?->getGxW());
        $this->assertSame(45.0, $ground->getLatLonBox()?->getRotation());

        $this->assertInstanceOf(ScreenOverlay::class, $container->getFeatures()[2]);
        $this->assertSame('pixels', $container->getFeatures()[2]->getScreenXY()?->getXUnits());

        $this->assertInstanceOf(PhotoOverlay::class, $container->getFeatures()[3]);
        $this->assertSame('rectangle', $container->getFeatures()[3]->getShape());
        $this->assertSame(256, $container->getFeatures()[3]->getImagePyramid()?->getTileSize());

        $network = $container->getFeatures()[4];
        $this->assertInstanceOf(NetworkLink::class, $network);
        $this->assertTrue($network->getRefreshVisibility());
        $this->assertSame('onInterval', $network->getLink()?->getRefreshMode());
        $this->assertSame(1.0, $network->getLink()?->getViewBoundScale());

        $first = $this->writer->writeString($document);
        $secondDocument = $this->reader->readString($first);
        $second = $this->writer->writeString($secondDocument);
        $this->assertXmlStringEqualsXmlString($first, $second);
        $this->assertStringContainsString('urn:unknown', $first);
        $this->assertStringContainsString('urn:extra', $first);
    }

    public function testPreservesUnknownRootMarkup(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '" xmlns:x="urn:x"><x:note>root</x:note></kml>'
        );
        $this->assertSame('root', $document->getKml()?->getUnknown()->first()?->getText());

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('urn:x', $output);
        $this->assertStringContainsString('root', $output);
    }

    public function testRejectsDtd(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<!DOCTYPE kml [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><kml xmlns="' . self::KML . '">&xxe;</kml>'
        );
    }

    public function testRejectsWrongRoot(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<gpx xmlns="http://www.topografix.com/GPX/1/1"/>');
    }

    public function testRejectsTrailingContent(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('<kml xmlns="' . self::KML . '"/><kml xmlns="' . self::KML . '"/>');
    }

    public function testRejectsPointWithoutCoordinates(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark><Point/></Placemark></kml>'
        );
    }

    public function testWriterRequiresKmlRoot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString(new \GeoData\Model\Document());
    }

    public function testReadsFile(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'geodata-kml-');
        try {
            file_put_contents($path, $this->fixture());
            $document = $this->reader->readFile($path);
            $this->assertSame('Doc', $document->getKml()?->getFeatures()[0]->getName());

            $target = (string) tempnam(sys_get_temp_dir(), 'geodata-kml-out-');
            try {
                $this->writer->writeFile($document, $target);
                $this->assertStringContainsString('<name>Doc</name>', (string) file_get_contents($target));
            } finally {
                @unlink($target);
            }
        } finally {
            @unlink($path);
        }
    }

    public function testConvertsGxTrackToGpsAndBack(): void
    {
        $document = $this->reader->readString($this->fixture());
        $placemark = $document->getKml()?->getFeatures()[0]->getFeatures()[0]->getFeatures()[0] ?? null;
        $this->assertInstanceOf(Placemark::class, $placemark);
        $multi = $placemark->getGeometry();
        $this->assertInstanceOf(MultiGeometry::class, $multi);
        $gx = $multi->getGeometries()[3];
        $this->assertInstanceOf(GxTrack::class, $gx);

        $track = $gx->toTrack();
        $this->assertCount(1, $track->getSegments());
        $points = $track->getSegments()[0]->getPoints();
        $this->assertCount(2, $points);
        $this->assertSame('2026-01-02T03:04:05+00:00', $points[0]->getTime()?->format(DATE_ATOM));
        $this->assertSame(1.0, $points[0]->getPosition()->getLongitude());
        $this->assertSame(3.0, $points[0]->getPosition()->getAltitude());
        $this->assertSame('10 20 30', $points[0]->getExtensions()->findByNamespace(self::GX)[0]->getText());
        $this->assertSame('120', $points[0]->getExtensions()->findByNamespace(self::GX)[1]->getChildren()[0]->getText());

        $back = GxTrack::fromTrack($track, $gx->getExtendedData());
        $this->assertCount(2, $back->getCoords());
        $this->assertSame(1.5, $back->getCoords()[1]->getLongitude());
        $this->assertSame('2026-01-02T03:04:05Z', $back->getWhens()[0]->getText());
        $this->assertSame(20.0, $back->getAngles()[0]->getTilt());
        $this->assertSame(['120', '121'], $back->getExtendedData()?->getSchemaData()[0]->getArrays()[0]->getValues());
    }

    public function testConvertsBetweenKmlAndGpsDocuments(): void
    {
        $kml = $this->reader->readString($this->fixture());
        $gps = \GeoData\KML\Converter::toGps($kml);
        $this->assertSame('Doc', $gps->getMetadata()?->getName());
        $this->assertCount(1, $gps->getWaypoints());
        $this->assertSame('Placemark', $gps->getWaypoints()[0]->getName());
        $this->assertCount(4, $gps->getTracks());
        $this->assertSame('Placemark', $gps->getTracks()[1]->getName());
        $this->assertSame(2, count($gps->getTracks()[0]->getSegments()[0]->getPoints()));

        $back = \GeoData\KML\Converter::fromGps($gps);
        $container = $back->getKml()?->getFeatures()[0];
        $this->assertInstanceOf(KmlDocument::class, $container);
        $this->assertSame('Doc', $container->getName());
        $this->assertCount(5, $container->getFeatures());
    }

    public function testKmlColorKeepsAabbggrrOrder(): void
    {
        $color = new \GeoData\Model\Presentation\Color('7f0a14ff');
        $this->assertTrue($color->hasAlpha());
        $this->assertSame(0x7f, $color->getAlpha());
        $this->assertSame(0xff, $color->getRed());
        $this->assertSame(0x14, $color->getGreen());
        $this->assertSame(0x0a, $color->getBlue());
        $this->assertSame('ff0a14ff', \GeoData\Model\Presentation\Color::fromRgba(255, 20, 10)->getValue());

        $this->expectException(\InvalidArgumentException::class);
        new \GeoData\Model\Presentation\Color('not-a-color');
    }

    public function testKmlTimePreservesPartialDates(): void
    {
        $year = new \GeoData\Model\Presentation\KmlTime('2026');
        $this->assertTrue($year->isPartialDate());
        $this->assertNull($year->getDateTime());

        $full = new \GeoData\Model\Presentation\KmlTime('2026-11-28T12:00:00Z');
        $this->assertFalse($full->isPartialDate());
        $this->assertSame('2026-11-28T12:00:00+00:00', $full->getDateTime()?->format(DATE_ATOM));

        $this->expectException(\InvalidArgumentException::class);
        new \GeoData\Model\Presentation\KmlTime('2026-13');
    }

    public function testPreservesUnknownGeometryChildren(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '" xmlns:gx="' . self::GX . '"><Placemark><LineString>'
            . '<coordinates>1,2</coordinates><gx:altitudeOffset>10</gx:altitudeOffset>'
            . '</LineString></Placemark></kml>'
        );
        $placemark = $document->getKml()?->getFeatures()[0];
        $this->assertInstanceOf(Placemark::class, $placemark);
        $line = $placemark->getGeometry();
        $this->assertInstanceOf(LineString::class, $line);
        $this->assertSame('10', $line->getUnknown()->first()?->getText());

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('altitudeOffset', $output);
        $this->assertStringContainsString('>10<', $output);
    }

    public function testForeignNamespaceChildIsPreservedNotConsumedAsCoreKml(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '" xmlns:v="urn:vendor"><Placemark><Point>'
            . '<v:coordinates>9,9</v:coordinates><coordinates>1,2</coordinates>'
            . '</Point></Placemark></kml>'
        );
        $placemark = $document->getKml()?->getFeatures()[0];
        $this->assertInstanceOf(Placemark::class, $placemark);
        $point = $placemark->getGeometry();
        $this->assertInstanceOf(Point::class, $point);
        $this->assertSame(1.0, $point->getPosition()->getLongitude());
        $this->assertSame(2.0, $point->getPosition()->getLatitude());
        $this->assertSame('v', $point->getUnknown()->first()?->getPrefix());

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('v:coordinates', $output);
        $this->assertStringContainsString('9,9', $output);
    }

    public function testPreservesTimePrimitiveIdentityAndUnknownChildren(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '" xmlns:gx="' . self::GX . '"><Placemark><TimeStamp id="t1" targetId="t2">'
            . '<when>2026-01-02T03:04:05Z</when><gx:extra>whole</gx:extra>'
            . '</TimeStamp></Placemark></kml>'
        );
        $time = $document->getKml()?->getFeatures()[0]->getTimePrimitive();
        $this->assertInstanceOf(TimeStamp::class, $time);
        $this->assertSame('t1', $time->getId());
        $this->assertSame('t2', $time->getTargetId());
        $this->assertSame('whole', $time->getUnknown()->first()?->getText());

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('id="t1"', $output);
        $this->assertStringContainsString('targetId="t2"', $output);
        $this->assertStringContainsString('gx:extra', $output);
        $this->assertStringContainsString('whole', $output);
    }

    public function testPreservesNamespacedAttributesOnDescription(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark>'
            . '<description xmlns:v="urn:vendor" v:kind="note">hello</description>'
            . '</Placemark></kml>'
        );
        $description = $document->getKml()?->getFeatures()[0]->getDescription();
        $this->assertNotNull($description);
        $this->assertSame('note', $description->getAttribute('kind', 'urn:vendor'));

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('v:kind="note"', $output);
        $this->assertStringContainsString('>hello<', $output);

        $roundTripped = $this->reader->readString($output);
        $this->assertSame(
            'note',
            $roundTripped->getKml()?->getFeatures()[0]->getDescription()?->getAttribute('kind', 'urn:vendor')
        );
    }

    public function testPreservesNamespacedAttributesOnBalloonText(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark><Style><BalloonStyle>'
            . '<text xmlns:v="urn:vendor" v:kind="note">hello</text>'
            . '</BalloonStyle></Style></Placemark></kml>'
        );
        $placemark = $document->getKml()?->getFeatures()[0];
        $this->assertInstanceOf(Placemark::class, $placemark);
        $style = $placemark->getStyle();
        $this->assertInstanceOf(Style::class, $style);
        $operand = $style->getOperands()[0];
        $this->assertInstanceOf(BalloonStyle::class, $operand);
        $this->assertSame('note', $operand->getText()?->getAttribute('kind', 'urn:vendor'));

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('v:kind="note"', $output);
    }

    public function testConvertsMultiSegmentTrackWithoutBridgingGaps(): void
    {
        $gps = new \GeoData\Model\Document();
        $track = new \GeoData\Model\GPS\Track();
        $first = new \GeoData\Model\GPS\TrackSegment([
            new \GeoData\Model\GPS\TrackPoint(new \GeoData\Model\Geometry\Position(1.0, 2.0)),
        ]);
        $second = new \GeoData\Model\GPS\TrackSegment([
            new \GeoData\Model\GPS\TrackPoint(new \GeoData\Model\Geometry\Position(30.0, 40.0)),
        ]);
        $track->addSegment($first);
        $track->addSegment($second);
        $gps->addTrack($track);

        $kml = \GeoData\KML\Converter::fromGps($gps);
        $container = $kml->getKml()?->getFeatures()[0];
        $this->assertInstanceOf(KmlDocument::class, $container);
        $geometry = $container->getFeatures()[0]->getGeometry();
        $this->assertInstanceOf(MultiGeometry::class, $geometry);
        $this->assertCount(2, $geometry->getGeometries());
        $this->assertSame(1.0, $geometry->getGeometries()[0]->getPositions()[0]->getLongitude());
        $this->assertSame(30.0, $geometry->getGeometries()[1]->getPositions()[0]->getLongitude());
    }

    public function testConverterFallsBackToLineStringWhenTimestampsAreIncomplete(): void
    {
        $gps = new \GeoData\Model\Document();
        $track = new \GeoData\Model\GPS\Track();
        $segment = new \GeoData\Model\GPS\TrackSegment();
        $timed = new \GeoData\Model\GPS\TrackPoint(new \GeoData\Model\Geometry\Position(1.0, 2.0));
        $timed->setTime(new \DateTimeImmutable('2026-01-02T03:04:05Z'));
        $segment->addPoint($timed);
        $segment->addPoint(new \GeoData\Model\GPS\TrackPoint(new \GeoData\Model\Geometry\Position(3.0, 4.0)));
        $track->addSegment($segment);
        $gps->addTrack($track);

        $kml = \GeoData\KML\Converter::fromGps($gps);
        $container = $kml->getKml()?->getFeatures()[0];
        $this->assertInstanceOf(KmlDocument::class, $container);
        $geometry = $container->getFeatures()[0]->getGeometry();
        $this->assertInstanceOf(LineString::class, $geometry);
        $this->assertCount(2, $geometry->getPositions());
    }

    public function testRejectsGxTrackFromUntimedPoints(): void
    {
        $track = new \GeoData\Model\GPS\Track();
        $track->addSegment(new \GeoData\Model\GPS\TrackSegment([
            new \GeoData\Model\GPS\TrackPoint(new \GeoData\Model\Geometry\Position(1.0, 2.0)),
        ]));

        $this->expectException(\InvalidArgumentException::class);
        GxTrack::fromTrack($track);
    }

    public function testReadsStandardUpdateTargetHrefChild(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><NetworkLinkControl><Update>'
            . '<targetHref>https://example.com/feed.kml</targetHref>'
            . '<Change><Placemark targetId="pm"><visibility>0</visibility></Placemark></Change>'
            . '</Update></NetworkLinkControl></kml>'
        );
        $update = $document->getKml()?->getNetworkLinkControl()?->getUpdate();
        $this->assertNotNull($update);
        $this->assertSame('https://example.com/feed.kml', $update->getTargetHref());
        $this->assertCount(1, $update->getGroups());

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('<targetHref>https://example.com/feed.kml</targetHref>', $output);
    }

    public function testReadsStandardItemIconHref(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Document><Style id="s"><ListStyle>'
            . '<ItemIcon><state>open</state><href>open.png</href></ItemIcon>'
            . '</ListStyle></Style></Document></kml>'
        );
        $operand = $document->getKml()?->getFeatures()[0]->getStyles()[0]->getOperands()[0];
        $this->assertInstanceOf(ListStyle::class, $operand);
        $this->assertSame('open.png', $operand->getItemIcons()[0]->getIcon()->getLink()->getHref());

        $output = $this->writer->writeString($document);
        $this->assertMatchesRegularExpression(
            '#<ItemIcon>\s*<state>open</state>\s*<href>open\.png</href>\s*</ItemIcon>#',
            $output
        );
    }

    public function testReadsStandardSimpleFieldDisplayNameChild(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Document><Schema name="s" id="schema">'
            . '<SimpleField type="int" name="hr"><displayName>Heart rate</displayName></SimpleField>'
            . '</Schema></Document></kml>'
        );
        $schema = $document->getKml()?->getFeatures()[0]->getSchemas()[0];
        $this->assertSame('Heart rate', $schema->getFields()[0]->getDisplayName());

        $output = $this->writer->writeString($document);
        $this->assertStringContainsString('<displayName>Heart rate</displayName>', $output);
        $this->assertStringNotContainsString('displayName="Heart rate"', $output);
    }

    public function testGxTourPrimitivesUsePrefixedFields(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '" xmlns:gx="' . self::GX . '"><Document><gx:Tour><gx:Playlist>'
            . '<gx:FlyTo><gx:duration>5</gx:duration><gx:flyToMode>smooth</gx:flyToMode>'
            . '<Camera><longitude>1</longitude><latitude>2</latitude></Camera></gx:FlyTo>'
            . '<gx:TourControl><gx:playMode>pause</gx:playMode></gx:TourControl>'
            . '</gx:Playlist></gx:Tour></Document></kml>'
        );
        $output = $this->writer->writeString($document);

        $this->assertStringContainsString('<gx:duration>5.0</gx:duration>', $output);
        $this->assertStringContainsString('<gx:flyToMode>smooth</gx:flyToMode>', $output);
        $this->assertStringContainsString('<gx:playMode>pause</gx:playMode>', $output);
    }

    public function testSoundCueReadsCoreHref(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '" xmlns:gx="' . self::GX . '"><Document><gx:Tour><gx:Playlist>'
            . '<gx:SoundCue><href>sound.mp3</href></gx:SoundCue>'
            . '</gx:Playlist></gx:Tour></Document></kml>'
        );
        $tour = $document->getKml()?->getFeatures()[0]->getTours()[0];
        $primitive = $tour->getPlaylist()?->getPrimitives()[0];
        $this->assertInstanceOf(\GeoData\Model\Kml\SoundCue::class, $primitive);
        $this->assertSame('sound.mp3', $primitive->getHref());
    }

    public function testAcceptsRefreshModeOnChange(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark><Icon>'
            . '<href>x.png</href><refreshMode>onChange</refreshMode>'
            . '</Icon></Placemark></kml>'
        );
        $this->assertNull($document->getKml()?->getFeatures()[0]->getGeometry());
        $this->assertStringContainsString('onChange', $this->writer->writeString($document));
    }

    public function testRejectsImpossibleAndIncompleteTimestamps(): void
    {
        foreach (['2026-02-30T10:00:00Z', '2026-01-02T03:04Z'] as $value) {
            try {
                $this->reader->readString(
                    '<kml xmlns="' . self::KML . '"><Placemark><TimeStamp><when>'
                    . $value . '</when></TimeStamp></Placemark></kml>'
                );
                $this->fail('Expected rejection of ' . $value);
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRejectsInvalidXmlCharactersInArrayValues(): void
    {
        $array = new \GeoData\Model\Data\GxSimpleArrayData('hr', ["bad\x01value"]);
        $extended = new ExtendedData([], [new \GeoData\Model\Data\SchemaData(null, [], [$array])]);
        $gx = new GxTrack(
            [new \GeoData\Model\Presentation\KmlTime('2026-01-02T03:04:05Z')],
            [new \GeoData\Model\Kml\Geometry\GxCoord(1.0, 2.0, 3.0)],
            [],
            $extended
        );
        $placemark = new Placemark();
        $placemark->setGeometry($gx);
        $document = new \GeoData\Model\Document();
        $document->setRootType('KML');
        $document->setKml(new \GeoData\Model\Kml\KmlRoot([$placemark]));

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testGxTrackFromTrackDoesNotFabricateAngles(): void
    {
        $track = new \GeoData\Model\GPS\Track();
        $segment = new \GeoData\Model\GPS\TrackSegment();
        $point = new \GeoData\Model\GPS\TrackPoint(new \GeoData\Model\Geometry\Position(1.0, 2.0));
        $point->setTime(new \DateTimeImmutable('2026-01-02T03:04:05Z'));
        $segment->addPoint($point);
        $track->addSegment($segment);

        $gx = GxTrack::fromTrack($track);

        $this->assertSame([], $gx->getAngles());
    }

    public function testReadsKml23CoreTrack(): void
    {
        $document = $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark><Track>'
            . '<when>2026-01-02T03:04:05Z</when>'
            . '<coord>1 2 3</coord><angles>10 20 30</angles>'
            . '</Track></Placemark></kml>'
        );
        $track = $document->getKml()?->getFeatures()[0]->getGeometry();
        $this->assertInstanceOf(GxTrack::class, $track);
        $this->assertCount(1, $track->getWhens());
        $this->assertCount(1, $track->getCoords());
        $this->assertCount(1, $track->getAngles());
    }

    public function testWritesSixDigitColorAsOpaqueAabbggrr(): void
    {
        $color = new \GeoData\Model\Presentation\Color('112233');
        $poly = new PolyStyle($color, null, null, null);

        $document = new \GeoData\Model\Document();
        $document->setRootType('KML');
        $placemark = new Placemark();
        $placemark->setStyle(new Style(null, null, null, [$poly]));
        $document->setKml(new \GeoData\Model\Kml\KmlRoot([$placemark]));

        $output = $this->writer->writeString($document);
        // rrggbb 112233 -> opaque aabbggrr ff332211.
        $this->assertStringContainsString('<color>ff332211</color>', $output);
    }

    public function testRejectsInvalidColor(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark><Style><LineStyle><color>red</color></LineStyle></Style></Placemark></kml>'
        );
    }

    public function testRejectsInvalidNumber(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString(
            '<kml xmlns="' . self::KML . '"><Placemark><Point><coordinates>1,north</coordinates></Point></Placemark></kml>'
        );
    }

    private function fixture(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<kml xmlns="http://www.opengis.net/kml/2.2"
     xmlns:gx="http://www.google.com/kml/ext/2.2"
     xmlns:atom="http://www.w3.org/2005/Atom"
     xmlns:xal="urn:oasis:names:tc:ciq:xsdschema:xAL:2.0"
     hint="target=earth">
  <NetworkLinkControl>
    <minRefreshPeriod>10</minRefreshPeriod>
    <maxSessionLength>60</maxSessionLength>
    <cookie>cookie-value</cookie>
    <message>hello</message>
    <linkName>Link</linkName>
    <linkDescription>desc</linkDescription>
    <linkSnippet maxLines="2">snippet</linkSnippet>
    <expires>2026-01-02T03:04:05Z</expires>
    <Update targetHref="http://example.com/x.kml">
      <Change>
        <Placemark targetId="p1"><name>Changed</name></Placemark>
      </Change>
      <Create>
        <Document id="new"><name>New</name></Document>
      </Create>
      <Delete>
        <Style id="s9"/>
      </Delete>
    </Update>
  </NetworkLinkControl>
  <Document id="doc">
    <name>Doc</name>
    <visibility>1</visibility>
    <open>0</open>
    <atom:author><atom:name>Jane</atom:name></atom:author>
    <atom:link href="https://example.com/atom" rel="related"/>
    <address>Street 1</address>
    <xal:AddressDetails><xal:Country><xal:CountryName>PL</xal:CountryName></xal:Country></xal:AddressDetails>
    <phoneNumber>123</phoneNumber>
    <Snippet maxLines="1">short</Snippet>
    <description><![CDATA[<b>Bold</b>]]> tail</description>
    <Camera>
      <longitude>1</longitude>
      <latitude>2</latitude>
      <altitude>3</altitude>
      <heading>4</heading>
      <tilt>5</tilt>
      <roll>6</roll>
      <altitudeMode>absolute</altitudeMode>
    </Camera>
    <TimeSpan><begin>2025</begin><end>2026-01-02T03:04:05Z</end></TimeSpan>
    <styleUrl>#shared</styleUrl>
    <Style id="inline">
      <IconStyle>
        <color>7f0000ff</color>
        <colorMode>random</colorMode>
        <scale>1.5</scale>
        <heading>90</heading>
        <Icon><href>icon.png</href></Icon>
        <hotSpot x="0.5" y="0.5" xunits="fraction" yunits="fraction"/>
      </IconStyle>
      <LabelStyle><color>ff00ff00</color><scale>0.8</scale></LabelStyle>
      <LineStyle>
        <color>ffff0000</color>
        <width>2</width>
        <gx:outerColor>7f00ff00</gx:outerColor>
        <gx:outerWidth>1.5</gx:outerWidth>
        <gx:physicalWidth>10</gx:physicalWidth>
        <gx:labelVisibility>1</gx:labelVisibility>
      </LineStyle>
      <PolyStyle><color>7f0000ff</color><fill>1</fill><outline>0</outline></PolyStyle>
      <BalloonStyle>
        <bgColor>ffffffff</bgColor>
        <textColor>ff000000</textColor>
        <text>Hello <b>world</b></text>
        <displayMode>default</displayMode>
      </BalloonStyle>
      <ListStyle>
        <listItemType>check</listItemType>
        <bgColor>ffffffff</bgColor>
        <ItemIcon><state>open</state><Icon><href>open.png</href></Icon></ItemIcon>
        <maxSnippetLines>2</maxSnippetLines>
      </ListStyle>
    </Style>
    <Region>
      <LatLonAltBox>
        <north>10</north>
        <south>-10</south>
        <east>20</east>
        <west>-20</west>
        <minAltitude>0</minAltitude>
        <maxAltitude>100</maxAltitude>
        <altitudeMode>clampToGround</altitudeMode>
      </LatLonAltBox>
      <Lod>
        <minLodPixels>128</minLodPixels>
        <maxLodPixels>2048</maxLodPixels>
        <minFadeExtent>0</minFadeExtent>
        <maxFadeExtent>64</maxFadeExtent>
      </Lod>
    </Region>
    <ExtendedData>
      <Data name="a"><displayName>A</displayName><value>1</value></Data>
      <SchemaData schemaUrl="#schema">
        <SimpleData name="s">v</SimpleData>
        <gx:SimpleArrayData name="hr"><gx:value>120</gx:value><gx:value>121</gx:value></gx:SimpleArrayData>
      </SchemaData>
      <x:extra xmlns:x="urn:extra">x</x:extra>
    </ExtendedData>
    <Schema id="schema" name="S">
      <SimpleField type="string" name="s" displayName="S"/>
      <gx:SimpleArrayField type="int" name="hr" displayName="HR"/>
    </Schema>
    <Style id="shared">
      <LineStyle><color>ffffffff</color></LineStyle>
      <x:ext xmlns:x="urn:unknown">keep</x:ext>
    </Style>
    <StyleMap id="map">
      <Pair><key>normal</key><styleUrl>#shared</styleUrl></Pair>
      <Pair><key>highlight</key><Style><IconStyle><scale>2</scale></IconStyle></Style></Pair>
    </StyleMap>
    <Folder id="folder">
      <name>Folder</name>
      <Placemark id="pm">
        <name>Placemark</name>
        <Style><PolyStyle><color>7f0000ff</color></PolyStyle></Style>
        <TimeStamp><when>2026-01-02T03:04:05Z</when></TimeStamp>
        <MultiGeometry>
          <Point><coordinates>1,2</coordinates></Point>
          <LineString>
            <extrude>1</extrude>
            <tessellate>1</tessellate>
            <altitudeMode>relativeToGround</altitudeMode>
            <coordinates>1,2,3 4,5,6</coordinates>
          </LineString>
          <Polygon>
            <outerBoundaryIs><LinearRing><coordinates>0,0 1,0 1,1 0,0</coordinates></LinearRing></outerBoundaryIs>
            <innerBoundaryIs><LinearRing><coordinates>0.2,0.2 0.4,0.2 0.4,0.4 0.2,0.2</coordinates></LinearRing></innerBoundaryIs>
          </Polygon>
          <gx:Track>
            <altitudeMode>absolute</altitudeMode>
            <when>2026-01-02T03:04:05Z</when>
            <when>2026-01-02T03:04:06Z</when>
            <gx:coord>1 2 3</gx:coord>
            <gx:coord>1.5 2.5 3.5</gx:coord>
            <gx:angles>10 20 30</gx:angles>
            <gx:angles>11 21 31</gx:angles>
            <ExtendedData>
              <SchemaData schemaUrl="#schema">
                <gx:SimpleArrayData name="hr"><gx:value>120</gx:value><gx:value>121</gx:value></gx:SimpleArrayData>
              </SchemaData>
            </ExtendedData>
          </gx:Track>
          <gx:MultiTrack>
            <altitudeMode>clampToGround</altitudeMode>
            <interpolate>1</interpolate>
            <gx:Track><when>2026-01-02T03:04:05Z</when><gx:coord>2 3 4</gx:coord></gx:Track>
          </gx:MultiTrack>
          <Model>
            <Link><href>model.dae</href></Link>
            <Location><longitude>1</longitude><latitude>2</latitude><altitude>3</altitude></Location>
            <Orientation><heading>1</heading><tilt>2</tilt><roll>3</roll></Orientation>
            <Scale><x>1</x><y>2</y><z>3</z></Scale>
            <altitudeMode>absolute</altitudeMode>
          </Model>
        </MultiGeometry>
        <x:marker xmlns:x="urn:unknown">marker</x:marker>
      </Placemark>
    </Folder>
    <GroundOverlay id="go">
      <name>Ground</name>
      <color>7f0000ff</color>
      <drawOrder>1</drawOrder>
      <Icon><href>ground.png</href><gx:x>1</gx:x><gx:y>2</gx:y><gx:w>10</gx:w><gx:h>20</gx:h></Icon>
      <LatLonBox><north>1</north><south>0</south><east>1</east><west>0</west><rotation>45</rotation></LatLonBox>
      <altitude>10</altitude>
      <altitudeMode>absolute</altitudeMode>
    </GroundOverlay>
    <ScreenOverlay id="so">
      <name>Screen</name>
      <color>ffffffff</color>
      <drawOrder>2</drawOrder>
      <overlayXY x="0" y="0" xunits="fraction" yunits="fraction"/>
      <screenXY x="10" y="10" xunits="pixels" yunits="pixels"/>
      <rotationXY x="0.5" y="0.5"/>
      <size x="0" y="0" xunits="fraction" yunits="fraction"/>
      <Icon><href>screen.png</href></Icon>
      <rotation>90</rotation>
    </ScreenOverlay>
    <PhotoOverlay id="po">
      <name>Photo</name>
      <rotation>10</rotation>
      <ViewVolume><leftFov>-30</leftFov><rightFov>30</rightFov><bottomFov>-20</bottomFov><topFov>20</topFov><near>10</near></ViewVolume>
      <ImagePyramid><tileSize>256</tileSize><maxWidth>1024</maxWidth><maxHeight>512</maxHeight><gridOrigin>upperLeft</gridOrigin></ImagePyramid>
      <Point><coordinates>1,2,3</coordinates></Point>
      <shape>rectangle</shape>
      <Icon><href>photo.jpg</href></Icon>
    </PhotoOverlay>
    <NetworkLink id="nl">
      <name>Link</name>
      <refreshVisibility>1</refreshVisibility>
      <flyToView>0</flyToView>
      <Link>
        <href>http://example.com/x.kml</href>
        <refreshMode>onInterval</refreshMode>
        <refreshInterval>60</refreshInterval>
        <viewRefreshMode>onStop</viewRefreshMode>
        <viewRefreshTime>4</viewRefreshTime>
        <viewBoundScale>1</viewBoundScale>
        <viewFormat>BBOX</viewFormat>
        <httpQuery>a=1</httpQuery>
      </Link>
    </NetworkLink>
    <gx:Tour id="tour">
      <name>Tour</name>
      <description>Tour desc</description>
      <gx:ViewerOptions>
        <gx:option type="googleEarth" name="historicalImagery"><gx:value>1</gx:value></gx:option>
      </gx:ViewerOptions>
      <gx:Playlist>
        <gx:FlyTo>
          <duration>5</duration>
          <flyToMode>smooth</flyToMode>
          <Camera><longitude>1</longitude><latitude>2</latitude></Camera>
        </gx:FlyTo>
        <gx:AnimatedUpdate>
          <duration>2</duration>
          <delayedStart>1</delayedStart>
          <Update>
            <Change><Placemark targetId="pm"><visibility>0</visibility></Placemark></Change>
          </Update>
        </gx:AnimatedUpdate>
        <gx:TourControl><playMode>pause</playMode></gx:TourControl>
        <gx:Wait><duration>3</duration></gx:Wait>
        <gx:SoundCue><href>sound.mp3</href></gx:SoundCue>
      </gx:Playlist>
    </gx:Tour>
    <x:docExtra xmlns:x="urn:unknown">extra</x:docExtra>
  </Document>
</kml>
XML;
    }
}
