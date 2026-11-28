<?php

use GeoData\Algorithm\Distance;
use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;
use GeoData\Model\GPS\TrackPoint;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php examples/gpx-stats-streaming.php input.gpx\n");
    exit(1);
}

$reader = new Reader();
$points = 0;
$segments = 0;
$distance = 0.0;
$previous = null;
$minLat = $minLon = null;
$maxLat = $maxLon = null;

foreach ($reader->stream($argv[1]) as $event) {
    if ($event->getName() === StreamEvent::TRACK_SEGMENT_START) {
        $segments++;
        $previous = null;
    } elseif ($event->getName() === StreamEvent::TRACK_POINT) {
        $point = $event->getValue();
        if (!$point instanceof TrackPoint) {
            continue;
        }
        $position = $point->getPosition();
        $points++;
        if ($previous !== null) {
            $distance += Distance::haversine($previous, $position);
        }
        $previous = $position;

        $lat = $position->getLatitude();
        $lon = $position->getLongitude();
        $minLat = $minLat === null ? $lat : min($minLat, $lat);
        $maxLat = $maxLat === null ? $lat : max($maxLat, $lat);
        $minLon = $minLon === null ? $lon : min($minLon, $lon);
        $maxLon = $maxLon === null ? $lon : max($maxLon, $lon);
    }
}

echo json_encode([
    'points' => $points,
    'segments' => $segments,
    'length_m' => round($distance, 2),
    'bounds' => $minLat === null ? null : [
        'min_lat' => $minLat,
        'min_lon' => $minLon,
        'max_lat' => $maxLat,
        'max_lon' => $maxLon,
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
