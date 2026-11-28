<?php

namespace GeoData\Model\Kml;

/**
 * gx:Wait: pause the tour for a number of seconds.
 */
final class Wait extends TourPrimitive
{
    public function __construct(?float $duration = null)
    {
        parent::__construct($duration);
    }

    use \GeoData\Model\Extension\UnknownChildren;

    public function getElementName(): string
    {
        return 'Wait';
    }
}
