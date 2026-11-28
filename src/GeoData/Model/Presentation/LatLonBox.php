<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML LatLonBox: a rotated geographic quad used by ground overlays.
 */
final class LatLonBox
{
    use \GeoData\Model\Extension\UnknownChildren;

    private float $north;
    private float $south;
    private float $east;
    private float $west;
    private ?float $rotation;

    public function __construct(
        float $north,
        float $south,
        float $east,
        float $west,
        ?float $rotation = null
    ) {
        if (!is_finite($north) || !is_finite($south) || $north < -90.0 || $north > 90.0 || $south < -90.0 || $south > 90.0) {
            throw new InvalidArgumentException('KML LatLonBox latitudes must be finite and within -90 and 90.');
        }
        if (!is_finite($east) || !is_finite($west) || $east < -180.0 || $east > 180.0 || $west < -180.0 || $west > 180.0) {
            throw new InvalidArgumentException('KML LatLonBox longitudes must be finite and within -180 and 180.');
        }
        if ($north < $south) {
            throw new InvalidArgumentException('KML LatLonBox north must not be south of south.');
        }
        if ($rotation !== null && !is_finite($rotation)) {
            throw new InvalidArgumentException('KML LatLonBox rotation must be finite.');
        }

        $this->north = $north;
        $this->south = $south;
        $this->east = $east;
        $this->west = $west;
        $this->rotation = $rotation;
    }

    public function getNorth(): float
    {
        return $this->north;
    }

    public function getSouth(): float
    {
        return $this->south;
    }

    public function getEast(): float
    {
        return $this->east;
    }

    public function getWest(): float
    {
        return $this->west;
    }

    public function getRotation(): ?float
    {
        return $this->rotation;
    }
}
