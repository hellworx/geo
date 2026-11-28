<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;

/**
 * gx:SoundCue: a sound played during a tour.
 */
final class SoundCue extends TourPrimitive
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?string $href;
    private ?float $delayedStart;

    public function __construct(?float $delayedStart = null, ?string $href = null)
    {
        parent::__construct();
        if ($delayedStart !== null && (!is_finite($delayedStart) || $delayedStart < 0.0)) {
            throw new InvalidArgumentException(
                'A KML SoundCue delayedStart must be a non-negative number.'
            );
        }
        $this->href = $href;
        $this->delayedStart = $delayedStart;
    }

    public function getHref(): ?string
    {
        return $this->href;
    }

    public function getDelayedStart(): ?float
    {
        return $this->delayedStart;
    }

    public function getElementName(): string
    {
        return 'SoundCue';
    }
}
