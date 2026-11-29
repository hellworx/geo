<?php

namespace Tests\Geo\Model\Extension;

use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Extension\TrackPointExtension;
use Geo\Model\Extension\XmlAttribute;
use Geo\Model\Extension\XmlElement;
use PHPUnit\Framework\TestCase;

final class ExtensionModelTest extends TestCase
{
    public function testExtensionBagFindsElementsByNamespace(): void
    {
        $first = new XmlElement('urn:one', 'a');
        $second = new XmlElement('urn:two', 'b');
        $third = new XmlElement('urn:two', 'c');
        $bag = new ExtensionBag([$first, $second, $third]);

        $this->assertFalse($bag->isEmpty());
        $this->assertSame(3, $bag->count());
        $this->assertSame($first, $bag->first());
        $this->assertSame([$second, $third], $bag->findByNamespace('urn:two'));
        $this->assertTrue((new ExtensionBag())->isEmpty());
    }

    public function testXmlElementKeepsAttributesNamespacesAndMixedContent(): void
    {
        $element = new XmlElement('urn:test', 'root', 't');
        $element->addNamespace('t', 'urn:test');
        $element->addAttribute(new XmlAttribute(null, 'note', 'value'));
        $element->addChild('before');
        $child = new XmlElement('urn:test', 'child');
        $child->addChild('inner');
        $element->addChild($child);
        $element->addChild('after');

        $this->assertSame('urn:test', $element->getNamespace());
        $this->assertSame('root', $element->getLocalName());
        $this->assertSame('t', $element->getPrefix());
        $this->assertSame('value', $element->getAttribute('note'));
        $this->assertSame('beforeafter', $element->getText());
        $this->assertSame([$child], $element->getChildElements());
        $this->assertSame(['t' => 'urn:test'], $element->getNamespaces());
        $this->assertSame('inner', $element->findChild('child')?->getText());
    }

    public function testTrackPointExtensionCodec(): void
    {
        $extension = TrackPointExtension::create(148, 90, 21.5);
        $bag = new ExtensionBag([$extension]);

        $found = TrackPointExtension::findIn($bag);
        $this->assertSame($extension, $found);
        $this->assertNotNull($found);
        $this->assertSame(148, TrackPointExtension::heartRate($found));
        $this->assertSame(90, TrackPointExtension::cadence($found));
        $this->assertSame(21.5, TrackPointExtension::temperature($found));
    }

    public function testTrackPointExtensionOmitsMissingValues(): void
    {
        $extension = TrackPointExtension::create(120);
        $bag = new ExtensionBag([$extension]);

        $found = TrackPointExtension::findIn($bag);
        $this->assertNotNull($found);
        $this->assertSame(120, TrackPointExtension::heartRate($found));
        $this->assertNull(TrackPointExtension::cadence($found));
        $this->assertNull(TrackPointExtension::temperature($found));
        $this->assertNull(TrackPointExtension::findIn(new ExtensionBag()));
    }
}
