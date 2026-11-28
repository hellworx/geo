<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML Orientation: heading, tilt and roll of a placed 3D model.
 */
final class Orientation
{
    private float $heading;
    private float $tilt;
    private float $roll;

    public function __construct(float $heading = 0.0, float $tilt = 0.0, float $roll = 0.0)
    {
        foreach (['heading' => $heading, 'tilt' => $tilt, 'roll' => $roll] as $name => $value) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML Orientation %s must be finite.', $name));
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
