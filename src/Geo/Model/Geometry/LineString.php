<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

class LineString extends Geometry
{
    /** @var list<Position> */
    private array $positions;

    /**
     * @param array<int, Position> $positions
     */
    public function __construct(array $positions)
    {
        $positions = array_values($positions);
        if (count($positions) === 1) {
            throw new InvalidArgumentException('A GeoJSON LineString needs at least two positions or must be empty.');
        }
        $this->positions = $positions;
    }

    public function getType(): string
    {
        return 'LineString';
    }

    /**
     * @return list<Position>
     */
    public function getPositions(): array
    {
        return $this->positions;
    }

    public function count(): int
    {
        return count($this->positions);
    }
}
