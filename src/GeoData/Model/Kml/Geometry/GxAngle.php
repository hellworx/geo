<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;

/**
 * gx:angles: heading, tilt and roll for one gx:Track point.
 */
final class GxAngle
{
    private float $heading;
    private float $tilt;
    private float $roll;

    public function __construct(float $heading, float $tilt, float $roll)
    {
        foreach (['heading' => $heading, 'tilt' => $tilt, 'roll' => $roll] as $name => $value) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException(sprintf('gx:angles %s must be finite.', $name));
            }
        }

        $this->heading = $heading;
        $this->tilt = $tilt;
        $this->roll = $roll;
    }

    public function getHeading(): float
    {
        return $this->heading;
    }

    public function getTilt(): float
    {
        return $this->tilt;
    }

    public function getRoll(): float
    {
        return $this->roll;
    }
}
