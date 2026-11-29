<?php

namespace Geo\Model;

use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\Geometry;

/**
 * Anything a writer can serialize as a GeoJSON feature: a plain feature, a
 * GPX waypoint, a route or a track.
 */
interface FeatureInterface
{
    public function getId(): mixed;

    public function hasId(): bool;

    public function getGeometry(): ?Geometry;

    /**
     * GeoJSON properties object, or null when the feature has no properties.
     */
    public function getProperties(): ?\stdClass;

    public function getBoundingBox(): ?BoundingBox;
}
