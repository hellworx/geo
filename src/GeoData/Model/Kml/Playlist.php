<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Extension\ExtensionBag;

/**
 * gx:Playlist: the ordered primitives of a tour.
 */
final class Playlist
{
    /** @var list<TourPrimitive> */
    private array $primitives;
    private ExtensionBag $unknown;

    /**
     * @param array<int, TourPrimitive> $primitives
     */
    public function __construct(array $primitives = [], ?ExtensionBag $unknown = null)
    {
        $this->primitives = array_values($primitives);
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    /**
     * @return list<TourPrimitive>
     */
    public function getPrimitives(): array
    {
        return $this->primitives;
    }

    public function addPrimitive(TourPrimitive $primitive): void
    {
        $this->primitives[] = $primitive;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
