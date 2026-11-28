<?php

namespace Tests\GeoData\Model\Extension;

use GeoData\Exception\ParseException;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlTreeReader;
use PHPUnit\Framework\TestCase;

/**
 * Preserved extension trees are attacker controlled, so reading them is
 * bounded in both nesting depth and size (P0-1.3 in temp/Improvements.md).
 */
final class XmlTreeReaderTest extends TestCase
{
    public function testExcessiveNestingIsRejected(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('maximum depth');
        self::read('<a><b><c><d>text</d></c></b></a>', 2);
    }

    public function testExcessiveSizeIsRejected(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('maximum size');
        self::read('<a>' . str_repeat('x', 100) . '</a>', XmlTreeReader::DEFAULT_MAX_DEPTH, 20);
    }

    public function testOrdinaryExtensionTreesPassTheDefaultLimits(): void
    {
        $bag = self::read('<a><b><c>value</c></b></a>');

        $this->assertSame('value', $bag->all()[0]->findChild('b')?->findChild('c')?->getText());
    }

    private static function read(
        string $markup,
        int $maxDepth = XmlTreeReader::DEFAULT_MAX_DEPTH,
        int $maxBytes = XmlTreeReader::DEFAULT_MAX_BYTES
    ): ExtensionBag {
        $reader = new \XMLReader();
        $reader->XML('<extensions>' . $markup . '</extensions>');
        while ($reader->read() && !($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'extensions')) {
            // position on the wrapper
        }

        $bag = new ExtensionBag();
        XmlTreeReader::readBag($reader, $bag, 'test extensions', $maxDepth, $maxBytes);

        return $bag;
    }
}
