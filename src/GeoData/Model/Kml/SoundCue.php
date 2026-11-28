<?php

namespace GeoData\Model\Kml;

/**
 * gx:SoundCue: a sound played during a tour.
 */
final class SoundCue extends TourPrimitive
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?string $href;

    public function __construct(?float $duration = null, ?string $href = null)
    {
        parent::__construct($duration);
        $this->href = $href;
    }

    public function getHref(): ?string
    {
        return $this->href;
    }

    public function getElementName(): string
    {
        return 'SoundCue';
    }
}
