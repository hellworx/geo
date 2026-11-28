<?php

namespace GeoData\GPX;

use GeoData\Exception\GeoDataException;
use GeoData\Model\Document;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\RoutePoint;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;
use GeoData\Model\Metadata;

/**
 * Incremental GPX writer accepting the same structural events the reader
 * stream emits, so a stream can be copied or converted in bounded memory.
 *
 * The associated Writer must already be started with start() or startString();
 * the document end event carries accumulated root extensions, which are
 * written when it arrives. Call Writer::end() to finish.
 */
final class StreamWriter
{
    private Writer $writer;

    /**
     * @internal Use Writer::newStream() after starting the writer.
     */
    public function __construct(Writer $writer)
    {
        $this->writer = $writer;
    }

    public function apply(StreamEvent $event): void
    {
        switch ($event->getName()) {
            case StreamEvent::DOCUMENT_START:
                return;
            case StreamEvent::METADATA:
                $this->writer->writeMetadata($this->model($event, Metadata::class));
                return;
            case StreamEvent::WAYPOINT:
                $this->writer->writeWaypoint($this->model($event, Waypoint::class));
                return;
            case StreamEvent::ROUTE_START:
                $this->writer->startRoute($this->model($event, Route::class));
                return;
            case StreamEvent::ROUTE_POINT:
                $this->writer->writeRoutePoint($this->model($event, RoutePoint::class));
                return;
            case StreamEvent::ROUTE_END:
                $this->writer->endRoute();
                return;
            case StreamEvent::TRACK_START:
                $this->writer->startTrack($this->model($event, Track::class));
                return;
            case StreamEvent::TRACK_SEGMENT_START:
                $this->writer->startSegment();
                return;
            case StreamEvent::TRACK_POINT:
                $this->writer->writeTrackPoint($this->model($event, TrackPoint::class));
                return;
            case StreamEvent::TRACK_SEGMENT_END:
                $this->writer->endSegment($this->model($event, TrackSegment::class));
                return;
            case StreamEvent::TRACK_END:
                $this->writer->endTrack();
                return;
            case StreamEvent::DOCUMENT_END:
                $document = $this->model($event, Document::class);
                if (!$document->getExtensions()->isEmpty()) {
                    $this->writer->writeExtensions($document->getExtensions());
                }
                return;
            default:
                throw new GeoDataException(sprintf('Unknown GPX stream event "%s".', $event->getName()));
        }
    }

    /**
     * @template TModel of object
     * @param class-string<TModel> $class
     * @return TModel
     */
    private function model(StreamEvent $event, string $class): object
    {
        $value = $event->getValue();
        if (!$value instanceof $class) {
            throw new GeoDataException(sprintf(
                'GPX stream event "%s" must carry a %s value.',
                $event->getName(),
                $class
            ));
        }

        return $value;
    }
}
