<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

/**
 * A closed line string with an identical first and last position.
 *
 * An empty ring is tolerated as an empty GeoJSON component; a non-empty ring
 * must have at least four positions and be closed.
 */
final class LinearRing extends LineString
{
    /**
     * @param array<int, Position> $positions
     */
    public function __construct(array $positions)
    {
        $positions = array_values($positions);
        if ($positions !== [] && count($positions) < 4) {
            throw new InvalidArgumentException('A GeoJSON linear ring needs at least four positions or must be empty.');
        }
        parent::__construct($positions);
        if ($positions !== [] && !$this->isClosed()) {
            throw new InvalidArgumentException('A GeoJSON linear ring must be closed.');
        }
    }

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
