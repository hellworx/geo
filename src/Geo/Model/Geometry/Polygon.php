<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

final class Polygon extends Geometry
{
    /** @var list<LinearRing> */
    private array $rings;

    /**
     * @param array<int, LinearRing> $rings first ring is the exterior, the rest are holes
     */
    public function __construct(array $rings)
    {
        $rings = array_values($rings);
        foreach ($rings as $ring) {
            if ($ring->count() === 0) {
                throw new InvalidArgumentException('A GeoJSON Polygon ring must not be empty.');
            }
        }
        $this->rings = $rings;
    }

    public function getType(): string
    {
        return 'Polygon';
    }

    /**
     * @return list<LinearRing>
     */
    public function getRings(): array
    {
        return $this->rings;
    }
}
