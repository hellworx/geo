<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

/**
 * GeoJSON style bounding box: all axes of the south-west corner followed by all
 * axes of the north-east corner.
 */
final class BoundingBox
{
    /** @var list<float> */
    private array $values;

    /**
     * @param array<int, mixed> $values
     */
    public function __construct(array $values)
    {
        if (count($values) < 4 || count($values) % 2 !== 0) {
            throw new InvalidArgumentException('A bounding box needs an even number of at least four ordinates.');
        }
        foreach ($values as $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException('Bounding box ordinates must be JSON numbers.');
            }
            if (!is_finite((float) $value)) {
                throw new InvalidArgumentException('Bounding box ordinates must be finite numbers.');
            }
        }
        $values = array_values($values);
        $axes = intdiv(count($values), 2);
        for ($axis = 1; $axis < $axes; $axis++) {
            if ((float) $values[$axis] > (float) $values[$axes + $axis]) {
                throw new InvalidArgumentException('Bounding box non-longitude axes must be ordered low to high.');
            }
        }
        if ((float) $values[1] < -90.0 || (float) $values[$axes + 1] > 90.0) {
            throw new InvalidArgumentException('Bounding box latitudes must be within -90 and 90 degrees.');
        }
        if (
            (float) $values[0] < -180.0 || (float) $values[0] > 180.0
            || (float) $values[$axes] < -180.0 || (float) $values[$axes] > 180.0
        ) {
            throw new InvalidArgumentException('Bounding box longitudes must be within -180 and 180 degrees.');
        }
        $this->values = array_map(static fn ($value): float => (float) $value, $values);
    }

    /**
     * @return list<float>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    public function getDimensions(): int
    {
        return intdiv(count($this->values), 2);
    }

    public function getSouth(): float
    {
        return $this->values[1];
    }

    public function getWest(): float
    {
        return $this->values[0];
    }

    public function getNorth(): float
    {
        return $this->values[intdiv(count($this->values), 2) + 1];
    }

    public function getEast(): float
    {
        return $this->values[intdiv(count($this->values), 2)];
    }
}
