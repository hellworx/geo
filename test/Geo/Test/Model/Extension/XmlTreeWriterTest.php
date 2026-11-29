<?php

namespace Tests\Geo\Model\Extension;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\XmlAttribute;
use Geo\Model\Extension\XmlElement;
use Geo\Model\Extension\XmlTreeWriter;
use PHPUnit\Framework\TestCase;

final class XmlTreeWriterTest extends TestCase
{
    public function testRewritesOnlyQNameAttributeValues(): void
    {
        $root = new XmlElement('urn:root', 'root');
        $root->addNamespace('t', 'urn:one');
        $child = new XmlElement('urn:child', 'child');
        $child->addNamespace('t', 'urn:two');
        $child->addAttribute(new XmlAttribute(
            'http://www.w3.org/2001/XMLSchema-instance',
            'type',
            't:Thing',
            'xsi'
        ));
        $child->addAttribute(new XmlAttribute(null, 'note', 't:label'));
        $child->addAttribute(new XmlAttribute(null, 'href', 'http://example.com/t:page'));
        $root->addChild($child);

        $written = self::write($root);

        $this->assertMatchesRegularExpression('/xsi:type="ns\d+:Thing"/', $written);
        $this->assertStringContainsString('note="t:label"', $written);
        $this->assertStringContainsString('href="http://example.com/t:page"', $written);
        $this->assertMatchesRegularExpression('/xmlns:ns\d+="urn:two"/', $written);
    }

    public function testEmptyElementNameIsRejected(): void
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
        $cases = [
            'name' => new XmlAttribute(null, '', 'value'),
            'prefix' => new XmlAttribute('urn:test', 'child', 'value', 'bad prefix'),
            'namespace' => new XmlAttribute("urn:bad\x01", 'child', 'value', 't'),
        ];

        foreach ($cases as $case => $attribute) {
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

    public function testMixedContentIsWrittenWithoutInjectedWhitespace(): void
    {
        $element = new XmlElement('urn:test', 'root');
        $element->addChild('before');
        $child = new XmlElement('urn:test', 'child');
        $child->addChild('value');
        $element->addChild($child);
        $element->addChild('after');

        $this->assertMatchesRegularExpression(
            '/before<ns\d+:child>value<\/ns\d+:child>after/',
            self::write($element, null, false)
        );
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

    private static function write(XmlElement $element, ?XmlTreeWriter $tree = null, bool $declaration = true): string
    {
        $writer = new \XMLWriter();
        $writer->openMemory();
        if ($declaration) {
            $writer->startDocument('1.0', 'UTF-8');
        }
        ($tree ?? new XmlTreeWriter())->writeBag($writer, new ExtensionBag([$element]), 'extensions', []);
        if ($declaration) {
            $writer->endDocument();
        }

        return $writer->outputMemory();
    }
}
