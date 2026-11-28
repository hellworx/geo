<?php

namespace GeoData\Model\Geometry;

final class GeometryCollection extends Geometry
{
    /** @var list<Geometry> */
    private array $geometries;

    /**
     * @param array<int, Geometry> $geometries
     */
    public function __construct(array $geometries)
    {
        $this->geometries = array_values($geometries);
    }

    public function getType(): string
    {
        return 'GeometryCollection';
    }

    /**
     * @return list<Geometry>
     */
    public function getGeometries(): array
    {
        return $this->geometries;
    }
}
