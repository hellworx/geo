<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;

/**
 * Base for the gx tour primitives.
 */
abstract class TourPrimitive
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?float $duration;
    private ?string $id = null;
    private ?string $targetId = null;

    protected function __construct(?float $duration = null)
    {
        if ($duration !== null && (!is_finite($duration) || $duration < 0.0)) {
            throw new InvalidArgumentException('A tour primitive duration must not be negative.');
        }
        $this->duration = $duration;
    }

    public function getDuration(): ?float
    {
        return $this->duration;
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

    abstract public function getElementName(): string;
}
