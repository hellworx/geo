<?php

namespace Geo\Model\Metadata;

use Geo\Exception\InvalidArgumentException;

final class Bounds
{
    private float $minLatitude;
    private float $minLongitude;
    private float $maxLatitude;
    private float $maxLongitude;

    public function __construct(float $minLatitude, float $minLongitude, float $maxLatitude, float $maxLongitude)
    {
        foreach ([$minLatitude, $minLongitude, $maxLatitude, $maxLongitude] as $value) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Bounds must be finite.');
            }
        }
        if ($minLatitude < -90.0 || $maxLatitude > 90.0 || $minLatitude > $maxLatitude) {
            throw new InvalidArgumentException('Bounds latitudes must be ordered within -90 and 90 degrees.');
        }
        if ($minLongitude < -180.0 || $minLongitude > 180.0 || $maxLongitude < -180.0 || $maxLongitude > 180.0) {
            throw new InvalidArgumentException('Bounds longitudes must be within -180 and 180 degrees.');
        }
        $this->minLatitude = $minLatitude;
        $this->minLongitude = $minLongitude;
        $this->maxLatitude = $maxLatitude;
        $this->maxLongitude = $maxLongitude;
    }

    public function getMinLatitude(): float
    {
        return $this->minLatitude;
    }

    public function getMinLongitude(): float
    {
        return $this->minLongitude;
    }

    public function getMaxLatitude(): float
    {
        return $this->maxLatitude;
    }

    public function getMaxLongitude(): float
    {
        return $this->maxLongitude;
    }
}
