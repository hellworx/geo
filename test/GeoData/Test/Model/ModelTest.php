<?php

namespace Tests\GeoData\Model;

use GeoData\Model\Bounds;
use GeoData\Model\Document;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlAttribute;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Position;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;
use GeoData\Model\Metadata;
use GeoData\Model\Person;
use PHPUnit\Framework\TestCase;

class ModelTest extends TestCase
{
    public function testDocumentHoldsFormatsIndependently(): void
    {
        $document = new Document();
        $document->setMetadata(new Metadata());
        $document->addWaypoint(new Waypoint(new Position(1.0, 2.0)));
        $document->addRoute(new Route());
        $document->addTrack(new Track());
        $document->addFeature(new Feature(new Point(new Position(3.0, 4.0))));

        $this->assertCount(1, $document->getWaypoints());
        $this->assertCount(1, $document->getRoutes());
        $this->assertCount(1, $document->getTracks());
        $this->assertCount(1, $document->getFeatures());
    }

    public function testTrackKeepsSegmentsSeparate(): void
    {
        $first = new TrackSegment([new TrackPoint(new Position(1.0, 2.0))]);
        $second = new TrackSegment([new TrackPoint(new Position(3.0, 4.0))]);
        $track = new Track([$first, $second]);

        $this->assertCount(2, $track->getSegments());
        $this->assertSame($first, $track->getSegments()[0]);
        $this->assertNotSame($track->getSegments()[0], $track->getSegments()[1]);
    }

    public function testPersonEmail(): void
    {
        $person = new Person('Jane Doe', 'jane', 'example.com');

        $this->assertSame('jane@example.com', $person->getEmail());
    }

    public function testPersonIncompleteEmail(): void
    {
        $person = new Person('Jane Doe', 'jane');

        $this->assertNull($person->getEmail());
    }

    public function testExtensionBagKeepsNamespaceAwareElements(): void
    {
        $extension = new XmlElement('http://www.garmin.com/xmlschemas/TrackPointExtension/v1', 'TrackPointExtension', 'gpxtpx');
        $heartRate = new XmlElement('http://www.garmin.com/xmlschemas/TrackPointExtension/v1', 'hr', 'gpxtpx');
        $heartRate->addChild('148');
        $extension->addChild($heartRate);

        $bag = new ExtensionBag([$extension]);

        $this->assertFalse($bag->isEmpty());
        $this->assertSame(1, $bag->count());
        $this->assertCount(1, $bag->findByNamespace('http://www.garmin.com/xmlschemas/TrackPointExtension/v1'));
        $this->assertSame('148', $extension->findChild('hr')?->getText());
    }

    public function testXmlElementPreservesMixedContentAndAttributes(): void
    {
        $element = new XmlElement('urn:test', 'note', 't');
        $element->addAttribute(new XmlAttribute(null, 'lang', 'en'));
        $element->addChild('Hello ');
        $strong = new XmlElement('urn:test', 'strong');
        $strong->addChild('world');
        $element->addChild($strong);
        $element->addChild('!');

        $this->assertSame('Hello !', $element->getText());
        $this->assertCount(3, $element->getChildren());
        $this->assertCount(1, $element->getChildElements());
        $this->assertSame('en', $element->getAttribute('lang'));
    }

    public function testPersonKeepsAuthorLinks(): void
    {
        $person = new Person('Jane');
        $person->addLink(new \GeoData\Model\Link('https://example.com/jane', 'Jane'));

        $this->assertCount(1, $person->getLinks());
        $this->assertSame('https://example.com/jane', $person->getLinks()[0]->getHref());
    }

    public function testBoundsRejectInvertedLatitudes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Bounds(10.0, 0.0, 5.0, 1.0);
    }

    public function testWaypointRejectsNonFiniteDop(): void
    {
        $waypoint = new Waypoint(new Position(1.0, 2.0));

        $this->expectException(\InvalidArgumentException::class);
        $waypoint->setHdop(INF);
    }

    public function testWaypointRejectsInvalidDgpsStation(): void
    {
        $waypoint = new Waypoint(new Position(1.0, 2.0));

        $this->expectException(\InvalidArgumentException::class);
        $waypoint->setDgpsStationId(1024);
    }

    public function testFeaturePropertyAccess(): void
    {
        $feature = new Feature(null, (object) ['name' => 'Peak', 'elevation' => 1000]);

        $this->assertSame('Peak', $feature->getProperty('name'));
        $this->assertSame(1000, $feature->getProperty('elevation'));
        $this->assertNull($feature->getProperty('missing'));
    }

    public function testFeatureCanHaveNullGeometry(): void
    {
        $feature = new Feature(null, null);

        $this->assertNull($feature->getGeometry());
        $this->assertNull($feature->getProperties());
    }

    public function testFeatureIdKeepsScalarType(): void
    {
        $feature = new Feature();
        $feature->setId(42);

        $this->assertSame(42, $feature->getId());
    }

    public function testContainerHierarchy(): void
    {
        $child = new \GeoData\Model\Container();
        $child->setName('Favourites');
        $child->addFeature(new Feature(new Point(new Position(1.0, 2.0))));

        $root = new \GeoData\Model\Container();
        $root->setId('root');
        $root->setName('Places');
        $root->addContainer($child);

        $document = new Document();
        $document->addContainer($root);

        $this->assertCount(1, $document->getContainers());
        $this->assertCount(1, $document->getContainers()[0]->getContainers());
        $this->assertSame('Favourites', $document->getContainers()[0]->getContainers()[0]->getName());
    }
}
