<?php

namespace GeoData\Model\Presentation;

/**
 * A KML StyleMap: normal/highlight (or arbitrary) keys pointing at styles.
 */
final class StyleMap extends StyleSelector
{
    use \GeoData\Model\Extension\UnknownChildren;

    /** @var list<Pair> */
    private array $pairs;

    /**
     * @param array<int, Pair> $pairs
     */
    public function __construct(?string $id = null, ?string $targetId = null, array $pairs = [])
    {
        parent::__construct($id, $targetId);
        $this->pairs = array_values($pairs);
    }

    /**
     * @return list<Pair>
     */
    public function getPairs(): array
    {
        return $this->pairs;
    }

    public function addPair(Pair $pair): void
    {
        $this->pairs[] = $pair;
    }
}
