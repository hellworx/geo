<?php

namespace GeoData\Model\Extension;

/**
 * Namespace aware, generic XML element used to preserve unknown extensions.
 *
 * Children are stored in document order and may be nested elements or text
 * chunks, which allows mixed content to survive a read/write round-trip.
 */
final class XmlElement
{
    private string $namespace;
    private string $localName;
    private ?string $prefix;
    /** @var list<XmlAttribute> */
    private array $attributes = [];
    /** @var array<string, string> prefix (empty for default) to namespace URI */
    private array $namespaces = [];
    /** @var list<XmlElement|string> */
    private array $children = [];

    public function __construct(string $namespace, string $localName, ?string $prefix = null)
    {
        $this->namespace = $namespace;
        $this->localName = $localName;
        $this->prefix = $prefix;
    }

    public function getNamespace(): string
    {
        return $this->namespace;
    }

    public function getLocalName(): string
    {
        return $this->localName;
    }

    public function getPrefix(): ?string
    {
        return $this->prefix;
    }

    public function addAttribute(XmlAttribute $attribute): void
    {
        $this->attributes[] = $attribute;
    }

    /**
     * @return list<XmlAttribute>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Record a namespace declaration that appeared on this element. Keeping
     * declarations is required for QName valued attributes such as xsi:type.
     */
    public function addNamespace(string $prefix, string $namespace): void
    {
        $this->namespaces[$prefix] = $namespace;
    }

    /**
     * @return array<string, string>
     */
    public function getNamespaces(): array
    {
        return $this->namespaces;
    }

    public function addChild(XmlElement|string $child): void
    {
        $this->children[] = $child;
    }

    /**
     * @return list<XmlElement|string>
     */
    public function getChildren(): array
    {
        return $this->children;
    }

    /**
     * @return list<XmlElement>
     */
    public function getChildElements(): array
    {
        $elements = [];
        foreach ($this->children as $child) {
            if ($child instanceof XmlElement) {
                $elements[] = $child;
            }
        }
        return $elements;
    }

    public function getText(): string
    {
        $text = '';
        foreach ($this->children as $child) {
            if (is_string($child)) {
                $text .= $child;
            }
        }
        return $text;
    }

    public function findChild(string $localName, ?string $namespace = null): ?XmlElement
    {
        foreach ($this->getChildElements() as $child) {
            if ($child->getLocalName() !== $localName) {
                continue;
            }
            if ($namespace === null || $child->getNamespace() === $namespace) {
                return $child;
            }
        }
        return null;
    }

    public function getAttribute(string $localName, ?string $namespace = null): ?string
    {
        foreach ($this->attributes as $attribute) {
            if ($attribute->getLocalName() !== $localName) {
                continue;
            }
            if ($namespace === null || $attribute->getNamespace() === $namespace) {
                return $attribute->getValue();
            }
        }
        return null;
    }
}
