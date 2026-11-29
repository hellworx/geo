<?php

use Geo\GPX\GPXReader;
use Geo\GeoJSON\GeoJSONWriter;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/gpx-to-geojson.php input.gpx output.geojson\n");
    exit(1);
}

$document = (new GPXReader())->readFile($argv[1]);
(new GeoJSONWriter())->writeFile($document, $argv[2]);

printf("Wrote %s from %s\n", $argv[2], $argv[1]);
