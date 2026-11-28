<?php

namespace GeoData\Model\Geometry;

final class MultiPoint extends Geometry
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
        return 'MultiPoint';
    }

    /**
     * @return list<Position>
     */
    public function getPositions(): array
    {
        return $this->positions;
    }
}
