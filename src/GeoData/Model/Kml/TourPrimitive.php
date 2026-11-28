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

    abstract public function getElementName(): string;
}
