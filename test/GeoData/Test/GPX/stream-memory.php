<?php

use GeoData\GPX\GPXReader;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$points = 0;
foreach ((new GPXReader())->stream($argv[1]) as $event) {
    if ($event['event'] === GPXReader::TRACK_POINT) {
        $points++;
    }
}

echo 'points=' . $points . "\n";
echo 'peak_bytes=' . memory_get_peak_usage(true) . "\n";
