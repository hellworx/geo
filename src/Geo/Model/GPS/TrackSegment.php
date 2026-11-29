<?php

namespace Geo\Model\GPS;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Extension\ExtensionBag;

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
        /** @var array<int, mixed> $input */
        $input = array_values($points);
        foreach ($input as $index => $point) {
            if (!$point instanceof TrackPoint) {
                throw new InvalidArgumentException(sprintf(
                    'TrackSegment point at index %d must be an instance of %s.',
                    $index,
                    TrackPoint::class
                ));
            }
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
