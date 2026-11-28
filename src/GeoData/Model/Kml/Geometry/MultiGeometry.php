<?php

namespace GeoData\Model\Kml\Geometry;

/**
 * KML MultiGeometry: an ordered collection of geometries.
 */
final class MultiGeometry extends AbstractGeometry
{
    /** @var list<AbstractGeometry> */
    private array $geometries;

    /**
     * @param array<int, AbstractGeometry> $geometries
     */
    public function __construct(array $geometries = [], ?string $id = null, ?string $targetId = null)
    {
        parent::__construct($id, $targetId);
        $this->geometries = array_values($geometries);
    }

    /**
     * @return list<AbstractGeometry>
     */
    public function getGeometries(): array
    {
        return $this->geometries;
    }

    public function addGeometry(AbstractGeometry $geometry): void
    {
        $this->geometries[] = $geometry;
    }
}
