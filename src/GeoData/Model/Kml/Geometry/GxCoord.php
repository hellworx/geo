<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\Position;

/**
 * gx:coord: one longitude/latitude/altitude tuple in a gx:Track.
 */
final class GxCoord
{
    private float $longitude;
    private float $latitude;
    private ?float $altitude;

    public function __construct(float $longitude, float $latitude, ?float $altitude = null)
    {
        if (!is_finite($longitude) || $longitude < -180.0 || $longitude > 180.0) {
            throw new InvalidArgumentException('gx:coord longitude must be between -180 and 180.');
        }
        if (!is_finite($latitude) || $latitude < -90.0 || $latitude > 90.0) {
            throw new InvalidArgumentException('gx:coord latitude must be between -90 and 90.');
        }
        if ($altitude !== null && !is_finite($altitude)) {
            throw new InvalidArgumentException('gx:coord altitude must be finite.');
        }

        $this->longitude = $longitude;
        $this->latitude = $latitude;
        $this->altitude = $altitude;
    }

    public function getLongitude(): float
    {
        return $this->longitude;
    }

    public function getLatitude(): float
    {
        return $this->latitude;
    }

    public function getAltitude(): ?float
    {
        return $this->altitude;
    }

    public function toPosition(): Position
    {
        return new Position($this->longitude, $this->latitude, $this->altitude);
    }
}
