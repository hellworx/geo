<?php

namespace Tests\Geo\Algorithm;

use Geo\Algorithm\CoordinateFormatter;
use Geo\Algorithm\CoordinateParser;
use Geo\Exception\InvalidArgumentException;
use Geo\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;

final class CoordinateTest extends TestCase
{
    public function testParsesDecimalDegrees(): void
    {
        $position = CoordinateParser::parse('50.0646501, 19.9449799');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesSignedDecimalDegrees(): void
    {
        $position = CoordinateParser::parse('-33.8688, 151.2093');

        $this->assertEqualsWithDelta(-33.8688, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(151.2093, $position->getLongitude(), 1e-9);
    }

    public function testParsesSuffixHemispheres(): void
    {
        $position = CoordinateParser::parse('50.0646501N, 19.9449799E');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesPrefixHemispheres(): void
    {
        $position = CoordinateParser::parse('N 50.0646501, E 19.9449799');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesCompactCommaSeparatedPair(): void
    {
        $position = CoordinateParser::parse('50.0646501,19.9449799');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesCompactSemicolonSeparatedPair(): void
    {
        $position = CoordinateParser::parse('50.0646501;19.9449799');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesCompactPairWithHemispheres(): void
    {
        $position = CoordinateParser::parse('50.0646501N,19.9449799E');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesCompactDmsPair(): void
    {
        $position = CoordinateParser::parse('50°3\'52.74"N;19°56\'41.93"E');

        $this->assertEqualsWithDelta(50.06465, $position->getLatitude(), 1e-6);
        $this->assertEqualsWithDelta(19.94498, $position->getLongitude(), 1e-6);
    }

    public function testParsesSouthWestHemispheres(): void
    {
        $position = CoordinateParser::parse('33.8688S 151.2093W');

        $this->assertEqualsWithDelta(-33.8688, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(-151.2093, $position->getLongitude(), 1e-9);
    }

    public function testHemispheresMayPutLongitudeFirst(): void
    {
        $position = CoordinateParser::parse('19.9449799E, 50.0646501N');

        $this->assertEqualsWithDelta(50.0646501, $position->getLatitude(), 1e-9);
        $this->assertEqualsWithDelta(19.9449799, $position->getLongitude(), 1e-9);
    }

    public function testParsesDms(): void
    {
        $position = CoordinateParser::parse('50°3\'52.74"N 19°56\'41.93"E');

        $this->assertEqualsWithDelta(50.06465, $position->getLatitude(), 1e-6);
        $this->assertEqualsWithDelta(19.94498, $position->getLongitude(), 1e-6);
    }

    public function testParsesDdm(): void
    {
        $position = CoordinateParser::parse("50°3.879'N, 19°56.6988'E");

        $this->assertEqualsWithDelta(50.06465, $position->getLatitude(), 1e-6);
        $this->assertEqualsWithDelta(19.94498, $position->getLongitude(), 1e-6);
    }

    public function testNegativeZeroDegreesKeepSouthHemisphere(): void
    {
        $position = CoordinateParser::parse('-0°30\'0"S 19°0\'0"E');

        $this->assertEqualsWithDelta(-0.5, $position->getLatitude(), 1e-9);
    }

    public function testAcceptsRepeatedConsistentHemisphere(): void
    {
        $position = CoordinateParser::parse('N50N, E20E');

        $this->assertSame(50.0, $position->getLatitude());
        $this->assertSame(20.0, $position->getLongitude());
    }

    public function testRejectsBadFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('somewhere on earth');
    }

    public function testRejectsRepeatedSeparators(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('50.0646501,,19.9449799');
    }

    public function testRejectsMinutesAtSixty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('50°60\'0"N 19°0\'0"E');
    }

    public function testRejectsConflictingHemispheres(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('N50S, E20');
    }

    public function testRejectsConflictingHemisphereAndSign(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('-50N, 19E');
    }

    public function testRejectsNegativeZeroWithNorthHemisphere(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('-0°30\'0"N 19°0\'0"E');
    }

    public function testRejectsSameAxis(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('50N, 60N');
    }

    public function testRejectsOutOfRangeLatitude(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('91N, 0E');
    }

    public function testRejectsOutOfRangeLongitude(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateParser::parse('0N, 181E');
    }

    public function testFormatsDd(): void
    {
        $position = new Position(19.9449799, 50.0646501);

        $this->assertSame('50.064650N, 19.944980E', CoordinateFormatter::format($position));
    }

    public function testFormatsDdWithSignedValues(): void
    {
        $position = new Position(-19.9449799, -50.0646501);

        $this->assertSame(
            '-50.064650, -19.944980',
            CoordinateFormatter::format($position, CoordinateFormatter::DD, 6, false)
        );
    }

    public function testFormatsDdm(): void
    {
        $position = new Position(19.9449799, 50.0646501);

        $this->assertSame(
            "50°3.8790'N, 19°56.6988'E",
            CoordinateFormatter::format($position, CoordinateFormatter::DDM, 4)
        );
    }

    public function testFormatsDms(): void
    {
        $position = new Position(19.9449799, 50.0646501);

        $this->assertSame(
            '50°3\'52.74"N, 19°56\'41.93"E',
            CoordinateFormatter::format($position, CoordinateFormatter::DMS, 2)
        );
    }

    public function testFormatsDdmWithoutHemispheres(): void
    {
        $position = new Position(-19.9449799, -50.0646501);

        $this->assertSame(
            "-50°3.8790', -19°56.6988'",
            CoordinateFormatter::format($position, CoordinateFormatter::DDM, 4, false)
        );
    }

    public function testDmsCarriesRoundedSecondsIntoMinutes(): void
    {
        $position = new Position(0.0, 0.0166663888889); // 0° 0' 59.999"

        $this->assertSame(
            '0°1\'0.00"N, 0°0\'0.00"E',
            CoordinateFormatter::format($position, CoordinateFormatter::DMS, 2)
        );
    }

    public function testRoundedNegativeZeroIsNormalized(): void
    {
        $position = new Position(0.0, -0.0000001);

        $this->assertSame('0.000000N, 0.000000E', CoordinateFormatter::format($position));
        $this->assertSame(
            '0.000000, 0.000000',
            CoordinateFormatter::format($position, CoordinateFormatter::DD, 6, false)
        );
        $this->assertSame(
            '0°0\'0.00"N, 0°0\'0.00"E',
            CoordinateFormatter::format($position, CoordinateFormatter::DMS, 2)
        );
    }

    public function testRejectsNegativePrecision(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateFormatter::format(new Position(0.0, 0.0), CoordinateFormatter::DD, -1);
    }

    public function testRejectsUnknownFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CoordinateFormatter::format(new Position(0.0, 0.0), 'UTM');
    }
}
