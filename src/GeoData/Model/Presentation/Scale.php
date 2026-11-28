<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML Scale: x/y/z scale factors of a placed 3D model.
 */
final class Scale
{
    private float $x;
    private float $y;
    private float $z;

    public function __construct(float $x = 1.0, float $y = 1.0, float $z = 1.0)
    {
        foreach (['x' => $x, 'y' => $y, 'z' => $z] as $name => $value) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML Scale %s must be finite.', $name));
            }
        }

        $this->x = $x;
        $this->y = $y;
        $this->z = $z;
    }

    public function getX(): float
    {
        return $this->x;
    }

    public function getY(): float
    {
        return $this->y;
    }

    public function getZ(): float
    {
        return $this->z;
    }
}
