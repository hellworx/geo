<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

final class GeometryCollection extends Geometry
{
    /** @var list<Geometry> */
    private array $geometries;

    /**
     * @param array<int, Geometry> $geometries
     */
    public function __construct(array $geometries)
    {
        $geometries = array_values($geometries);
        /** @var array<int, mixed> $input */
        $input = $geometries;
        foreach ($input as $index => $geometry) {
            if (!$geometry instanceof Geometry) {
                throw new InvalidArgumentException(sprintf(
                    'GeometryCollection geometry at index %d must be an instance of %s.',
                    $index,
                    Geometry::class
                ));
            }
        }
        $this->geometries = $geometries;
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
