<?php

use GeoData\GPX\GPXReader;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$reader = new GPXReader();
$points = 0;
$first = null;
$middle = null;
$last = null;
$metadata = null;
$midIndex = isset($argv[2]) ? intdiv((int) $argv[2], 2) : null;

foreach ($reader->stream($argv[1]) as $event) {
    if ($event['event'] === GPXReader::METADATA) {
        $metadata = $event['value']->getName();
    } elseif ($event['event'] === GPXReader::TRACK_POINT) {
        $position = $event['value']->getPosition();
        if ($points === 0) {
            $first = $position;
        }
        if ($midIndex !== null && $points === $midIndex) {
            $middle = $position;
        }
        $last = $position;
        $points++;
    }
}

echo "points={$points}\n";
echo 'peak_bytes=' . memory_get_peak_usage(true) . "\n";
echo 'metadata=' . $metadata . "\n";
echo 'first_lon=' . ($first === null ? 'none' : sprintf('%.6F', $first->getLongitude())) . "\n";
echo 'middle_lon=' . ($middle === null ? 'none' : sprintf('%.6F', $middle->getLongitude())) . "\n";
echo 'last_lon=' . ($last === null ? 'none' : sprintf('%.6F', $last->getLongitude())) . "\n";
