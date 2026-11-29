<?php

use Geo\GPX\GPXReader;
use Geo\GPX\GPXWriter;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$points = 0;
$writer = new GPXWriter();
$writer->start($argv[1] . '.copy', 'memory-test');
foreach ((new GPXReader())->stream($argv[1]) as $event) {
    if ($event['event'] === GPXReader::TRACK_POINT) {
        $points++;
    }
    $writer->apply($event);
}
$writer->end();
unlink($argv[1] . '.copy');

echo 'points=' . $points . "\n";
echo 'peak_bytes=' . memory_get_peak_usage(true) . "\n";
