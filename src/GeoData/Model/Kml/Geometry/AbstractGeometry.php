<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Kml\AbstractObject;

/**
 * Base for the KML Geometry group. Unknown child markup is preserved.
 */
abstract class AbstractGeometry extends AbstractObject
{
    private ExtensionBag $unknown;

    public function __construct(?string $id = null, ?string $targetId = null)
    {
        parent::__construct($id, $targetId);
        $this->unknown = new ExtensionBag();
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
