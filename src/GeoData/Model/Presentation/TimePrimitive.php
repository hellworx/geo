<?php

namespace GeoData\Model\Presentation;

use GeoData\Model\Extension\ExtensionBag;

/**
 * Base for the KML TimePrimitive group: TimeStamp and TimeSpan, including the
 * gx aliases which carry the same content.
 */
abstract class TimePrimitive
{
    public const ELEMENT_TIMESTAMP = 'TimeStamp';
    public const ELEMENT_TIMESPAN = 'TimeSpan';

    private string $namespace;
    private ?string $id;
    private ?string $targetId;
    private ExtensionBag $unknown;

    protected function __construct(string $namespace)
    {
        $this->namespace = $namespace;
        $this->id = null;
        $this->targetId = null;
        $this->unknown = new ExtensionBag();
    }

    /**
     * Namespace of the spelling that was read (KML core or gx).
     */
    public function getNamespace(): string
    {
        return $this->namespace;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): void
    {
        $this->id = $id;
    }

    public function getTargetId(): ?string
    {
        return $this->targetId;
    }

    public function setTargetId(?string $targetId): void
    {
        $this->targetId = $targetId;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }

    abstract public function getElementName(): string;
}
