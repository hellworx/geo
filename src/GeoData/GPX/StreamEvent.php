<?php

namespace GeoData\GPX;

/**
 * A single GPX stream event. Values are model objects of the type implied by
 * the event name; track and route start events may be filled while streaming
 * continues, so read header fields after the matching end event.
 */
final class StreamEvent
{
    public const DOCUMENT_START = 'documentStart';
    public const METADATA = 'metadata';
    public const WAYPOINT = 'waypoint';
    public const ROUTE_START = 'routeStart';
    public const ROUTE_POINT = 'routePoint';
    public const ROUTE_END = 'routeEnd';
    public const TRACK_START = 'trackStart';
    public const TRACK_SEGMENT_START = 'trackSegmentStart';
    public const TRACK_POINT = 'trackPoint';
    public const TRACK_SEGMENT_END = 'trackSegmentEnd';
    public const TRACK_END = 'trackEnd';
    public const DOCUMENT_END = 'documentEnd';

    private string $name;
    private mixed $value;

    public function __construct(string $name, mixed $value)
    {
        $this->name = $name;
        $this->value = $value;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }
}
