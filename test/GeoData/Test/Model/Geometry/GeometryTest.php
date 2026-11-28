<?php

namespace Tests\GeoData\Model\Geometry;

use GeoData\Model\Geometry\BoundingBox;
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

class GeometryTest extends TestCase
{
    public function testPoint(): void
    {
        $point = new Point(new Position(1.0, 2.0));

        $this->assertSame('Point', $point->getType());
        $this->assertSame(1.0, $point->getPosition()->getLongitude());
    }

    public function testMultiPoint(): void
    {
        $multi = new MultiPoint([new Position(1.0, 2.0), new Position(3.0, 4.0)]);

        $this->assertSame('MultiPoint', $multi->getType());
        $this->assertCount(2, $multi->getPositions());
    }

    public function testLineString(): void
    {
        $line = new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]);

        $this->assertSame('LineString', $line->getType());
        $this->assertSame(2, $line->count());
    }

    public function testGeoJsonLinearRing(): void
    {
        $ring = new LinearRing([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(1.0, 1.0),
            new Position(0.0, 0.0),
        ]);

        $this->assertSame('LinearRing', $ring->getType());
        $this->assertTrue($ring->isClosed());
    }

    public function testOpenLinearRing(): void
    {
        $ring = new LinearRing([new Position(0.0, 0.0), new Position(1.0, 1.0)]);

        $this->assertFalse($ring->isClosed());
    }

    public function testLinearRingComparesAdditionalOrdinates(): void
    {
        $ring = new LinearRing([
            new Position(0.0, 0.0, 0.0, [1.0]),
            new Position(1.0, 1.0),
            new Position(0.0, 0.0, 0.0, [2.0]),
        ]);

        $this->assertFalse($ring->isClosed());
    }

    public function testEmptyPoint(): void
    {
        $point = new EmptyPoint();

        $this->assertSame('Point', $point->getType());
    }

    public function testPolygonWithHole(): void
    {
        $exterior = new LinearRing([
            new Position(0.0, 0.0),
            new Position(4.0, 0.0),
            new Position(4.0, 4.0),
            new Position(0.0, 0.0),
        ]);
        $hole = new LinearRing([
            new Position(1.0, 1.0),
            new Position(2.0, 1.0),
            new Position(2.0, 2.0),
            new Position(1.0, 1.0),
        ]);
        $polygon = new Polygon([$exterior, $hole]);

        $this->assertSame('Polygon', $polygon->getType());
        $this->assertCount(2, $polygon->getRings());
    }

    public function testMultiLineStringAndMultiPolygon(): void
    {
        $line = new LineString([new Position(0.0, 0.0), new Position(1.0, 1.0)]);
        $multiLine = new MultiLineString([$line]);
        $this->assertSame('MultiLineString', $multiLine->getType());
        $this->assertCount(1, $multiLine->getLineStrings());

        $ring = new LinearRing([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(0.0, 0.0),
        ]);
        $multiPolygon = new MultiPolygon([new Polygon([$ring])]);
        $this->assertSame('MultiPolygon', $multiPolygon->getType());
        $this->assertCount(1, $multiPolygon->getPolygons());
    }

    public function testGeometryCollection(): void
    {
        $collection = new GeometryCollection([
            new Point(new Position(1.0, 2.0)),
            new LineString([new Position(0.0, 0.0), new Position(1.0, 1.0)]),
        ]);

        $this->assertSame('GeometryCollection', $collection->getType());
        $this->assertCount(2, $collection->getGeometries());
    }

    public function testBoundingBox(): void
    {
        $bbox = new BoundingBox([10.0, 20.0, 30.0, 40.0]);

        $this->assertSame([10.0, 20.0, 30.0, 40.0], $bbox->toArray());
        $this->assertSame(10.0, $bbox->getWest());
        $this->assertSame(20.0, $bbox->getSouth());
        $this->assertSame(30.0, $bbox->getEast());
        $this->assertSame(40.0, $bbox->getNorth());
    }

    public function testBoundingBox3d(): void
    {
        $bbox = new BoundingBox([100.0, 0.0, -100.0, 105.0, 1.0, 0.0]);

        $this->assertSame(100.0, $bbox->getWest());
        $this->assertSame(0.0, $bbox->getSouth());
        $this->assertSame(105.0, $bbox->getEast());
        $this->assertSame(1.0, $bbox->getNorth());
    }

    public function testBoundingBoxRejectsInvertedLatitudes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BoundingBox([10.0, 40.0, 30.0, 20.0]);
    }

    public function testBoundingBoxRejectsNumericStrings(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BoundingBox(['10', '20', '30', '40']);
    }

    public function testBoundingBoxRejectsOddNumberOfValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BoundingBox([1.0, 2.0, 3.0]);
    }
}
