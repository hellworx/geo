<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Geometry\Position;

/**
 * gx:LatLonQuad: a four-corner quad used by rotated ground overlays.
 */
final class GxLatLonQuad extends AbstractGeometry
{
    /** @var list<Position> */
    private array $positions;

    /**
     * @param array<int, Position> $positions
     */
    public function __construct(array $positions = [], ?string $id = null, ?string $targetId = null)
    {
        parent::__construct($id, $targetId);
        if (count($positions) !== 4) {
            throw new InvalidArgumentException('gx:LatLonQuad requires exactly four corner positions.');
        }

        $this->positions = array_values($positions);
    }

    /**
     * @return list<Position>
     */
    public function getPositions(): array
    {
        return $this->positions;
    }
}
