<?php

use GeoData\GPX\Writer;
use GeoData\KML\Converter;
use GeoData\KML\Reader;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/kml-to-gpx.php input.kml output.gpx\n");
    exit(1);
}

$kml = (new Reader())->readFile($argv[1]);
$gpx = Converter::toGps($kml);
(new Writer())->writeFile($gpx, $argv[2]);

fwrite(STDOUT, sprintf(
    "Wrote %d waypoints and %d tracks to %s\n",
    count($gpx->getWaypoints()),
    count($gpx->getTracks()),
    $argv[2]
));
fwrite(STDOUT, "Not represented in GPX: KML styles, views, regions, overlays, tours, folders and ExtendedData.\n");
