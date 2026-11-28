<?php

use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$points = 0;
foreach ((new Reader())->stream($argv[1]) as $event) {
    if ($event->getName() === StreamEvent::TRACK_POINT) {
        $points++;
    }
}

echo 'points=' . $points . "\n";
echo 'peak_bytes=' . memory_get_peak_usage(true) . "\n";
