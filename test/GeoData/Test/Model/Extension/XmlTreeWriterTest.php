<?php

namespace Tests\GeoData\Model\Extension;

use GeoData\Exception\InvalidArgumentException;
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlAttribute;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Extension\XmlTreeWriter;
use PHPUnit\Framework\TestCase;

/**
 * The shared extension writer must only reinterpret attribute values that are
 * defined as QNames. Everything else is opaque data, even when it happens to
 * look like `prefix:local` (see P0-1.1 in temp/Improvements.md).
 */
final class XmlTreeWriterTest extends TestCase
{
    public function testNonQNameAttributeValuesAreNotRewritten(): void
    {
        $fixture = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="test" xmlns="http://www.topografix.com/GPX/1/1">
  <metadata>
    <extensions>
      <e:root xmlns:e="urn:ext" xmlns:t="urn:one">
        <e:child xmlns:t="urn:two" note="t:label" href="http://example.com/t:page"/>
      </e:root>
    </extensions>
  </metadata>
</gpx>
XML;

        $reader = new GPXReader();
        $writer = new GPXWriter();

        $written = $writer->writeString($reader->readString($fixture));

        $this->assertStringContainsString('note="t:label"', $written);
        $this->assertStringContainsString('href="http://example.com/t:page"', $written);
        $this->assertStringNotContainsString('ns1:label', $written);
        $this->assertStringNotContainsString('example.com/ns1:page', $written);
        $this->assertSame($written, $writer->writeString($reader->readString($written)), 'the pass must be stable');
    }

    public function testQNameTypedAttributeFollowsTheRemappedPrefix(): void
    {
        $fixture = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="test" xmlns="http://www.topografix.com/GPX/1/1"
     xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <metadata>
    <extensions>
      <e:root xmlns:e="urn:ext" xmlns:t="urn:one">
        <e:child xmlns:t="urn:two" xsi:type="t:Thing"/>
      </e:root>
    </extensions>
  </metadata>
</gpx>
XML;

        $reader = new GPXReader();
        $written = (new GPXWriter())->writeString($reader->readString($fixture));

        $this->assertMatchesRegularExpression(
            '/xsi:type="(?!t:)ns\d+:Thing"/',
            $written,
            'xsi:type is a QName, so its prefix must follow the remapped declaration'
        );
        $this->assertStringContainsString('xmlns:ns1="urn:two"', $written);
        // The remapped value still names the same namespace the original did.
        $reader->readString($written);
    }

    public function testEmptyElementNameIsRejectedAsALibraryException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('element name');
        self::write(new XmlElement('urn:test', ''));
    }

    public function testInvalidElementPrefixIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('prefix');
        self::write(new XmlElement('urn:test', 'child', 'bad:prefix'));
    }

    public function testNamespaceUriWithAControlCharacterIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('namespace');
        self::write(new XmlElement("urn:bad\x01", 'child'));
    }

    public function testInvalidAttributeNameAndNamespaceAreRejected(): void
    {
        foreach (
            [
                'name' => new XmlAttribute(null, '', 'value'),
                'prefix' => new XmlAttribute('urn:test', 'child', 'value', 'bad prefix'),
                'namespace' => new XmlAttribute("urn:bad\x01", 'child', 'value', 't'),
            ] as $case => $attribute
        ) {
            $element = new XmlElement('urn:test', 'child');
            $element->addAttribute($attribute);

            try {
                self::write($element);
                $this->fail('an invalid attribute ' . $case . ' must be rejected');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($case, $exception->getMessage());
            }
        }
    }

    public function testExcessiveNestingIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum depth');
        self::write(self::nested(5), new XmlTreeWriter([], 3));
    }

    public function testExcessiveSizeIsRejected(): void
    {
        $element = new XmlElement('urn:test', 'child');
        $element->addChild(str_repeat('x', 100));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum size');
        self::write($element, new XmlTreeWriter([], XmlTreeWriter::DEFAULT_MAX_DEPTH, 20));
    }

    private static function nested(int $depth): XmlElement
    {
        $element = new XmlElement('urn:test', 'level' . $depth);
        $element->addChild('leaf');
        for ($level = $depth - 1; $level >= 0; $level--) {
            $parent = new XmlElement('urn:test', 'level' . $level);
            $parent->addChild($element);
            $element = $parent;
        }

        return $element;
    }

    /**
     * @return string the serialized element
     */
    private static function write(XmlElement $element, ?XmlTreeWriter $tree = null): string
    {
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        ($tree ?? new XmlTreeWriter())->writeBag($writer, new ExtensionBag([$element]), 'extensions', []);
        $writer->endDocument();

        return $writer->outputMemory();
    }
}
