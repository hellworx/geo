<?php

namespace GeoData\Model\Geometry;

/**
 * A closed line string with an identical first and last position.
 */
final class LinearRing extends LineString
{
    public function getType(): string
    {
        return 'LinearRing';
    }

    public function isClosed(): bool
    {
        $positions = $this->getPositions();
        if (count($positions) < 2) {
            return false;
        }
        $first = $positions[0];
        $last = $positions[count($positions) - 1];
        return $first->toArray() === $last->toArray();
    }
}
