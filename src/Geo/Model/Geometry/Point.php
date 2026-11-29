<?php

namespace Geo\Model\Geometry;

/**
 * A GeoJSON Point. A null position represents the tolerated empty Point
 * coordinates array.
 */
final class Point extends Geometry
{
    private ?Position $position;

    public function __construct(?Position $position)
    {
        $this->position = $position;
    }

    public function getType(): string
    {
        return 'Point';
    }

    public function getPosition(): ?Position
    {
        return $this->position;
    }

    public function isEmpty(): bool
    {
        return $this->position === null;
    }
}
