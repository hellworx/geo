<?php

namespace GeoData\Model\Presentation;

/**
 * Base for the KML TimePrimitive group: TimeStamp and TimeSpan, including the
 * gx aliases which carry the same content.
 */
abstract class TimePrimitive
{
    public const ELEMENT_TIMESTAMP = 'TimeStamp';
    public const ELEMENT_TIMESPAN = 'TimeSpan';

    private string $namespace;

    protected function __construct(string $namespace)
    {
        $this->namespace = $namespace;
    }

    /**
     * Namespace of the spelling that was read (KML core or gx).
     */
    public function getNamespace(): string
    {
        return $this->namespace;
    }

    abstract public function getElementName(): string;
}
