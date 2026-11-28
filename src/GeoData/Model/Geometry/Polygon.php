<?php

namespace GeoData\Model\Geometry;

final class Polygon extends Geometry
{
    /** @var list<LinearRing> */
    private array $rings;

    /**
     * @param array<int, LinearRing> $rings first ring is the exterior, the rest are holes
     */
    public function __construct(array $rings)
    {
        $this->rings = array_values($rings);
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
