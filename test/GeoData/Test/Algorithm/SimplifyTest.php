<?php

namespace Tests\GeoData\Algorithm;

use GeoData\Algorithm\Simplify;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

class SimplifyTest extends TestCase
{
    public function testKeepsShortLinesUnchanged(): void
    {
        $a = new Position(0.0, 0.0);
        $b = new Position(1.0, 1.0);

        $this->assertSame([$a], Simplify::positions([$a], 10.0));
        $this->assertSame([$a, $b], Simplify::positions([$a, $b], 10.0));
        $this->assertSame([], Simplify::positions([], 10.0));
    }

    public function testCollinearPointsCollapseToEndpoints(): void
    {
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.0001, 0.0),
            new Position(0.0002, 0.0),
            new Position(0.0003, 0.0),
        ];

        $result = Simplify::positions($positions, 10.0);

        $this->assertCount(2, $result);
        $this->assertEqualsWithDelta(0.0, $result[0]->getLongitude(), 1e-12);
        $this->assertEqualsWithDelta(0.0003, $result[1]->getLongitude(), 1e-12);
    }

    public function testKeepsSignificantDetour(): void
    {
        // About 111 m north of the straight line between the endpoints.
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.0005, 0.0010),
            new Position(0.0010, 0.0),
        ];

        $result = Simplify::positions($positions, 10.0);

        $this->assertCount(3, $result);
    }

    public function testRemovesSmallDetour(): void
    {
        // About 1.1 m north of the straight line.
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.0005, 0.00001),
            new Position(0.0010, 0.0),
        ];

        $result = Simplify::positions($positions, 10.0);

        $this->assertCount(2, $result);
    }

    public function testHandlesAntimeridianDetour(): void
    {
        $positions = [
            new Position(179.9, 0.0),
            new Position(180.0, 0.00001),
            new Position(-179.9, 0.0),
        ];

        $this->assertCount(2, Simplify::positions($positions, 10.0));
    }

    public function testKeepsAntipodalPointOnCoincidentEndpoints(): void
    {
        $positions = [
            new Position(0.0, 0.0),
            new Position(180.0, 0.0),
            new Position(0.0, 0.0),
        ];

        $this->assertCount(3, Simplify::positions($positions, 1000.0));
    }

    public function testKeepsDetourNearPole(): void
    {
        $positions = [
            new Position(0.0, 90.0),
            new Position(90.0, 89.5),
            new Position(0.0, 89.0),
        ];

        $this->assertCount(3, Simplify::positions($positions, 10.0));
    }

    public function testIndicesSelectOriginalPositions(): void
    {
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.0001, 0.0),
            new Position(0.0002, 0.0),
        ];

        $this->assertSame([0, 2], Simplify::indices($positions, 10.0));
    }

    public function testLineStringHelper(): void
    {
        $line = new LineString([
            new Position(0.0, 0.0),
            new Position(0.0001, 0.0),
            new Position(0.0002, 0.0),
        ]);

        $simplified = Simplify::lineString($line, 5.0);

        $this->assertInstanceOf(LineString::class, $simplified);
        $this->assertCount(2, $simplified->getPositions());
    }

    public function testLineStringHelperPreservesGeometryMetadata(): void
    {
        $line = new LineString([
            new Position(0.0, 0.0),
            new Position(0.0001, 0.0),
            new Position(0.0002, 0.0),
        ]);
        $line->setBoundingBox(new \GeoData\Model\Geometry\BoundingBox([-0.5, -0.5, 0.5, 0.5]));
        $line->setForeignMember('note', 'keep');

        $simplified = Simplify::lineString($line, 5.0);

        $this->assertSame([-0.5, -0.5, 0.5, 0.5], $simplified->getBoundingBox()?->toArray());
        $this->assertSame('keep', $simplified->getForeignMembers()['note']);
    }

    public function testKeepsAntipodalDetourWithNonDegenerateBaseline(): void
    {
        $positions = [
            new Position(0.0, 0.0),
            new Position(180.0, 0.0),
            new Position(10.0, 0.0),
        ];

        $this->assertSame([0, 1, 2], Simplify::indices($positions, 1000.0));
    }

    public function testKeepsDetoursNearTheAntipode(): void
    {
        foreach ([[-180.0, 1e-5], [180.0, 1e-5], [-180.0, -1e-5], [180.0, -1e-5]] as [$longitude, $latitude]) {
            $positions = [
                new Position(0.0, 0.0),
                new Position($longitude, $latitude),
                new Position(10.0, 0.0),
            ];

            $this->assertSame(
                [0, 1, 2],
                Simplify::indices($positions, 1000.0),
                sprintf('a detour at %s,%s must not vanish', $longitude, $latitude)
            );
        }
    }

    public function testRejectsNegativeTolerance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Simplify::positions([new Position(0.0, 0.0)], -1.0);
    }

    public function testZeroToleranceKeepsDistinctPoints(): void
    {
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.0001, 0.0001),
            new Position(0.0002, 0.0),
        ];

        $this->assertCount(3, Simplify::positions($positions, 0.0));
    }
}
