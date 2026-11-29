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
$trackKey = '';
$nextTrackKey = 0;
$segmentIndex = 0;
$route = null;
/** @var array<string, true> $usedTrackKeys */
$usedTrackKeys = [];
/** @var list<\Geo\Model\GPS\TrackPoint> $points */
$points = [];

foreach ($reader->stream($argv[1]) as $event) {
    switch ($event['event']) {
        case GPXReader::WAYPOINT:
            $writer->writeFeature($event['value']);
            break;

        case GPXReader::ROUTE_START:
            $route = $event['value'];
            break;

        case GPXReader::ROUTE_POINT:
            $route?->addPoint($event['value']);
            break;

        case GPXReader::ROUTE_END:
            $writer->writeFeature($event['value']);
            $route = null;
            break;

        case GPXReader::TRACK_START:
            $track = $event['value'];
            $trackKey = trackKey($track, $usedTrackKeys, $nextTrackKey);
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
                $writer->writeFeature(segmentFeature($track, $points, $trackKey, $segmentIndex));
            }
            $segmentIndex++;
            break;

        case GPXReader::TRACK_END:
            $track = null;
            $trackKey = '';
            break;
    }
}
$writer->end();

printf("Wrote %s from %s\n", $argv[2], $argv[1]);

/**
 * @param array<string, true> $used
 */
function trackKey(Track $track, array &$used, int &$nextIndex): string
{
    $name = $track->getName();
    if ($name !== null && $name !== '' && !isset($used[$name])) {
        $used[$name] = true;

        return $name;
    }

    while (true) {
        $candidate = 'track-' . $nextIndex;
        $nextIndex++;
        if (!isset($used[$candidate])) {
            $used[$candidate] = true;

            return $candidate;
        }
    }
}

/**
 * @param list<\Geo\Model\GPS\TrackPoint> $points
 */
function segmentFeature(?Track $track, array $points, string $trackKey, int $segmentIndex): Feature
{
    $properties = $track?->getProperties();
    $properties = $properties === null ? new \stdClass() : clone $properties;
    $properties->gpxType = 'track';
    $properties->gpxTrack = $trackKey;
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
