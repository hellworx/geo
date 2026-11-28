<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Kml\Geometry\AbstractGeometry;

/**
 * KML Placemark: a feature with one geometry (which may be a MultiGeometry).
 */
final class Placemark extends AbstractFeature
{
    private ?AbstractGeometry $geometry = null;

    public function getGeometry(): ?AbstractGeometry
    {
        return $this->geometry;
    }

    public function setGeometry(?AbstractGeometry $geometry): void
    {
        $this->geometry = $geometry;
    }
}
