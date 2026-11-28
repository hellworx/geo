<?php

namespace GeoData\Model\Presentation;

/**
 * KML Region: a bounding box plus optional level-of-detail extents.
 */
final class Region
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?LatLonAltBox $latLonAltBox;
    private ?Lod $lod;

    public function __construct(?LatLonAltBox $latLonAltBox = null, ?Lod $lod = null)
    {
        $this->latLonAltBox = $latLonAltBox;
        $this->lod = $lod;
    }

    public function getLatLonAltBox(): ?LatLonAltBox
    {
        return $this->latLonAltBox;
    }

    public function getLod(): ?Lod
    {
        return $this->lod;
    }
}
