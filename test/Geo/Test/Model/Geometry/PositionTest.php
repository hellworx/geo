<?php

namespace Tests\Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

final class PositionTest extends TestCase
{
    public function testKeepsCoordinatesAltitudeAndAdditionalOrdinates(): void
    {
        $position = new Position(19.5, 50.25, 120.0, [7, 8]);

        $this->assertSame(19.5, $position->getLongitude());
        $this->assertSame(50.25, $position->getLatitude());
        $this->assertSame(120.0, $position->getAltitude());
        $this->assertSame([7.0, 8.0], $position->getAdditional());
        $this->assertTrue($position->hasAltitude());
        $this->assertSame([19.5, 50.25, 120.0, 7.0, 8.0], $position->toArray());
    }

    public function testFromArraySupportsTwoAndThreeDimensions(): void
    {
        $flat = Position::fromArray([19.0, 50.0]);
        $this->assertNull($flat->getAltitude());
        $this->assertSame([19.0, 50.0], $flat->toArray());

        $threeDimensional = Position::fromArray([19, 50, 300, 4]);
        $this->assertSame(300.0, $threeDimensional->getAltitude());
        $this->assertSame([4.0], $threeDimensional->getAdditional());
    }

    public function testRejectsInvalidCoordinates(): void
    {
        $cases = [
            'longitude above range' => [fn () => new Position(180.1, 0.0), 'Longitude'],
            'longitude below range' => [fn () => new Position(-180.1, 0.0), 'Longitude'],
            'infinite longitude' => [fn () => new Position(INF, 0.0), 'Longitude'],
            'latitude above range' => [fn () => new Position(0.0, 90.1), 'Latitude'],
            'infinite latitude' => [fn () => new Position(0.0, -INF), 'Latitude'],
            'infinite altitude' => [fn () => new Position(0.0, 0.0, INF), 'Altitude'],
            'additional without altitude' => [fn () => new Position(0.0, 0.0, null, [1]), 'altitude'],
            'non numeric additional' => [fn () => new Position(0.0, 0.0, 1.0, ['x']), 'numeric'],
            'infinite additional' => [fn () => new Position(0.0, 0.0, 1.0, [INF]), 'finite'],
        ];

        foreach ($cases as $case => [$factory, $message]) {
            try {
                $factory();
                $this->fail($case . ' must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage(), $case);
            }
        }
    }

    public function testFromArrayRejectsTooFewAndNonNumericOrdinates(): void
    {
        foreach ([[], [1], ['1', 2], [1, '2']] as $values) {
            try {
                Position::fromArray($values);
                $this->fail('invalid ordinates must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('position', strtolower($exception->getMessage()));
            }
        }
    }

    public function testEqualsComparesOrdinatesWithinAnEpsilon(): void
    {
        $position = new Position(19.0, 50.0, 100.0, [1.0]);

        $this->assertTrue($position->equals(new Position(19.0, 50.0, 100.0, [1.0])));
        $this->assertTrue($position->equals(new Position(19.0000000001, 50.0, 100.0, [1.0])));
        $this->assertFalse($position->equals(new Position(19.1, 50.0, 100.0, [1.0])));
        $this->assertFalse($position->equals(new Position(19.0, 50.0, null)));
        $this->assertFalse($position->equals(new Position(19.0, 50.0, 100.0, [2.0])));
    }
}
