<?php

namespace Geo\Model\Geometry;

use Geo\Exception\InvalidArgumentException;

final class MultiLineString extends Geometry
{
    /** @var list<LineString> */
    private array $lineStrings;

    /**
     * @param array<int, LineString> $lineStrings
     */
    public function __construct(array $lineStrings)
    {
        $lineStrings = array_values($lineStrings);
        /** @var array<int, mixed> $input */
        $input = $lineStrings;
        foreach ($input as $index => $lineString) {
            if (!$lineString instanceof LineString) {
                throw new InvalidArgumentException(sprintf(
                    'MultiLineString line at index %d must be an instance of %s.',
                    $index,
                    LineString::class
                ));
            }
            if ($lineString->count() === 0) {
                throw new InvalidArgumentException('A GeoJSON MultiLineString line must not be empty.');
            }
        }
        $this->lineStrings = $lineStrings;
    }

    public function getType(): string
    {
        return 'MultiLineString';
    }

    /**
     * @return list<LineString>
     */
    public function getLineStrings(): array
    {
        return $this->lineStrings;
    }
}
