<?php

namespace Tests\Geo\Model\Extension;

use Geo\Exception\ParseException;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\XmlTreeReader;
use PHPUnit\Framework\TestCase;

final class XmlTreeReaderTest extends TestCase
{
    public function testReadsMixedContentAndNestedElements(): void
    {
        $bag = self::read('<a>before<b>value</b>after</a>');

        $element = $bag->first();
        $this->assertNotNull($element);
        $this->assertSame('value', $element->findChild('b')?->getText());
        $this->assertSame('beforeafter', $element->getText());
        $this->assertSame('before', $element->getChildren()[0]);
        $this->assertSame('after', $element->getChildren()[2]);
    }

    public function testRejectsExcessiveNesting(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('maximum depth');
        self::read('<a><b><c><d>text</d></c></b></a>', 2);
    }

    public function testRejectsExcessiveSize(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('maximum size');
        self::read('<a>' . str_repeat('x', 100) . '</a>', XmlTreeReader::DEFAULT_MAX_DEPTH, 20);
    }

    public function testOrdinaryTreesPassTheDefaultLimits(): void
    {
        $bag = self::read('<a><b><c>value</c></b></a>');

        $this->assertSame('value', $bag->all()[0]->findChild('b')?->findChild('c')?->getText());
    }

    public function testResolvesQNameAttributePrefixesInheritedFromAncestors(): void
    {
        $reader = new \XMLReader();
        $reader->XML(
            '<extensions xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:t="urn:one">'
            . '<a xsi:type="t:Thing"/></extensions>'
        );
        while ($reader->read() && !($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'extensions')) {
            // position on the wrapper
        }

        $bag = new ExtensionBag();
        XmlTreeReader::readBag($reader, $bag, 'test extensions');

        $element = $bag->first();
        $this->assertNotNull($element);
        $this->assertSame('t:Thing', $element->getAttribute('type', 'http://www.w3.org/2001/XMLSchema-instance'));
        $this->assertSame(['t' => 'urn:one'], $element->getNamespaces());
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
