<?php

namespace GeoData\Model\Presentation;

/**
 * Base for the KML style operands: IconStyle, LabelStyle, LineStyle, PolyStyle,
 * BalloonStyle and ListStyle.
 */
abstract class StyleOperand
{
    private ?string $id = null;
    private ?string $targetId = null;

    public function __construct(?string $id = null, ?string $targetId = null)
    {
        $this->id = $id;
        $this->targetId = $targetId;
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
}
