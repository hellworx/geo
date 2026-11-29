<?php

use Geo\KML\KMLReader;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$features = 0;
foreach ((new KMLReader())->streamFeatures($argv[1]) as $feature) {
    $features++;
}

echo 'features=' . $features . "\n";
echo 'peak_bytes=' . memory_get_peak_usage(true) . "\n";
