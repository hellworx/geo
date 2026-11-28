<?php

namespace GeoData\Model\Extension;

final class XmlAttribute
{
    private ?string $namespace;
    private string $localName;
    private ?string $prefix;
    private string $value;

    public function __construct(?string $namespace, string $localName, string $value, ?string $prefix = null)
    {
        $this->namespace = $namespace !== '' ? $namespace : null;
        $this->localName = $localName;
        $this->value = $value;
        $this->prefix = $prefix;
    }

    public function getNamespace(): ?string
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

    public function getValue(): string
    {
        return $this->value;
    }
}
