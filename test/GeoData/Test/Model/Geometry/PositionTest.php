<?php

namespace Tests\GeoData\Model\Geometry;

use GeoData\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

class PositionTest extends TestCase
{
    public function testConstructAndGetters(): void
    {
        $position = new Position(19.9449799, 50.0646501, 219.5, [42.0]);

        $this->assertSame(19.9449799, $position->getLongitude());
        $this->assertSame(50.0646501, $position->getLatitude());
        $this->assertSame(219.5, $position->getAltitude());
        $this->assertSame([42.0], $position->getAdditional());
        $this->assertTrue($position->hasAltitude());
    }

    public function testFromArray(): void
    {
        $position = Position::fromArray([1.5, 2.5, 3.5, 4.5]);

        $this->assertSame([1.5, 2.5, 3.5, 4.5], $position->toArray());
    }

    public function testFromArrayWithoutAltitude(): void
    {
        $position = Position::fromArray([1, 2]);

        $this->assertNull($position->getAltitude());
        $this->assertSame([1.0, 2.0], $position->toArray());
    }

    public function testFromArrayRequiresTwoOrdinates(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Position::fromArray([1.0]);
    }

    public function testFromArrayRejectsNonNumericValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Position::fromArray([1.0, 'north']);
    }

    public function testRejectsAdditionalOrdinatesWithoutAltitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Position(1.0, 2.0, null, [42.0]);
    }

    public function testRejectsOutOfRangeLatitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Position(0.0, 90.1);
    }

    public function testRejectsOutOfRangeLongitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Position(-180.1, 0.0);
    }

    public function testRejectsInfiniteValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Position(INF, 0.0);
    }

    public function testEqualsIsTolerantToFloatNoise(): void
    {
        $a = new Position(1.0, 2.0, 3.0);
        $b = new Position(1.0 + 1e-12, 2.0, 3.0);

        $this->assertTrue($a->equals($b));
    }

    public function testEqualsDetectsDifferentAltitudePresence(): void
    {
        $a = new Position(1.0, 2.0);
        $b = new Position(1.0, 2.0, 0.0);

        $this->assertFalse($a->equals($b));
    }
}
