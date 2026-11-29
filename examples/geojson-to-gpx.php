<?php

use Geo\GeoJSON\GeoJSONReader;
use Geo\GPX\GPXWriter;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/geojson-to-gpx.php input.geojson output.gpx\n");
    exit(1);
}

$document = (new GeoJSONReader())->readFile($argv[1]);
(new GPXWriter())->writeFile($document, $argv[2]);

printf("Wrote %s from %s\n", $argv[2], $argv[1]);
