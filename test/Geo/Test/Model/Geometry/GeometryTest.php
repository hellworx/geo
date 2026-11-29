<?php

namespace Tests\Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LinearRing;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\MultiPoint;
use Geo\Model\Geometry\MultiPolygon;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Polygon;
use Geo\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

final class GeometryTest extends TestCase
{
    public function testEveryGeometryReportsItsGeoJsonType(): void
    {
        $position = new Position(19.0, 50.0);
        $ring = new LinearRing([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(1.0, 1.0),
            new Position(0.0, 0.0),
        ]);

        $this->assertSame('Point', (new Point($position))->getType());
        $this->assertSame('MultiPoint', (new MultiPoint([$position]))->getType());
        $this->assertSame('LineString', (new LineString([$position, $position]))->getType());
        $this->assertSame('LinearRing', $ring->getType());
        $this->assertSame('MultiLineString', (new MultiLineString([new LineString([$position, $position])]))->getType());
        $this->assertSame('Polygon', (new Polygon([$ring]))->getType());
        $this->assertSame('MultiPolygon', (new MultiPolygon([new Polygon([$ring])]))->getType());
        $this->assertSame('GeometryCollection', (new GeometryCollection([new Point($position)]))->getType());
    }

    public function testEmptyPointIsRepresentedByANullPosition(): void
    {
        $point = new Point(null);

        $this->assertTrue($point->isEmpty());
        $this->assertNull($point->getPosition());
    }

    public function testLineStringAllowsEmptyButRejectsOnePosition(): void
    {
        $this->assertSame(0, (new LineString([]))->count());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('two positions');
        new LineString([new Position(1.0, 2.0)]);
    }

    public function testLinearRingMustBeClosedAndHaveFourPositions(): void
    {
        $position = new Position(0.0, 0.0);
        $closed = new LinearRing([
            $position,
            new Position(1.0, 0.0),
            new Position(1.0, 1.0),
            $position,
        ]);
        $this->assertTrue($closed->isClosed());

        $this->assertInvalid(
            fn () => new LinearRing([$position, new Position(1.0, 0.0), new Position(1.0, 1.0)]),
            'four positions'
        );
        $this->assertInvalid(
            fn () => new LinearRing([$position, new Position(1.0, 0.0), new Position(1.0, 1.0), new Position(0.0, 1.0)]),
            'closed'
        );
    }

    public function testPolygonAllowsAnEmptyRingListButNotAnEmptyRing(): void
    {
        $ring = new LinearRing([
            new Position(0.0, 0.0),
            new Position(1.0, 0.0),
            new Position(1.0, 1.0),
            new Position(0.0, 0.0),
        ]);

        $this->assertSame([$ring], (new Polygon([$ring]))->getRings());
        $this->assertSame([], (new Polygon([]))->getRings());

        $this->assertInvalid(fn () => new Polygon([new LinearRing([])]), 'ring must not be empty');
    }

    public function testMultiLineStringRejectsEmptyLines(): void
    {
        $line = new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]);

        $this->assertSame([$line], (new MultiLineString([$line]))->getLineStrings());
        $this->assertSame([], (new MultiLineString([]))->getLineStrings());
        $this->assertInvalid(fn () => new MultiLineString([new LineString([])]), 'line must not be empty');
    }

    public function testMultiPolygonRejectsPolygonsWithoutRings(): void
    {
        $polygon = new Polygon([
            new LinearRing([
                new Position(0.0, 0.0),
                new Position(1.0, 0.0),
                new Position(1.0, 1.0),
                new Position(0.0, 0.0),
            ]),
        ]);

        $this->assertSame([$polygon], (new MultiPolygon([$polygon]))->getPolygons());
        $this->assertInvalid(fn () => new MultiPolygon([new Polygon([])]), 'at least one ring');
    }

    public function testGeometryCollectionKeepsChildrenInOrder(): void
    {
        $point = new Point(new Position(1.0, 2.0));
        $line = new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]);
        $collection = new GeometryCollection([$point, $line]);

        $this->assertSame([$point, $line], $collection->getGeometries());
        $this->assertSame([], (new GeometryCollection([]))->getGeometries());
    }

    public function testGeometryCarriesBoundingBoxAndForeignMembers(): void
    {
        $point = new Point(new Position(1.0, 2.0));
        $bbox = new BoundingBox([1.0, 2.0, 1.0, 2.0]);
        $point->setBoundingBox($bbox);
        $point->setForeignMember('extra', ['a' => 1]);

        $this->assertSame($bbox, $point->getBoundingBox());
        $this->assertSame(['extra' => ['a' => 1]], $point->getForeignMembers());
    }

    private function assertInvalid(callable $factory, string $message): void
    {
        try {
            $factory();
            $this->fail('the geometry must be rejected');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
