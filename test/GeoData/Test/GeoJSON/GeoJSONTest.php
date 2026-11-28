<?php

namespace Tests\GeoData\GeoJSON;

use GeoData\Exception\ParseException;
use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GeoJSON\GeoJSONWriter;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\EmptyPoint;
use GeoData\Model\Geometry\GeometryCollection;
use GeoData\Model\Geometry\LinearRing;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\MultiLineString;
use GeoData\Model\Geometry\MultiPoint;
use GeoData\Model\Geometry\MultiPolygon;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Polygon;
use GeoData\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

class GeoJSONTest extends TestCase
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
        $this->assertSame(19.9, $geometry->getPosition()->getLongitude());
        $this->assertSame(220.5, $geometry->getPosition()->getAltitude());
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

        $geometry = $document->getGeometry();
        $this->assertInstanceOf(Point::class, $geometry);
        $this->assertSame([1.0, 2.0, 3.0, 4.0, 5.0], $geometry->getPosition()->toArray());
    }

    public function testPreservesGeometryForeignMembers(): void
    {
        $json = '{"type":"Point","coordinates":[1,2],"custom":{"type":"LineString","coordinates":[[0,0],[1,1]]}}';

        $document = $this->reader->readString($json);
        $geometry = $document->getGeometry();

        $this->assertInstanceOf(Point::class, $geometry);
        $this->assertInstanceOf(\stdClass::class, $geometry->getForeignMembers()['custom']);
    }

    public function testInapplicableStandardMembersRemainForeignMembers(): void
    {
        $point = $this->reader->readString('{"type":"Point","coordinates":[1,2],"geometries":{"keep":true}}');
        $geometry = $point->getGeometry();
        $this->assertInstanceOf(Point::class, $geometry);
        $this->assertInstanceOf(\stdClass::class, $geometry->getForeignMembers()['geometries']);

        $collection = $this->reader->readString('{"type":"GeometryCollection","coordinates":{"keep":true},"geometries":[]}');
        $geometry = $collection->getGeometry();
        $this->assertInstanceOf(GeometryCollection::class, $geometry);
        $this->assertInstanceOf(\stdClass::class, $geometry->getForeignMembers()['coordinates']);

        $roundTripped = $this->reader->readString($this->writer->writeString($point));
        $this->assertSame(
            ['keep' => true],
            (array) $roundTripped->getGeometry()?->getForeignMembers()['geometries']
        );
    }

    public function testReadsAndWritesEmptyPointCoordinates(): void
    {
        $document = $this->reader->readString('{"type":"Point","coordinates":[]}');
        $this->assertInstanceOf(EmptyPoint::class, $document->getGeometry());

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Point', $decoded['type']);
        $this->assertSame([], $decoded['coordinates']);
    }

    public function testRejectsArrayProperties(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Feature","geometry":null,"properties":[]}');
    }

    public function testRejectsNonScalarFeatureId(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Feature","id":true,"geometry":null,"properties":{}}');
    }

    public function testRejectsNumericStringCoordinates(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":["1","2"]}');
    }

    public function testRejectsInvertedLatitudeBbox(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,2],"bbox":[0,10,1,5]}');
    }

    public function testWriterRejectsOpenRing(): void
    {
        $document = new Document();
        $document->setGeometry(new Polygon([new LinearRing([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(1.0, 1.0),
        ])]));

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testWriterRejectsOnePositionLineString(): void
    {
        $document = new Document();
        $document->setGeometry(new LineString([new Position(0.0, 0.0)]));

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testFeatureRootRequiresExactlyOneFeature(): void
    {
        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0))));
        $document->addFeature(new Feature(new Point(new Position(3.0, 4.0))));

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testForeignMembersCannotOverwriteStandardMembers(): void
    {
        $document = new Document();
        $document->setRootType('FeatureCollection');
        $document->setForeignMember('features', 'bad');
        $document->setForeignMember('type', 'bad');
        $feature = new Feature(new Point(new Position(1.0, 2.0)));
        $feature->setForeignMember('geometry', 'bad');
        $feature->setForeignMember('id', true);
        $document->addFeature($feature);

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('FeatureCollection', $decoded['type']);
        $this->assertIsArray($decoded['features']);
        $this->assertSame('Point', $decoded['features'][0]['geometry']['type']);
        $this->assertArrayNotHasKey('id', $decoded['features'][0]);
    }

    public function testRejectsDefiningMembersOfOtherTypes(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,2],"features":[]}');
    }

    public function testRejectsFeatureWithoutRequiredMembers(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Feature","id":1}');
    }

    public function testRejectsNullBbox(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,2],"bbox":null}');
    }

    public function testRejectsBboxDimensionMismatch(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,2,3],"bbox":[0,0,1,1]}');
    }

    public function testRejectsOutOfRangeBboxLatitude(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,2],"bbox":[0,-100,1,100]}');
    }

    public function testEmptyLineStringAndPolygonRoundTrip(): void
    {
        foreach (['{"type":"LineString","coordinates":[]}', '{"type":"Polygon","coordinates":[]}'] as $json) {
            $document = $this->reader->readString($json);
            $written = $this->writer->writeString($document);
            $this->assertSame($json, trim($written));
        }
    }

    public function testRejectsEmptyNestedComponents(): void
    {
        $cases = [
            'empty ring' => [fn () => new Polygon([new LinearRing([])]), 'must not be empty'],
            'ringless MultiPolygon polygon' => [fn () => new MultiPolygon([new Polygon([])]), 'at least one ring'],
            'empty ring inside MultiPolygon' => [
                fn () => new MultiPolygon([new Polygon([new LinearRing([])])]),
                'must not be empty',
            ],
            'empty MultiLineString line' => [fn () => new MultiLineString([new LineString([])]), 'must not be empty'],
        ];

        foreach ($cases as $case => [$geometry, $expected]) {
            try {
                $this->writer->writeString($this->documentWith($geometry()));
                $this->fail('an ' . $case . ' must not be written');
            } catch (\GeoData\Exception\InvalidArgumentException $exception) {
                $this->assertStringContainsString($expected, $exception->getMessage(), $case);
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
            } catch (ParseException $exception) {
                $this->assertStringContainsString('GeoJSON', $exception->getMessage(), $case);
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
            } catch (\GeoData\Exception\InvalidArgumentException $exception) {
                $this->assertStringContainsString('Unable to encode GeoJSON', $exception->getMessage(), $case);
            }
        }
    }

    /**
     * @return \GeoData\Model\Document
     */
    private function documentWith(\GeoData\Model\Geometry\Geometry $geometry): Document
    {
        $document = new Document();
        $document->setGeometry($geometry);

        return $document;
    }

    /**
     * @return object
     */
    private static function deepArray(int $depth): object
    {
        $value = [];
        for ($index = 0; $index < $depth; $index++) {
            $value = [$value];
        }

        return (object) ['deep' => $value];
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

    public function testWriterRejectsNonScalarProgrammaticId(): void
    {
        $document = new Document();
        $document->setRootType('Feature');
        $feature = new Feature(new Point(new Position(1.0, 2.0)));
        $feature->setId(true);
        $document->addFeature($feature);

        $this->expectException(\InvalidArgumentException::class);
        $this->writer->writeString($document);
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{nope');
    }

    public function testRejectsNonObjectRoot(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('[1,2,3]');
    }

    public function testRejectsUnknownType(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Circle","coordinates":[1,2]}');
    }

    public function testRejectsInvalidCoordinates(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,"north"]}');
    }

    public function testRejectsInvalidBbox(): void
    {
        $this->expectException(ParseException::class);
        $this->reader->readString('{"type":"Point","coordinates":[1,2],"bbox":[1,2,3]}');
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

    public function testWritesGeometryRoot(): void
    {
        $document = new Document();
        $document->setGeometry(new Point(new Position(19.9, 50.0)));

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Point', $decoded['type']);
        $this->assertSame([19.9, 50.0], $decoded['coordinates']);
    }

    public function testWritesFeatureRoot(): void
    {
        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0)), (object) ['a' => 1]));

        $decoded = json_decode($this->writer->writeString($document), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Feature', $decoded['type']);
        $this->assertSame(['a' => 1], $decoded['properties']);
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

        $path = tempnam(sys_get_temp_dir(), 'geodata-');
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

    public function testWritesEmptyFeatureCollectionAsValidJson(): void
    {
        $document = new Document();
        $document->setRootType('FeatureCollection');

        $json = $this->writer->writeString($document);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([], $decoded['features']);
    }

    public function testKeepsExteriorRingWindingAcrossAntimeridian(): void
    {
        // Counter-clockwise on the sphere: 179E -> 179W -> 179W/1N -> 179E/1N.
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
}
