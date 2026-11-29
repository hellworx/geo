<?php

namespace Tests\Geo\Model;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Document;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\XmlElement;
use Geo\Model\Feature;
use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use Geo\Model\Metadata;
use Geo\Model\Metadata\Bounds;
use Geo\Model\Metadata\Copyright;
use Geo\Model\Metadata\Link;
use Geo\Model\Metadata\Person;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    public function testFeatureExposesIdGeometryPropertiesAndForeignMembers(): void
    {
        $geometry = new Point(new Position(19.0, 50.0));
        $properties = (object) ['name' => 'Warsaw'];
        $feature = new Feature($geometry, $properties, 'id-1');
        $bbox = new BoundingBox([19.0, 50.0, 19.0, 50.0]);
        $feature->setBoundingBox($bbox);
        $feature->setForeignMember('extra', 42);

        $this->assertSame('id-1', $feature->getId());
        $this->assertTrue($feature->hasId());
        $this->assertSame($geometry, $feature->getGeometry());
        $this->assertSame($properties, $feature->getProperties());
        $this->assertSame('Warsaw', $feature->getProperty('name'));
        $this->assertNull($feature->getProperty('missing'));
        $this->assertSame($bbox, $feature->getBoundingBox());
        $this->assertSame(['extra' => 42], $feature->getForeignMembers());
    }

    public function testFeatureWithoutIdReportsNoId(): void
    {
        $feature = new Feature();

        $this->assertNull($feature->getId());
        $this->assertFalse($feature->hasId());
        $this->assertNull($feature->getProperties());
    }

    public function testGpsObjectsAndFeaturesShareTheFeatureContract(): void
    {
        $objects = [
            new Feature(new Point(new Position(1.0, 2.0))),
            new Waypoint(new Position(1.0, 2.0)),
            new Route(),
            new Track(),
        ];

        foreach ($objects as $object) {
            $this->assertInstanceOf(FeatureInterface::class, $object);
            $this->assertFalse($object->hasId());
        }
    }

    public function testDocumentKeepsFeaturesOrBareGeometryButNotBoth(): void
    {
        $document = new Document();
        $metadata = new Metadata();
        $feature = new Feature(new Point(new Position(1.0, 2.0)));
        $bbox = new BoundingBox([1.0, 2.0, 1.0, 2.0]);
        $document->setMetadata($metadata);
        $document->addFeature($feature);
        $document->setRootType('FeatureCollection');
        $document->setBoundingBox($bbox);
        $document->setForeignMember('source', 'test');
        $document->setCreator('test-suite');
        $document->setVersion('1.1');

        $this->assertSame($metadata, $document->getMetadata());
        $this->assertSame([$feature], $document->getFeatures());
        $this->assertNull($document->getGeometry());
        $this->assertSame('FeatureCollection', $document->getRootType());
        $this->assertSame($bbox, $document->getBoundingBox());
        $this->assertSame(['source' => 'test'], $document->getForeignMembers());
        $this->assertSame('test-suite', $document->getCreator());
        $this->assertSame('1.1', $document->getVersion());
        $this->assertSame([], $document->getExtensions()->all());

        $document->setGeometry(new GeometryCollection([]));
        $this->assertSame([], $document->getFeatures());
        $this->assertInstanceOf(GeometryCollection::class, $document->getGeometry());

        $document->addFeature($feature);
        $this->assertSame([$feature], $document->getFeatures());
        $this->assertNull($document->getGeometry());
    }

    public function testMetadataKeepsRawTimeAndClearsItWhenTimeIsSet(): void
    {
        $metadata = new Metadata();
        $metadata->setName('Trip');
        $metadata->setDescription('A trip');
        $metadata->setKeywords('hike, gps');
        $metadata->setTimeString('2026-01-02T03:04:05.123456789Z');

        $this->assertSame('Trip', $metadata->getName());
        $this->assertSame('A trip', $metadata->getDescription());
        $this->assertSame('hike, gps', $metadata->getKeywords());
        $this->assertSame('2026-01-02T03:04:05.123456789Z', $metadata->getTimeString());
        $this->assertSame('2026-01-02T03:04:05.123456', $metadata->getTime()?->format('Y-m-d\TH:i:s.u'));

        $time = new \DateTimeImmutable('2026-01-03T04:05:06Z');
        $metadata->setTime($time);
        $this->assertSame($time, $metadata->getTime());
        $this->assertNull($metadata->getTimeString());
    }

    public function testMetadataKeepsLinksAuthorCopyrightBoundsAndProperties(): void
    {
        $metadata = new Metadata();
        $author = new Person('Jane', 'jane', 'example.com');
        $author->addLink(new Link('https://example.com', 'site', 'text/html'));
        $copyright = new Copyright('Jane', '2026', 'MIT');
        $bounds = new Bounds(49.0, 18.0, 51.0, 20.0);
        $metadata->setAuthor($author);
        $metadata->setCopyright($copyright);
        $metadata->setBounds($bounds);
        $metadata->addLink(new Link('https://example.com/trip'));
        $metadata->setProperty('kml:name', 'Trip');
        $metadata->setProperties(['a' => 1]);

        $this->assertSame($author, $metadata->getAuthor());
        $this->assertSame($copyright, $metadata->getCopyright());
        $this->assertSame($bounds, $metadata->getBounds());
        $this->assertCount(1, $metadata->getLinks());
        $this->assertSame(['a' => 1], $metadata->getProperties());
        $this->assertSame(1, $metadata->getProperty('a'));
        $this->assertSame('jane@example.com', $author->getEmail());
        $this->assertSame('2026', $copyright->getYear());
    }

    public function testMetadataRejectsInvalidTimeStrings(): void
    {
        $metadata = new Metadata();

        foreach (['not-a-time', '2026-01-02', '2026-02-30T03:04:05Z'] as $value) {
            try {
                $metadata->setTimeString($value);
                $this->fail('the time string "' . $value . '" must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('time string', $exception->getMessage());
            }
        }
    }

    public function testMetadataTimeStringRequiresUppercaseAndValidTimezone(): void
    {
        $metadata = new Metadata();

        foreach ([
            '2026-01-02T03:04:05',
            '2026-01-02T03:04:05Z',
            '2026-01-02T03:04:05+14:00',
            '2026-01-02T03:04:05-14:00',
            '2026-01-02T03:04:05+13:59',
            '2026-01-02T03:04:05-00:00',
            '2026-01-02T03:04:05.123456+14:00',
        ] as $value) {
            $metadata->setTimeString($value);
            $this->assertSame($value, $metadata->getTimeString());
        }

        foreach ([
            '2026-01-02t03:04:05Z',
            '2026-01-02T03:04:05z',
            '2026-01-02T03:04:05+14:01',
            '2026-01-02T03:04:05-14:30',
            '2026-01-02T03:04:05+15:00',
            '2026-01-02T03:04:05+13:60',
            '2026-01-02T03:04:05+99:99',
        ] as $value) {
            $this->assertInvalid(fn () => $metadata->setTimeString($value), 'time string');
        }
    }

    public function testMetadataTimeStringCanBeRepeatedlyUpdatedAndCleared(): void
    {
        $metadata = new Metadata();
        $metadata->setTimeString('2026-01-02T03:04:05Z');
        $this->assertSame('2026-01-02T03:04:05', $metadata->getTime()?->format('Y-m-d\TH:i:s'));

        $metadata->setTimeString('2026-05-06T07:08:09+02:00');
        $this->assertSame('2026-05-06T07:08:09+02:00', $metadata->getTimeString());
        $this->assertSame(
            '2026-05-06T05:08:09',
            $metadata->getTime()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s')
        );

        $metadata->setTimeString(null);
        $this->assertNull($metadata->getTimeString());
        $this->assertNull($metadata->getTime());
    }

    public function testCopyrightRejectsInvalidYear(): void
    {
        $this->assertInvalid(fn () => new Copyright('Jane', '26'), 'gYear');
    }

    public function testCopyrightAcceptsValidYearTimezones(): void
    {
        foreach (['2026', '2026Z', '2026+14:00', '2026-14:00', '2026-05:30', '2026+13:59'] as $year) {
            $copyright = new Copyright('Jane', $year);
            $this->assertSame($year, $copyright->getYear());
        }
    }

    public function testCopyrightRejectsOutOfRangeYearTimezones(): void
    {
        foreach (['2026+14:01', '2026-14:30', '2026+15:00', '2026+13:60', '2026+99:99'] as $year) {
            $this->assertInvalid(fn () => new Copyright('Jane', $year), 'gYear');
        }
    }

    public function testBoundsValidateOrderingAndRanges(): void
    {
        $bounds = new Bounds(49.0, 18.0, 51.0, 20.0);
        $this->assertSame(49.0, $bounds->getMinLatitude());
        $this->assertSame(18.0, $bounds->getMinLongitude());
        $this->assertSame(51.0, $bounds->getMaxLatitude());
        $this->assertSame(20.0, $bounds->getMaxLongitude());

        $this->assertInvalid(fn () => new Bounds(51.0, 18.0, 49.0, 20.0), 'ordered');
    }

    public function testDocumentExtensionsAcceptPreservedMarkup(): void
    {
        $document = new Document();
        $document->getExtensions()->add(new XmlElement('urn:test', 'extra'));

        $this->assertCount(1, $document->getExtensions()->all());
    }

    /**
     * @return array<string, array{callable(): mixed, string}>
     */
    public static function invalidModelArrays(): array
    {
        return [
            'document features' => [
                static fn () => (new Document())->setFeatures([new \stdClass()]),
                'Document feature at index 0',
            ],
            'geometry collection' => [
                static fn () => new GeometryCollection([new \stdClass()]),
                'GeometryCollection geometry at index 0',
            ],
            'multi point' => [
                static fn () => new MultiPoint([new \stdClass()]),
                'MultiPoint position at index 0',
            ],
            'multi line string' => [
                static fn () => new MultiLineString([new \stdClass()]),
                'MultiLineString line at index 0',
            ],
            'polygon' => [
                static fn () => new Polygon([new \stdClass()]),
                'Polygon ring at index 0',
            ],
            'multi polygon' => [
                static fn () => new MultiPolygon([new \stdClass()]),
                'MultiPolygon polygon at index 0',
            ],
            'route' => [
                static fn () => new Route([new \stdClass()]),
                'Route point at index 0',
            ],
            'track' => [
                static fn () => new Track([new \stdClass()]),
                'Track segment at index 0',
            ],
            'track segment' => [
                static fn () => new TrackSegment([new \stdClass()]),
                'TrackSegment point at index 0',
            ],
            'extension bag' => [
                static fn () => new ExtensionBag([new \stdClass()]),
                'ExtensionBag element at index 0',
            ],
        ];
    }

    /**
     * @param callable(): mixed $factory
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidModelArrays')]
    public function testRejectsInvalidModelArrayElements(callable $factory, string $message): void
    {
        $this->assertInvalid($factory, $message);
    }

    private function assertInvalid(callable $factory, string $message): void
    {
        try {
            $factory();
            $this->fail('the value must be rejected');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
