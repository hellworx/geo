<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML LatLonAltBox: a geographic region with optional altitude bounds.
 */
final class LatLonAltBox
{
    use \GeoData\Model\Extension\UnknownChildren;

    private float $north;
    private float $south;
    private float $east;
    private float $west;
    private ?float $minAltitude;
    private ?float $maxAltitude;
    private ?string $altitudeMode;

    public function __construct(
        float $north,
        float $south,
        float $east,
        float $west,
        ?float $minAltitude = null,
        ?float $maxAltitude = null,
        ?string $altitudeMode = null
    ) {
        if (!is_finite($north) || !is_finite($south) || $north < -90.0 || $north > 90.0 || $south < -90.0 || $south > 90.0) {
            throw new InvalidArgumentException('KML LatLonAltBox latitudes must be finite and within -90 and 90.');
        }
        if (!is_finite($east) || !is_finite($west) || $east < -180.0 || $east > 180.0 || $west < -180.0 || $west > 180.0) {
            throw new InvalidArgumentException('KML LatLonAltBox longitudes must be finite and within -180 and 180.');
        }
        if ($north < $south) {
            throw new InvalidArgumentException('KML LatLonAltBox north must not be south of south.');
        }
        foreach (['minAltitude' => $minAltitude, 'maxAltitude' => $maxAltitude] as $name => $value) {
            if ($value !== null && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML LatLonAltBox %s must be finite.', $name));
            }
        }
        if ($minAltitude !== null && $maxAltitude !== null && $minAltitude > $maxAltitude) {
            throw new InvalidArgumentException('KML LatLonAltBox minAltitude must not exceed maxAltitude.');
        }
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML LatLonAltBox altitudeMode.');
        }

        $this->north = $north;
        $this->south = $south;
        $this->east = $east;
        $this->west = $west;
        $this->minAltitude = $minAltitude;
        $this->maxAltitude = $maxAltitude;
        $this->altitudeMode = $altitudeMode;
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

    public function getMinAltitude(): ?float
    {
        return $this->minAltitude;
    }

    public function getMaxAltitude(): ?float
    {
        return $this->maxAltitude;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }
}
