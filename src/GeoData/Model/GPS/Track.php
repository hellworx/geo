<?php

namespace GeoData\Model\GPS;

final class Track extends Path
{
    /** @var list<TrackSegment> */
    private array $segments = [];

    /**
     * @param array<int, TrackSegment> $segments
     */
    public function __construct(array $segments = [])
    {
        parent::__construct();
        foreach ($segments as $segment) {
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
}
