<?php

namespace GeoData\Model\Geometry;

/**
 * Tolerated empty Point geometry: RFC 7946 permits an empty coordinate array on
 * read even though a Point normally needs one position.
 */
final class EmptyPoint extends Geometry
{
    public function getType(): string
    {
        return 'Point';
    }
}
