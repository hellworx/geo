<?php

namespace GeoData\Model\Geometry;

final class MultiLineString extends Geometry
{
    /** @var list<LineString> */
    private array $lineStrings;

    /**
     * @param array<int, LineString> $lineStrings
     */
    public function __construct(array $lineStrings)
    {
        $this->lineStrings = array_values($lineStrings);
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
