<?php

namespace GeoData\Model\Geometry;

class LineString extends Geometry
{
    /** @var list<Position> */
    private array $positions;

    /**
     * @param array<int, Position> $positions
     */
    public function __construct(array $positions)
    {
        $this->positions = array_values($positions);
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
