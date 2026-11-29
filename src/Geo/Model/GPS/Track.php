<?php

namespace Geo\Model\GPS;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\FeatureInterface;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\Geometry;
use Geo\Model\Geometry\GeometryCollection;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\MultiLineString;
use Geo\Model\Geometry\Point as GeometryPoint;
use Geo\Model\Geometry\Position;

final class Track extends Path implements FeatureInterface
{
    /** @var list<TrackSegment> */
    private array $segments = [];

    /**
     * @param array<int, TrackSegment> $segments
     */
    public function __construct(array $segments = [])
    {
        parent::__construct();
        /** @var array<int, mixed> $input */
        $input = array_values($segments);
        foreach ($input as $index => $segment) {
            if (!$segment instanceof TrackSegment) {
                throw new InvalidArgumentException(sprintf(
                    'Track segment at index %d must be an instance of %s.',
                    $index,
                    TrackSegment::class
                ));
            }
            $this->addSegment($segment);
        }
    }

    public function addSegment(TrackSegment $segment): void
    {
        $this->segments[] = $segment;
    }

    /**
     * @return list<TrackSegment>
     */
    public function getSegments(): array
    {
        return $this->segments;
    }

    public function getId(): mixed
    {
        return null;
    }

    public function hasId(): bool
    {
        return false;
    }

    /**
     * Segment boundaries are never bridged. A track whose segments all have at
     * least two points becomes a LineString or MultiLineString; a one-point
     * segment forces a GeometryCollection of points and lines.
     */
    public function getGeometry(): ?Geometry
    {
        $segments = array_values(array_filter(
            $this->segments,
            static fn (TrackSegment $segment): bool => $segment->getPoints() !== []
        ));
        if ($segments === []) {
            return null;
        }

        $allLines = true;
        foreach ($segments as $segment) {
            if (count($segment->getPoints()) < 2) {
                $allLines = false;
                break;
            }
        }

        if ($allLines) {
            $lines = [];
            foreach ($segments as $segment) {
                $lines[] = new LineString($this->positions($segment));
            }

            return count($lines) === 1 ? $lines[0] : new MultiLineString($lines);
        }

        $parts = [];
        foreach ($segments as $segment) {
            $positions = $this->positions($segment);
            $parts[] = count($positions) === 1
                ? new GeometryPoint($positions[0])
                : new LineString($positions);
        }

        return count($parts) === 1 ? $parts[0] : new GeometryCollection($parts);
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
    private function positions(TrackSegment $segment): array
    {
        $positions = [];
        foreach ($segment->getPoints() as $point) {
            $positions[] = $point->getPosition();
        }

        return $positions;
    }
}
