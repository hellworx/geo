<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

final class MultiPoint extends Geometry
{
    /** @var list<Position> */
    private array $positions;

    /**
     * @param array<int, Position> $positions
     */
    public function __construct(array $positions)
    {
        $positions = array_values($positions);
        /** @var array<int, mixed> $input */
        $input = $positions;
        foreach ($input as $index => $position) {
            if (!$position instanceof Position) {
                throw new InvalidArgumentException(sprintf(
                    'MultiPoint position at index %d must be an instance of %s.',
                    $index,
                    Position::class
                ));
            }
        }
        $this->positions = $positions;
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
