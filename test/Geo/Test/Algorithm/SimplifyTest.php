<?php

namespace Tests\Geo\Algorithm;

use Geo\Algorithm\Simplify;
use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

final class SimplifyTest extends TestCase
{
    public function testEmptyAndShortLinesAreReturnedUnchanged(): void
    {
        $a = new Position(0.0, 0.0);
        $b = new Position(1.0, 1.0);

        $this->assertSame([], Simplify::positions([], 10.0));
        $this->assertSame([$a], Simplify::positions([$a], 10.0));
        $this->assertSame([$a, $b], Simplify::positions([$a, $b], 10.0));
        $this->assertSame([], Simplify::indices([], 10.0));
        $this->assertSame([0], Simplify::indices([$a], 10.0));
        $this->assertSame([0, 1], Simplify::indices([$a, $b], 10.0));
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

        $this->assertCount(3, Simplify::positions($positions, 10.0));
    }

    public function testRemovesSmallNoiseFromALine(): void
    {
        // A roughly straight line with sub-meter jitter.
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.00005, 0.000001),
            new Position(0.00010, -0.000001),
            new Position(0.00015, 0.000001),
            new Position(0.00020, 0.0),
        ];

        $this->assertSame([0, 4], Simplify::indices($positions, 1.0));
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

    public function testHandlesAntimeridianDetour(): void
    {
        $positions = [
            new Position(179.9, 0.0),
            new Position(180.0, 0.00001),
            new Position(-179.9, 0.0),
        ];

        $this->assertCount(2, Simplify::positions($positions, 10.0));
    }

    public function testNorthPoleOnTheMinorArcIsSimplified(): void
    {
        // The endpoints are almost antipodal and almost on the equator, so the
        // minor arc runs over the North Pole rather than around the equator.
        $positions = [
            new Position(0.0, 0.0),
            new Position(0.0, 90.0),
            new Position(180.0, 1e-8),
        ];

        $this->assertSame([0, 2], Simplify::indices($positions, 1.0));
    }

    public function testExactlyAntipodalEndpointsFallBackToTheNearerEndpoint(): void
    {
        $far = [
            new Position(0.0, 0.0),
            new Position(90.0, 0.0),
            new Position(180.0, 0.0),
        ];
        $near = [
            new Position(0.0, 0.0),
            new Position(0.0001, 0.0),
            new Position(180.0, 0.0),
        ];

        // No unique arc exists, so the middle point is measured to the nearer
        // endpoint: 10,000 km keeps it, 11 m does not.
        $this->assertSame([0, 1, 2], Simplify::indices($far, 10.0));
        $this->assertSame([0, 2], Simplify::indices($near, 1000.0));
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
        $line->setBoundingBox(new BoundingBox([-0.5, -0.5, 0.5, 0.5]));
        $line->setForeignMember('note', 'keep');

        $simplified = Simplify::lineString($line, 5.0);

        $this->assertSame([-0.5, -0.5, 0.5, 0.5], $simplified->getBoundingBox()?->toArray());
        $this->assertSame('keep', $simplified->getForeignMembers()['note']);
    }

    public function testRejectsNegativeTolerance(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Simplify::positions([new Position(0.0, 0.0)], -1.0);
    }

    public function testRejectsNonFiniteTolerance(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Simplify::positions([new Position(0.0, 0.0)], INF);
    }
}
