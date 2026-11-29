<?php

namespace Geo\Model\GPS;

use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\Point as GeometryPoint;

final class Waypoint extends Point implements FeatureInterface
{
    public function getId(): mixed
    {
        return null;
    }

    public function hasId(): bool
    {
        return false;
    }

    public function getGeometry(): Geometry
    {
        return new GeometryPoint($this->getPosition());
    }

    public function getProperties(): ?\stdClass
    {
        return $this->buildProperties();
    }

    public function getBoundingBox(): ?BoundingBox
    {
        return null;
    }
}
