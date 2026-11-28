<?php

use GeoData\GPX\Reader;
use GeoData\KML\Converter;
use GeoData\KML\Writer;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/gpx-to-kml.php input.gpx output.kml\n");
    exit(1);
}

$gpx = (new Reader())->readFile($argv[1]);
$kml = Converter::fromGps($gpx);
(new Writer())->writeFile($kml, $argv[2]);

$container = $kml->getKml()?->getFeatures()[0] ?? null;
$features = $container instanceof \GeoData\Model\Kml\AbstractContainer ? count($container->getFeatures()) : 0;
fwrite(STDOUT, sprintf("Wrote %d KML features to %s\n", $features, $argv[2]));
fwrite(STDOUT, "Not represented in KML: GPX point extensions, symbols, fix/HDOP/DGPS fields, links and copyright.\n");
