<?php

namespace Tests\Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\BoundingBox;
use PHPUnit\Framework\TestCase;

final class BoundingBoxTest extends TestCase
{
    public function testExposesTheSouthWestAndNorthEastCorners(): void
    {
        $bbox = new BoundingBox([19.0, 50.0, 20.0, 51.0]);

        $this->assertSame([19.0, 50.0, 20.0, 51.0], $bbox->toArray());
        $this->assertSame(2, $bbox->getDimensions());
        $this->assertSame(19.0, $bbox->getWest());
        $this->assertSame(50.0, $bbox->getSouth());
        $this->assertSame(20.0, $bbox->getEast());
        $this->assertSame(51.0, $bbox->getNorth());
    }

    public function testSupportsThreeDimensionalBoundingBoxes(): void
    {
        $bbox = new BoundingBox([19.0, 50.0, 100.0, 20.0, 51.0, 200.0]);

        $this->assertSame(3, $bbox->getDimensions());
        $this->assertSame([19.0, 50.0, 100.0, 20.0, 51.0, 200.0], $bbox->toArray());
    }

    public function testRejectsWrongNumberOfOrdinates(): void
    {
        foreach ([[], [1.0], [1.0, 2.0], [1.0, 2.0, 3.0], [1.0, 2.0, 3.0, 4.0, 5.0]] as $values) {
            try {
                new BoundingBox($values);
                $this->fail('a bbox must have an even number of at least four ordinates');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('bounding box', strtolower($exception->getMessage()));
            }
        }
    }

    public function testRejectsInvertedNonLongitudeAxes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ordered');
        new BoundingBox([19.0, 51.0, 20.0, 50.0]);
    }

    public function testRejectsOutOfRangeLatitudesAndLongitudes(): void
    {
        $cases = [
            'south latitude' => [19.0, -90.1, 20.0, 51.0],
            'north latitude' => [19.0, 50.0, 20.0, 90.1],
            'west longitude' => [-180.1, 50.0, 20.0, 51.0],
            'east longitude' => [19.0, 50.0, 180.1, 51.0],
        ];

        foreach ($cases as $case => $values) {
            try {
                new BoundingBox($values);
                $this->fail($case . ' must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('within', $exception->getMessage(), $case);
            }
        }
    }

    public function testRejectsNonNumericAndNonFiniteOrdinates(): void
    {
        foreach ([[19.0, '50', 20.0, 51.0], [19.0, 50.0, 20.0, INF]] as $values) {
            try {
                new BoundingBox($values);
                $this->fail('invalid bbox ordinates must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('bounding box', strtolower($exception->getMessage()));
            }
        }
    }
}
