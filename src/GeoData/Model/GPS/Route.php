<?php

namespace GeoData\Model\GPS;

final class Route extends Path
{
    /** @var list<RoutePoint> */
    private array $points = [];

    /**
     * @param array<int, RoutePoint> $points
     */
    public function __construct(array $points = [])
    {
        parent::__construct();
        foreach ($points as $point) {
            $this->addPoint($point);
        }
    }

    public function addPoint(RoutePoint $point): void
    {
        $this->points[] = $point;
    }

    /**
     * @return list<RoutePoint>
     */
    public function getPoints(): array
    {
        return $this->points;
    }
}
