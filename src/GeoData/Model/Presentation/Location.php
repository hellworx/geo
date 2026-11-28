<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML Location: the georeference of a placed 3D model.
 */
final class Location
{
    private float $longitude;
    private float $latitude;
    private ?float $altitude;

    public function __construct(float $longitude, float $latitude, ?float $altitude = null)
    {
        if (!is_finite($longitude) || $longitude < -180.0 || $longitude > 180.0) {
            throw new InvalidArgumentException('KML Location longitude must be between -180 and 180.');
        }
        if (!is_finite($latitude) || $latitude < -90.0 || $latitude > 90.0) {
            throw new InvalidArgumentException('KML Location latitude must be between -90 and 90.');
        }
        if ($altitude !== null && !is_finite($altitude)) {
            throw new InvalidArgumentException('KML Location altitude must be finite.');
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
}
