<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML Lod: level-of-detail pixel extents for Region visibility.
 */
final class Lod
{
    use \GeoData\Model\Extension\UnknownChildren;

    private float $minLodPixels;
    private float $maxLodPixels;
    private float $minFadeExtent;
    private float $maxFadeExtent;

    public function __construct(
        float $minLodPixels = 0.0,
        float $maxLodPixels = -1.0,
        float $minFadeExtent = 0.0,
        float $maxFadeExtent = 0.0
    ) {
        foreach ([
            'minLodPixels' => $minLodPixels,
            'maxLodPixels' => $maxLodPixels,
            'minFadeExtent' => $minFadeExtent,
            'maxFadeExtent' => $maxFadeExtent,
        ] as $name => $value) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML Lod %s must be finite.', $name));
            }
        }

        $this->minLodPixels = $minLodPixels;
        $this->maxLodPixels = $maxLodPixels;
        $this->minFadeExtent = $minFadeExtent;
        $this->maxFadeExtent = $maxFadeExtent;
    }

    public function getMinLodPixels(): float
    {
        return $this->minLodPixels;
    }

    public function getMaxLodPixels(): float
    {
        return $this->maxLodPixels;
    }

    public function getMinFadeExtent(): float
    {
        return $this->minFadeExtent;
    }

    public function getMaxFadeExtent(): float
    {
        return $this->maxFadeExtent;
    }
}
