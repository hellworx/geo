<?php

use Geo\GeoJSON\GeoJSONWriter;
use Geo\GPX\GPXReader;
use Geo\Model\Feature;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Point;
use Geo\Model\GPS\Track;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/gpx-to-geojson-stream.php input.gpx output.geojson\n");
    exit(1);
}

$reader = new GPXReader();
$writer = new GeoJSONWriter();
$writer->start($argv[2]);

$track = null;
$trackIndex = 0;
$segmentIndex = 0;
/** @var list<\Geo\Model\GPS\TrackPoint> $points */
$points = [];

try {
    foreach ($reader->stream($argv[1]) as $event) {
        switch ($event['event']) {
            case GPXReader::WAYPOINT:
                $writer->writeFeature($event['value']);
                break;

            case GPXReader::ROUTE_END:
                $writer->writeFeature($event['value']);
                break;

            case GPXReader::TRACK_START:
                $track = $event['value'];
                $segmentIndex = 0;
                break;

            case GPXReader::TRACK_SEGMENT_START:
                $points = [];
                break;

            case GPXReader::TRACK_POINT:
                $points[] = $event['value'];
                break;

            case GPXReader::TRACK_SEGMENT_END:
                if ($points !== []) {
                    $writer->writeFeature(segmentFeature($track, $points, $trackIndex, $segmentIndex));
                }
                $segmentIndex++;
                break;

            case GPXReader::TRACK_END:
                $trackIndex++;
                $track = null;
                break;
        }
    }
    $writer->end();
} catch (\Throwable $exception) {
    $writer->end();
    throw $exception;
}

printf("Wrote %s from %s\n", $argv[2], $argv[1]);

/**
 * @param list<\Geo\Model\GPS\TrackPoint> $points
 */
function segmentFeature(?Track $track, array $points, int $trackIndex, int $segmentIndex): Feature
{
    $properties = $track?->getProperties();
    $properties = $properties === null ? new \stdClass() : clone $properties;
    $properties->gpxType = 'track';
    $name = $track?->getName();
    $properties->gpxTrack = $name !== null && $name !== '' ? $name : 'track-' . $trackIndex;
    $properties->gpxSegment = $segmentIndex;

    $positions = [];
    $times = [];
    $hasTime = false;
    foreach ($points as $point) {
        $positions[] = $point->getPosition();
        $time = $point->getTimeString()
            ?? $point->getTime()?->format(\DateTimeInterface::RFC3339_EXTENDED);
        $times[] = $time;
        $hasTime = $hasTime || $time !== null;
    }
    if ($hasTime) {
        $properties->coordTimes = $times;
    }

    $geometry = count($positions) === 1 ? new Point($positions[0]) : new LineString($positions);

    return new Feature($geometry, $properties);
}
