<?php

namespace GeoData\Model\Geometry;

final class Point extends Geometry
{
    private Position $position;

    public function __construct(Position $position)
    {
        $this->position = $position;
    }

    public function getType(): string
    {
        return 'Point';
    }

    public function getPosition(): Position
    {
        return $this->position;
    }
}
