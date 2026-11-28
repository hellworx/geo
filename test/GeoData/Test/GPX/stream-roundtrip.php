<?php

use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;
use GeoData\GPX\Writer;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\Geometry\Position;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$path = $argv[1];
$points = (int) $argv[2];

// Write incrementally: no segment or point list is ever built in memory.
$writer = new Writer();
$writer->start($path, 'large-roundtrip');

$track = new Track();
$track->setName('Large');
$writer->startTrack($track);
$writer->startSegment();
for ($index = 0; $index < $points; $index++) {
    $latitude = 50.0 + ($index % 100000) / 1000000;
    $longitude = 19.0 + ($index % 100000) / 1000000;
    $writer->writeTrackPoint(new TrackPoint(new Position($longitude, $latitude, (float) ($index % 500))));
}
$writer->endSegment();
$writer->endTrack();
$writer->end();

// Stream the result back and verify the content without materializing it.
$count = 0;
$first = null;
$last = null;
$tracks = 0;
$segments = 0;
foreach ((new Reader())->stream($path) as $event) {
    if ($event->getName() === StreamEvent::TRACK_START) {
        $tracks++;
    } elseif ($event->getName() === StreamEvent::TRACK_SEGMENT_START) {
        $segments++;
    } elseif ($event->getName() === StreamEvent::TRACK_POINT) {
        $position = $event->getValue()->getPosition();
        if ($count === 0) {
            $first = $position;
        }
        $last = $position;
        $count++;
    }
}

echo "written_points={$points}\n";
echo "points={$count}\n";
echo "tracks={$tracks}\n";
echo "segments={$segments}\n";
echo 'peak_bytes=' . memory_get_peak_usage(true) . "\n";
echo 'first_lon=' . ($first === null ? 'none' : sprintf('%.6F', $first->getLongitude())) . "\n";
echo 'last_lon=' . ($last === null ? 'none' : sprintf('%.6F', $last->getLongitude())) . "\n";
