<?php

namespace GeoData\Model\Presentation;

/**
 * Base for KML AbstractView: Camera and LookAt.
 */
abstract class AbstractView
{
    public const ELEMENT_CAMERA = 'Camera';
    public const ELEMENT_LOOKAT = 'LookAt';

    private ?TimePrimitive $timePrimitive;

    protected function __construct(?TimePrimitive $timePrimitive)
    {
        $this->timePrimitive = $timePrimitive;
    }

    public function getTimePrimitive(): ?TimePrimitive
    {
        return $this->timePrimitive;
    }

    abstract public function getElementName(): string;
}
