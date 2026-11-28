<?php

namespace GeoData\Model\GPS;

use GeoData\Model\Extension\ExtensionBag;

final class TrackSegment
{
    /** @var list<TrackPoint> */
    private array $points = [];
    private ExtensionBag $extensions;

    /**
     * @param array<int, TrackPoint> $points
     */
    public function __construct(array $points = [])
    {
        $this->extensions = new ExtensionBag();
        foreach ($points as $point) {
            $this->addPoint($point);
        }
    }

    public function addPoint(TrackPoint $point): void
    {
        $this->points[] = $point;
    }

    /**
     * @return list<TrackPoint>
     */
    public function getPoints(): array
    {
        return $this->points;
    }

    public function getExtensions(): ExtensionBag
    {
        return $this->extensions;
    }
}
