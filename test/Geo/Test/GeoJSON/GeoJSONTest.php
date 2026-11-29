<?php

namespace Tests\Geo\GeoJSON;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\Exception\RuntimeException;
use Geo\GeoJSON\GeoJSONReader;
use Geo\GeoJSON\GeoJSONWriter;
use Geo\GPX\GPXReader;
use Geo\GPX\GPXWriter;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\LinearRing;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\RoutePoint;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\GPS\TrackSegment;
use Geo\Model\GPS\Waypoint;
use PHPUnit\Framework\TestCase;

final class GeoJSONTest extends TestCase
{
    private GeoJSONReader $reader;
    private GeoJSONWriter $writer;

    protected function setUp(): void
    {
        $this->reader = new GeoJSONReader();
        $this->writer = new GeoJSONWriter();
    }

    public function testReadsPointGeometry(): void
    {
        $document = $this->reader->readString('{"type":"Point","coordinates":[19.9,50.0,220.5]}');

        $geometry = $document->getGeometry();
        $this->assertInstanceOf(Point::class, $geometry);
        $this->assertSame(19.9, $geometry->getPosition()?->getLongitude());
        $this->assertSame(220.5, $geometry->getPosition()?->getAltitude());
    }

    public function testReadsAllGeometryTypes(): void
    {
        $cases = [
            '{"type":"MultiPoint","coordinates":[[1,2],[3,4]]}' => MultiPoint::class,
            '{"type":"LineString","coordinates":[[1,2],[3,4]]}' => LineString::class,
            '{"type":"MultiLineString","coordinates":[[[1,2],[3,4]]]}' => MultiLineString::class,
            '{"type":"Polygon","coordinates":[[[0,0],[1,0],[1,1],[0,0]]]}' => Polygon::class,
            '{"type":"MultiPolygon","coordinates":[[[[0,0],[1,0],[1,1],[0,0]]]]}' => MultiPolygon::class,
            '{"type":"GeometryCollection","geometries":[{"type":"Point","coordinates":[1,2]}]}' => GeometryCollection::class,
        ];

        foreach ($cases as $json => $class) {
            $document = $this->reader->readString($json);
            $this->assertInstanceOf($class, $document->getGeometry(), $json);
        }
    }

    public function testReadsEmptyGeometryCollection(): void
    {
        $document = $this->reader->readString('{"type":"GeometryCollection","geometries":[]}');

        $geometry = $document->getGeometry();
        $this->assertInstanceOf(GeometryCollection::class, $geometry);
        $this->assertSame([], $geometry->getGeometries());
    }

    public function testReadsFeatureCollectionWithAllFeatureDetails(): void
    {
        $json = <<<'JSON'
{
  "type": "FeatureCollection",
  "bbox": [10.0, 20.0, 30.0, 40.0],
  "name": "Sample",
  "features": [
    {
      "type": "Feature",
      "id": 42,
      "bbox": [10.0, 20.0, 11.0, 21.0],
      "geometry": {"type": "Point", "coordinates": [10.5, 20.5]},
      "properties": {"name": "Peak", "elevation": 1000, "tags": ["a", "b"], "nested": {"x": 0.5}},
      "title": "foreign"
    },
    {
      "type": "Feature",
      "geometry": null,
      "properties": null
    }
  ]
}
JSON;

        $document = $this->reader->readString($json);

        $this->assertSame('FeatureCollection', $document->getRootType());
        $this->assertCount(2, $document->getFeatures());
        $this->assertNotNull($document->getBoundingBox());
        $this->assertSame('Sample', $document->getForeignMembers()['name']);

        $feature = $document->getFeatures()[0];
        $this->assertSame(42, $feature->getId());
        $this->assertSame('Peak', $feature->getProperty('name'));
        $this->assertSame(['a', 'b'], $feature->getProperty('tags'));
        $this->assertNotNull($feature->getBoundingBox());
        $this->assertSame('foreign', $feature->getForeignMembers()['title']);

        $second = $document->getFeatures()[1];
        $this->assertNull($second->getGeometry());
        $this->assertNull($second->getProperties());
        $this->assertFalse($second->hasId());
    }

    public function testReadsFeatureRoot(): void
    {
        $json = '{"type":"Feature","id":"f1","geometry":{"type":"LineString","coordinates":[[1,2],[3,4]]},"properties":{"a":1}}';

        $document = $this->reader->readString($json);

        $this->assertSame('Feature', $document->getRootType());
        $this->assertCount(1, $document->getFeatures());
        $this->assertSame('f1', $document->getFeatures()[0]->getId());
    }

    public function testPreservesAdditionalOrdinates(): void
    {
        $document = $this->reader->readString('{"type":"Point","coordinates":[1,2,3,4,5]}');

        $this->assertSame([1.0, 2.0, 3.0, 4.0, 5.0], $document->getGeometry()?->getPosition()?->toArray());
    }

    public function testPreservesGeometryForeignMembers(): void
    {
        $json = '{"type":"Point","coordinates":[1,2],"custom":{"type":"LineString","coordinates":[[0,0],[1,1]]}}';

        $geometry = $this->reader->readString($json)->getGeometry();
        $this->assertInstanceOf(Point::class, $geometry);
        $this->assertInstanceOf(\stdClass::class, $geometry->getForeignMembers()['custom']);
    }

    public function testRejectsInapplicableStandardMembers(): void
    {
        foreach ([
            '{"type":"Point","coordinates":[1,2],"geometries":[]}' => 'Point geometry',
            '{"type":"LineString","coordinates":[[1,2],[3,4]],"geometries":[]}' => 'LineString geometry',
            '{"type":"GeometryCollection","coordinates":[],"geometries":[]}' => 'GeometryCollection',
        ] as $json => $context) {
            try {
                $this->reader->readString($json);
                $this->fail(sprintf('Expected %s to be rejected.', $context));
            } catch (ParseException $exception) {
                $this->assertStringContainsString($context, $exception->getMessage());
            }
        }
    }

    public function testAcceptsGeometryTypesWithoutForeignStandardMembers(): void
    {
        $point = $this->reader->readString('{"type":"Point","coordinates":[1,2]}')->getGeometry();
        $this->assertInstanceOf(Point::class, $point);
        $this->assertSame([], $point->getForeignMembers());

        $collection = $this->reader->readString(
            '{"type":"GeometryCollection","geometries":[{"type":"Point","coordinates":[1,2]}]}'
        )->getGeometry();
        $this->assertInstanceOf(GeometryCollection::class, $collection);
        $this->assertCount(1, $collection->getGeometries());
        $this->assertSame([], $collection->getForeignMembers());
    }

    public function testReadsAndWritesEmptyPointCoordinates(): void
    {
        $document = $this->reader->readString('{"type":"Point","coordinates":[]}');
        $this->assertInstanceOf(Point::class, $document->getGeometry());
        $this->assertTrue($document->getGeometry()?->isEmpty());

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Point', $decoded['type']);
        $this->assertSame([], $decoded['coordinates']);
    }

    public function testWritesFeatureCollectionAndRoundTrips(): void
    {
        $document = $this->reader->readString(<<<'JSON'
{"type":"FeatureCollection","bbox":[10,20,0,30,40,10],"generator":"tests","features":[
{"type":"Feature","id":7,"geometry":{"type":"Point","coordinates":[10.5,20.5,1.0]},"properties":{"name":"A"}},
{"type":"Feature","geometry":{"type":"LineString","coordinates":[[1,2],[3,4]]},"properties":{}}
]}
JSON);

        $json = $this->writer->writeString($document);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('FeatureCollection', $decoded['type']);
        $this->assertSame([10.0, 20.0, 0.0, 30.0, 40.0, 10.0], $decoded['bbox']);
        $this->assertCount(2, $decoded['features']);
        $this->assertSame(7, $decoded['features'][0]['id']);
        $this->assertSame('A', $decoded['features'][0]['properties']['name']);
        $this->assertSame([10.5, 20.5, 1.0], $decoded['features'][0]['geometry']['coordinates']);
        $this->assertSame('tests', $decoded['generator']);

        $roundTripped = $this->reader->readString($json);
        $this->assertCount(2, $roundTripped->getFeatures());
        $this->assertSame(7, $roundTripped->getFeatures()[0]->getId());
        $this->assertSame('tests', $roundTripped->getForeignMembers()['generator']);
    }

    public function testWritesGeometryRootAndFeatureRoot(): void
    {
        $document = new Document();
        $document->setGeometry(new Point(new Position(19.9, 50.0)));

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Point', $decoded['type']);
        $this->assertSame([19.9, 50.0], $decoded['coordinates']);

        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0)), (object) ['a' => 1]));
        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Feature', $decoded['type']);
        $this->assertSame(['a' => 1], $decoded['properties']);
    }

    public function testBareGeometryRootValidatesDocumentBboxDimensions(): void
    {
        $document = new Document();
        $document->setRootType('Geometry');
        $document->setGeometry(new Point(new Position(1.0, 2.0, 3.0)));
        $document->setBoundingBox(new BoundingBox([0.0, 0.0, 2.0, 2.0]));

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testWritesNullGeometryAndProperties(): void
    {
        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(null, null));

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($decoded['geometry']);
        $this->assertNull($decoded['properties']);
    }

    public function testFeatureRootRequiresExactlyOneFeature(): void
    {
        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0))));
        $document->addFeature(new Feature(new Point(new Position(3.0, 4.0))));

        $this->expectException(InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testForeignMembersCannotOverwriteStandardMembers(): void
    {
        $document = new Document();
        $document->setRootType('FeatureCollection');
        foreach (['features', 'type', 'coordinates', 'geometries', 'geometry', 'properties', 'bbox'] as $name) {
            $document->setForeignMember($name, 'bad');
        }
        $feature = new Feature(new Point(new Position(1.0, 2.0)));
        foreach (['geometry', 'id', 'coordinates', 'geometries', 'features', 'bbox', 'type', 'properties'] as $name) {
            $feature->setForeignMember($name, 'bad');
        }
        $document->addFeature($feature);

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['type', 'features'], array_keys($decoded));
        $this->assertSame('Point', $decoded['features'][0]['geometry']['type']);
        $this->assertSame(['type', 'geometry', 'properties'], array_keys($decoded['features'][0]));
    }

    public function testGeometryRootForeignMembersCannotOverwriteStandardMembers(): void
    {
        $point = new Point(new Position(1.0, 2.0));
        foreach (['coordinates', 'geometries', 'features', 'geometry', 'properties', 'bbox'] as $name) {
            $point->setForeignMember($name, 'bad');
        }
        $document = new Document();
        $document->setGeometry($point);
        foreach (['type', 'bbox', 'coordinates', 'geometries', 'features', 'geometry', 'properties'] as $name) {
            $document->setForeignMember($name, 'bad');
        }

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['type', 'coordinates'], array_keys($decoded));
        $this->assertSame([1.0, 2.0], $decoded['coordinates']);
    }

    public function testWriterCorrectsRingWinding(): void
    {
        $document = new Document();
        $document->setGeometry(new Polygon([
            new LinearRing([
                new Position(0.0, 0.0),
                new Position(0.0, 1.0),
                new Position(1.0, 0.0),
                new Position(0.0, 0.0),
            ]),
        ]));

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $ring = $decoded['coordinates'][0];
        $this->assertSame([0.0, 0.0], $ring[0]);
        $this->assertSame([1.0, 0.0], $ring[1]);
        $this->assertSame([0.0, 1.0], $ring[2]);
    }

    public function testKeepsExteriorRingWindingAcrossAntimeridian(): void
    {
        $ring = new LinearRing([
            new Position(179.0, 0.0),
            new Position(-179.0, 0.0),
            new Position(-179.0, 1.0),
            new Position(179.0, 1.0),
            new Position(179.0, 0.0),
        ]);
        $document = new Document();
        $document->setRootType('Geometry');
        $document->setGeometry(new Polygon([$ring]));

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(
            [[179.0, 0.0], [-179.0, 0.0], [-179.0, 1.0], [179.0, 1.0], [179.0, 0.0]],
            $decoded['coordinates'][0]
        );
    }

    public function testInvalidStructuresAreRejectedByTheModel(): void
    {
        $cases = [
            'one-point LineString' => static fn () => new LineString([new Position(1.0, 2.0)]),
            'open ring' => static fn () => new LinearRing([
                new Position(0.0, 0.0), new Position(1.0, 0.0), new Position(1.0, 1.0),
            ]),
            'empty MultiLineString line' => static fn () => new MultiLineString([new LineString([])]),
        ];

        foreach ($cases as $case => $factory) {
            try {
                $factory();
                $this->fail($case . ' must be rejected');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testReaderAndWriterAgreeOnInvalidStructures(): void
    {
        $cases = [
            'one-point LineString' => '{"type":"LineString","coordinates":[[1,2]]}',
            'three-position ring' => '{"type":"Polygon","coordinates":[[[0,0],[1,0],[1,1]]]}',
            'unclosed ring' => '{"type":"Polygon","coordinates":[[[0,0],[1,0],[1,1],[0,1]]]}',
            'empty nested ring' => '{"type":"Polygon","coordinates":[[]]}',
            'ringless polygon in MultiPolygon' => '{"type":"MultiPolygon","coordinates":[[[]]]}',
            'empty line in MultiLineString' => '{"type":"MultiLineString","coordinates":[[]]}',
        ];

        foreach ($cases as $case => $json) {
            try {
                $this->reader->readString($json);
                $this->fail('the reader must reject an ' . $case);
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWriterWrapsJsonEncodingProblems(): void
    {
        $cases = [
            'non-finite property' => (object) ['value' => INF],
            'malformed UTF-8' => (object) ['value' => "\xB1\x31"],
            'excessive depth' => self::deepArray(600),
        ];

        foreach ($cases as $case => $properties) {
            $document = new Document();
            $document->addFeature(new Feature(new Point(new Position(1.0, 2.0)), $properties));

            try {
                $this->writer->writeString($document);
                $this->fail('a ' . $case . ' must be reported');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('Unable to encode GeoJSON', $exception->getMessage(), $case);
            }
        }
    }

    public function testRejectsInvalidJsonAndRoots(): void
    {
        foreach (['{nope', '[1,2,3]', '{"type":"Circle","coordinates":[1,2]}'] as $json) {
            try {
                $this->reader->readString($json);
                $this->fail('invalid GeoJSON must be rejected: ' . $json);
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testWritesFileStreamingFeatureCollection(): void
    {
        $document = new Document();
        $document->setRootType('FeatureCollection');
        for ($i = 0; $i < 3; $i++) {
            $document->addFeature(new Feature(
                new Point(new Position((float) $i, (float) $i)),
                (object) ['index' => $i]
            ));
        }
        $document->setForeignMember('generator', 'stream-test');

        $path = tempnam(sys_get_temp_dir(), 'geo-');
        $this->assertNotFalse($path);
        try {
            $this->writer->writeFile($document, $path);
            $contents = file_get_contents($path);
            $this->assertNotFalse($contents);

            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('FeatureCollection', $decoded['type']);
            $this->assertCount(3, $decoded['features']);
            $this->assertSame('stream-test', $decoded['generator']);

            $reloaded = $this->reader->readFile($path);
            $this->assertCount(3, $reloaded->getFeatures());
        } finally {
            unlink($path);
        }
    }

    public function testStreamsFeaturesWithNestedValuesAndEscapes(): void
    {
        $json = '{"type":"FeatureCollection","features":['
            . '{"type":"Feature","id":1,"geometry":{"type":"Point","coordinates":[1,2]},'
            . '"properties":{"text":"a , ] } [ { \" quote","nested":{"list":[[1,2],[3,4]]}}}'
            . ',{"type":"Feature","geometry":null,"properties":{"x":true}}'
            . '],"foreign":"ignored"}';
        $path = $this->writeFixture($json);

        try {
            $features = iterator_to_array($this->reader->streamFeatures($path), false);
        } finally {
            unlink($path);
        }

        $this->assertCount(2, $features);
        $this->assertSame(1, $features[0]->getId());
        $this->assertSame('a , ] } [ { " quote', $features[0]->getProperty('text'));
        $this->assertSame([[1, 2], [3, 4]], $features[0]->getProperty('nested')->list ?? null);
        $this->assertNull($features[1]->getGeometry());
        $this->assertTrue($features[1]->getProperty('x'));
    }

    public function testStreamsFeaturesAcrossChunkBoundaries(): void
    {
        $features = [];
        for ($index = 0; $index < 300; $index++) {
            $features[] = '{"type":"Feature","geometry":{"type":"Point","coordinates":[1.5,2.5]},'
                . '"properties":{"index":' . $index . ',"pad":"' . str_repeat('x', 500) . '"}}';
        }
        $path = $this->writeFixture('{"type":"FeatureCollection","features":[' . implode(',', $features) . ']}');

        try {
            $count = 0;
            $last = null;
            foreach ($this->reader->streamFeatures($path) as $feature) {
                $count++;
                $last = $feature;
            }
        } finally {
            unlink($path);
        }

        $this->assertSame(300, $count);
        $this->assertSame(299, $last?->getProperty('index'));
    }

    public function testStreamsFeatureRootAndSkipsBareGeometry(): void
    {
        $featurePath = $this->writeFixture(
            '{"type":"Feature","geometry":{"type":"Point","coordinates":[1,2]},"properties":{}}'
        );
        $geometryPath = $this->writeFixture('{"type":"Point","coordinates":[1,2]}');

        try {
            $features = iterator_to_array($this->reader->streamFeatures($featurePath), false);
            $this->assertCount(1, $features);
            $this->assertSame([], iterator_to_array($this->reader->streamFeatures($geometryPath), false));
        } finally {
            unlink($featurePath);
            unlink($geometryPath);
        }
    }

    public function testStreamRejectsInvalidJsonAndMissingFile(): void
    {
        $path = $this->writeFixture('{"type":"FeatureCollection","features":[{"type":"Feature",}]}');

        try {
            iterator_to_array($this->reader->streamFeatures($path), false);
            $this->fail('invalid features must be rejected');
        } catch (ParseException) {
            $this->addToAssertionCount(1);
        } finally {
            unlink($path);
        }

        $path = $this->writeFixture('{"features":[]}');

        try {
            iterator_to_array($this->reader->streamFeatures($path), false);
            $this->fail('a missing root type must be rejected');
        } catch (ParseException) {
            $this->addToAssertionCount(1);
        } finally {
            unlink($path);
        }

        $this->expectException(ParseException::class);
        iterator_to_array($this->reader->streamFeatures('/nonexistent/file.geojson'), false);
    }

    public function testStreamRejectsMalformedRootObjects(): void
    {
        $cases = [
            'leading comma' => '{,"type":"FeatureCollection","features":[]}',
            'double comma' => '{"type":"FeatureCollection",,"features":[]}',
            'missing comma' => '{"type":"FeatureCollection" "features":[]}',
            'trailing comma' => '{"type":"FeatureCollection","features":[],}',
        ];

        foreach ($cases as $name => $json) {
            $path = $this->writeFixture($json);
            try {
                iterator_to_array($this->reader->streamFeatures($path), false);
                $this->fail($name . ' must be rejected');
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            } finally {
                unlink($path);
            }
        }
    }

    public function testStreamRejectsMalformedFeatureArrays(): void
    {
        $cases = [
            'leading comma' => '{"type":"FeatureCollection","features":[,]}',
            'double comma' => '{"type":"FeatureCollection","features":['
                . '{"type":"Feature","geometry":null,"properties":{}}'
                . ',,{"type":"Feature","geometry":null,"properties":{}}]}',
            'missing comma' => '{"type":"FeatureCollection","features":['
                . '{"type":"Feature","geometry":null,"properties":{}}'
                . '{"type":"Feature","geometry":null,"properties":{}}]}',
            'trailing comma' => '{"type":"FeatureCollection","features":['
                . '{"type":"Feature","geometry":null,"properties":{}},]}',
        ];

        foreach ($cases as $case => $json) {
            $path = $this->writeFixture($json);
            try {
                iterator_to_array($this->reader->streamFeatures($path), false);
                $this->fail('the stream must reject a ' . $case);
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            } finally {
                unlink($path);
            }
        }
    }

    public function testStreamRejectsInvalidSkippedRootValues(): void
    {
        $cases = [
            'invalid primitive' => '{"type":"FeatureCollection","features":[],"generator":tru}',
            'invalid object' => '{"type":"FeatureCollection","features":[],"meta":{"x":}}',
        ];

        foreach ($cases as $case => $json) {
            $path = $this->writeFixture($json);
            try {
                iterator_to_array($this->reader->streamFeatures($path), false);
                $this->fail('the stream must reject an ' . $case);
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            } finally {
                unlink($path);
            }
        }
    }

    public function testStreamRejectsUnknownRootTypesAndInvalidBareGeometry(): void
    {
        $cases = [
            'unknown type' => '{"type":"Circle","coordinates":[1,2]}',
            'invalid bare geometry' => '{"type":"Point","coordinates":["x",2]}',
        ];

        foreach ($cases as $case => $json) {
            $path = $this->writeFixture($json);
            try {
                iterator_to_array($this->reader->streamFeatures($path), false);
                $this->fail('the stream must reject an ' . $case);
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            } finally {
                unlink($path);
            }
        }
    }

    public function testIncrementalWriterWritesAFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-incremental-');
        $this->assertNotFalse($path);

        try {
            $writer = new GeoJSONWriter();
            $writer->start($path, new \Geo\Model\Geometry\BoundingBox([0.0, 0.0, 1.0, 1.0]));
            $writer->writeFeature(new Feature(new Point(new Position(0.5, 0.5))));
            $this->assertNull($writer->end());

            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame([0.0, 0.0, 1.0, 1.0], $decoded['bbox']);
            $this->assertCount(1, $decoded['features']);
        } finally {
            unlink($path);
        }
    }

    public function testRejectsFullDocumentWhileIncrementalDocumentIsOpen(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-incremental-');
        $this->assertNotFalse($path);

        try {
            $writer = new GeoJSONWriter();
            $writer->start($path);
            try {
                $writer->writeString(new Document());
                $this->fail('writeString() must be rejected while start() is open.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            @unlink($path);
            foreach (glob($path . '.tmp.*') ?: [] as $temporary) {
                @unlink($temporary);
            }
        }
    }

    public function testRejectsFileWriteWhileIncrementalMemoryDocumentIsOpen(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-incremental-');
        $this->assertNotFalse($path);

        try {
            $writer = new GeoJSONWriter();
            $writer->startString();
            try {
                $writer->writeFile(new Document(), $path);
                $this->fail('writeFile() must be rejected while startString() is open.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            @unlink($path);
        }
    }

    public function testGpsFeaturesMapWithTypeAndSegmentMetadata(): void
    {
        $document = new Document();
        $document->addFeature($this->waypoint());
        $document->addFeature($this->route());

        $track = new Track();
        $track->setName('Morning');
        $track->addSegment(new TrackSegment([$this->trackPoint(1.0, 2.0, 10.0), $this->trackPoint(3.0, 4.0, 20.0)]));
        $track->addSegment(new TrackSegment([$this->trackPoint(5.0, 6.0, null)]));
        $document->addFeature($track);

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(4, $decoded['features']);

        $this->assertSame('waypoint', $decoded['features'][0]['properties']['gpxType']);
        $this->assertSame('route', $decoded['features'][1]['properties']['gpxType']);
        $this->assertSame(['2026-01-02T03:04:05Z', '2026-01-02T03:04:06Z'], $decoded['features'][1]['properties']['coordTimes']);

        $this->assertSame('track', $decoded['features'][2]['properties']['gpxType']);
        $this->assertSame('Morning', $decoded['features'][2]['properties']['gpxTrack']);
        $this->assertSame(0, $decoded['features'][2]['properties']['gpxSegment']);
        $this->assertSame('LineString', $decoded['features'][2]['geometry']['type']);
        $this->assertSame(1, $decoded['features'][3]['properties']['gpxSegment']);
        $this->assertSame('Point', $decoded['features'][3]['geometry']['type']);
    }

    public function testTimedWaypointGetsOneElementCoordTimesAndKeepsTime(): void
    {
        $waypoint = $this->waypoint();
        $waypoint->setTimeString('2026-01-02T03:04:05Z');
        $document = new Document();
        $document->addFeature($waypoint);

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $properties = $decoded['features'][0]['properties'];

        $this->assertSame(['2026-01-02T03:04:05Z'], $properties['coordTimes']);
        $this->assertSame('2026-01-02T03:04:05Z', $properties['time']);
    }

    public function testDuplicateTrackNamesAreAllocatedConsistently(): void
    {
        $document = new Document();
        $document->addFeature($this->track('Same', 1.0));
        $document->addFeature($this->track('Same', 5.0));

        $full = $this->writer->writeString($document);
        $incremental = $this->writeIncremental($document);
        $this->assertSame($full, $incremental);

        $decoded = json_decode($full, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(
            ['Same', 'track-0'],
            array_map(static fn (array $feature): string => $feature['properties']['gpxTrack'], $decoded['features'])
        );
        $this->assertSame(
            ['Same', 'Same'],
            array_map(static fn (array $feature): string => $feature['properties']['name'], $decoded['features'])
        );
    }

    public function testTrackNameAllocationAvoidsLiteralGeneratedNames(): void
    {
        $document = new Document();
        $document->addFeature($this->track('track-0', 1.0));
        $document->addFeature($this->track(null, 5.0));
        $document->addFeature($this->track('track-1', 9.0));

        $full = $this->writer->writeString($document);
        $incremental = $this->writeIncremental($document);
        $this->assertSame($full, $incremental);

        $decoded = json_decode($full, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(
            ['track-0', 'track-1', 'track-2'],
            array_map(static fn (array $feature): string => $feature['properties']['gpxTrack'], $decoded['features'])
        );
        $this->assertSame('track-0', $decoded['features'][0]['properties']['name']);
        $this->assertArrayNotHasKey('name', $decoded['features'][1]['properties']);
        $this->assertSame('track-1', $decoded['features'][2]['properties']['name']);
    }

    public function testDuplicateTrackNamesRoundTripToSeparateGpxTracks(): void
    {
        $document = new Document();
        $document->addFeature($this->track('Duplicate', 1.0));
        $document->addFeature($this->track('Duplicate', 5.0));

        $reloaded = $this->reader->readString($this->writer->writeString($document));
        $gpx = (new GPXWriter())->writeString($reloaded);
        $tracks = array_values(array_filter(
            (new GPXReader())->readString($gpx)->getFeatures(),
            static fn (object $feature): bool => $feature instanceof Track
        ));

        $this->assertCount(2, $tracks);
        $this->assertSame(['Duplicate', 'Duplicate'], array_map(
            static fn (Track $track): ?string => $track->getName(),
            $tracks
        ));
        $this->assertCount(1, $tracks[0]->getSegments());
        $this->assertCount(1, $tracks[1]->getSegments());
    }

    public function testIncrementalFilePreservesDestinationOnFeatureFailure(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-atomic-');
        $this->assertNotFalse($path);
        file_put_contents($path, 'original');

        try {
            $writer = new GeoJSONWriter();
            $writer->start($path);
            $writer->writeFeature(new Feature(new Point(new Position(1.0, 2.0))));

            $invalid = new Feature(new Point(new Position(1.0, 2.0, 3.0)));
            $invalid->setBoundingBox(new BoundingBox([0.0, 0.0, 2.0, 2.0]));
            try {
                $writer->writeFeature($invalid);
                $this->fail('a mid-stream validation failure must be reported');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }

            $this->assertSame('original', file_get_contents($path));
            $this->assertSame([], glob($path . '.tmp.*') ?: []);
        } finally {
            @unlink($path);
        }
    }

    public function testIncrementalFilePreservesDestinationOnBboxFailure(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-atomic-');
        $this->assertNotFalse($path);
        file_put_contents($path, 'original');

        try {
            $writer = new GeoJSONWriter();
            $writer->start($path, new BoundingBox([0.0, 0.0, 2.0, 2.0]));
            $writer->writeFeature(new Feature(new Point(new Position(0.5, 0.5, 1.0))));

            try {
                $writer->end();
                $this->fail('an incremental bbox dimension mismatch must be reported');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }

            $this->assertSame('original', file_get_contents($path));
            $this->assertSame([], glob($path . '.tmp.*') ?: []);
        } finally {
            @unlink($path);
        }
    }

    public function testIncrementalStringValidatesBboxDimensions(): void
    {
        $writer = new GeoJSONWriter();
        $writer->startString(new BoundingBox([0.0, 0.0, 2.0, 2.0]));
        $writer->writeFeature(new Feature(new Point(new Position(0.5, 0.5, 1.0))));

        $this->expectException(InvalidArgumentException::class);
        $writer->end();
    }

    public function testIncrementalWriterMatchesDocumentOutput(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0)), (object) ['index' => 1]));
        $document->addFeature(new Feature(new Point(new Position(3.0, 4.0)), (object) ['index' => 2]));

        $writer = new GeoJSONWriter();
        $writer->startString();
        foreach ($document->getFeatures() as $feature) {
            $writer->writeFeature($feature);
        }
        $incremental = $writer->end();

        $this->assertSame($this->writer->writeString($document), $incremental);
        $decoded = json_decode((string) $incremental, true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(2, $decoded['features']);
    }

    public function testIncrementalWriterExpandsTrackSegments(): void
    {
        $track = new Track();
        $track->setName('Incremental');
        $track->addSegment(new TrackSegment([$this->trackPoint(1.0, 2.0, 10.0)]));
        $track->addSegment(new TrackSegment([]));
        $track->addSegment(new TrackSegment([$this->trackPoint(3.0, 4.0, 20.0), $this->trackPoint(5.0, 6.0, 30.0)]));

        $writer = new GeoJSONWriter();
        $writer->startString();
        $writer->writeFeature($track);
        $decoded = json_decode((string) $writer->end(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertCount(2, $decoded['features']);
        $this->assertSame(0, $decoded['features'][0]['properties']['gpxSegment']);
        $this->assertSame(2, $decoded['features'][1]['properties']['gpxSegment']);
        $this->assertSame('Incremental', $decoded['features'][1]['properties']['gpxTrack']);
    }

    public function testIncrementalWriterRejectsUseWithoutStart(): void
    {
        $this->expectException(\Geo\Exception\GeoException::class);
        (new GeoJSONWriter())->writeFeature(new Feature(null, null));
    }

    private function writeIncremental(Document $document): string
    {
        $writer = new GeoJSONWriter();
        $writer->startString();
        foreach ($document->getFeatures() as $feature) {
            $writer->writeFeature($feature);
        }

        return (string) $writer->end();
    }

    private function track(?string $name, float $longitude): Track
    {
        $track = new Track();
        if ($name !== null) {
            $track->setName($name);
        }
        $track->addSegment(new TrackSegment([
            $this->trackPoint($longitude, $longitude, null),
            $this->trackPoint($longitude + 1.0, $longitude + 1.0, null),
        ]));

        return $track;
    }

    private function waypoint(): Waypoint
    {
        $waypoint = new Waypoint(new Position(1.0, 2.0, 3.0));
        $waypoint->setName('Start');

        return $waypoint;
    }

    private function route(): Route
    {
        $route = new Route();
        $route->setName('Route');
        $first = new RoutePoint(new Position(1.0, 2.0));
        $first->setTimeString('2026-01-02T03:04:05Z');
        $second = new RoutePoint(new Position(3.0, 4.0));
        $second->setTimeString('2026-01-02T03:04:06Z');
        $route->addPoint($first);
        $route->addPoint($second);

        return $route;
    }

    private function trackPoint(float $longitude, float $latitude, ?float $altitude): TrackPoint
    {
        $point = new TrackPoint(new Position($longitude, $latitude, $altitude));
        $point->setTimeString('2026-01-02T03:04:05Z');

        return $point;
    }

    public function testGpxScalarPointFieldsAreLostThroughGeoJson(): void
    {
        $gpx = '<gpx version="1.1" creator="tests" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<wpt lat="1" lon="2"><fix>3d</fix><sat>9</sat><hdop>0.8</hdop><vdop>1.1</vdop>'
            . '<pdop>1.2</pdop><geoidheight>12.5</geoidheight><magvar>1.5</magvar>'
            . '<ageofdgpsdata>2</ageofdgpsdata><dgpsid>7</dgpsid></wpt></gpx>';

        $geojson = $this->writer->writeString((new GPXReader())->readString($gpx));
        $decoded = json_decode($geojson, true, 512, JSON_THROW_ON_ERROR);

        foreach (
            ['fix', 'sat', 'hdop', 'vdop', 'pdop', 'geoidheight', 'magvar', 'ageofdgpsdata', 'dgpsid']
            as $name
        ) {
            $this->assertArrayNotHasKey($name, $decoded['features'][0]['properties'] ?? []);
        }
    }

    public function testGpxMetadataIsLostThroughGeoJson(): void
    {
        $gpx = '<gpx version="1.1" creator="tests" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<metadata><name>Doc</name><desc>Desc</desc>'
            . '<author><name>Jane</name></author>'
            . '<copyright author="Jane"><year>2026</year></copyright>'
            . '<link href="https://example.com"><text>Site</text></link>'
            . '<time>2026-01-01T00:00:00Z</time><keywords>a,b</keywords>'
            . '<bounds minlat="1" minlon="2" maxlat="3" maxlon="4"/></metadata>'
            . '<wpt lat="1" lon="2"><name>P</name></wpt></gpx>';

        $geojson = $this->writer->writeString((new GPXReader())->readString($gpx));
        $back = (new GPXWriter())->writeString($this->reader->readString($geojson));
        $metadata = (new GPXReader())->readString($back)->getMetadata();

        $this->assertNull($metadata);
    }

    private function writeFixture(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-json-');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        return $path;
    }

    private static function deepArray(int $depth): object
    {
        $value = [];
        for ($index = 0; $index < $depth; $index++) {
            $value = [$value];
        }

        return (object) ['deep' => $value];
    }
}
