<?php

namespace GeoData\Model\Presentation;

use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Kml\ViewerOptions;

/**
 * Base for KML AbstractView: Camera and LookAt.
 */
abstract class AbstractView
{
    public const ELEMENT_CAMERA = 'Camera';
    public const ELEMENT_LOOKAT = 'LookAt';

    private ?TimePrimitive $timePrimitive;
    private ?ViewerOptions $viewerOptions;
    private ?string $id;
    private ?string $targetId;
    private ExtensionBag $unknown;

    protected function __construct(?TimePrimitive $timePrimitive)
    {
        $this->timePrimitive = $timePrimitive;
        $this->viewerOptions = null;
        $this->id = null;
        $this->targetId = null;
        $this->unknown = new ExtensionBag();
    }

    public function getTimePrimitive(): ?TimePrimitive
    {
        return $this->timePrimitive;
    }

    public function getViewerOptions(): ?ViewerOptions
    {
        return $this->viewerOptions;
    }

    public function setViewerOptions(?ViewerOptions $viewerOptions): void
    {
        $this->viewerOptions = $viewerOptions;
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
