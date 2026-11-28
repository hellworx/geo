<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;

/**
 * gx:AnimatedUpdate: apply an Update during a tour.
 */
final class AnimatedUpdate extends TourPrimitive
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?float $delayedStart;
    private ?Update $update;

    public function __construct(?float $duration = null, ?float $delayedStart = null, ?Update $update = null)
    {
        parent::__construct($duration);
        if ($delayedStart !== null && (!is_finite($delayedStart) || $delayedStart < 0.0)) {
            throw new InvalidArgumentException('gx:AnimatedUpdate delayedStart must not be negative.');
        }

        $this->delayedStart = $delayedStart;
        $this->update = $update;
    }

    public function getDelayedStart(): ?float
    {
        return $this->delayedStart;
    }

    public function getUpdate(): ?Update
    {
        return $this->update;
    }

    public function getElementName(): string
    {
        return 'AnimatedUpdate';
    }
}
