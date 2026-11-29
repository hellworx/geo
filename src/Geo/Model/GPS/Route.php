<?php

namespace Geo\Model\GPS;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Point as GeometryPoint;
use Geo\Model\Geometry\Position;

final class Route extends Path implements FeatureInterface
{
    /** @var list<RoutePoint> */
    private array $points = [];

    /**
     * @param array<int, RoutePoint> $points
     */
    public function __construct(array $points = [])
    {
        parent::__construct();
        /** @var array<int, mixed> $input */
        $input = array_values($points);
        foreach ($input as $index => $point) {
            if (!$point instanceof RoutePoint) {
                throw new InvalidArgumentException(sprintf(
                    'Route point at index %d must be an instance of %s.',
                    $index,
                    RoutePoint::class
                ));
            }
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

    public function getId(): mixed
    {
        return null;
    }

    public function hasId(): bool
    {
        return false;
    }

    public function getGeometry(): ?Geometry
    {
        $positions = $this->positions();
        $count = count($positions);
        if ($count === 0) {
            return null;
        }
        if ($count === 1) {
            return new GeometryPoint($positions[0]);
        }

        return new LineString($positions);
    }

    public function getProperties(): ?\stdClass
    {
        return $this->buildProperties();
    }

    public function getBoundingBox(): ?BoundingBox
    {
        return null;
    }

    /**
     * @return list<Position>
     */
    private function positions(): array
    {
        $positions = [];
        foreach ($this->points as $point) {
            $positions[] = $point->getPosition();
        }

        return $positions;
    }
}
