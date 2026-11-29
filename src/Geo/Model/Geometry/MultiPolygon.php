<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

final class MultiPolygon extends Geometry
{
    /** @var list<Polygon> */
    private array $polygons;

    /**
     * @param array<int, Polygon> $polygons
     */
    public function __construct(array $polygons)
    {
        $polygons = array_values($polygons);
        /** @var array<int, mixed> $input */
        $input = $polygons;
        foreach ($input as $index => $polygon) {
            if (!$polygon instanceof Polygon) {
                throw new InvalidArgumentException(sprintf(
                    'MultiPolygon polygon at index %d must be an instance of %s.',
                    $index,
                    Polygon::class
                ));
            }
            if ($polygon->getRings() === []) {
                throw new InvalidArgumentException('A GeoJSON MultiPolygon polygon needs at least one ring.');
            }
        }
        $this->polygons = $polygons;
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
