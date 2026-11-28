<?php

namespace GeoData\Model\Geometry;

final class MultiPolygon extends Geometry
{
    /** @var list<Polygon> */
    private array $polygons;

    /**
     * @param array<int, Polygon> $polygons
     */
    public function __construct(array $polygons)
    {
        $this->polygons = array_values($polygons);
    }

    public function getType(): string
    {
        return 'MultiPolygon';
    }

    /**
     * @return list<Polygon>
     */
    public function getPolygons(): array
    {
        return $this->polygons;
    }
}
