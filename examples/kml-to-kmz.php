<?php

use GeoData\KML\KMLReader;
use GeoData\KMZ\KMZWriter;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/kml-to-kmz.php input.kml output.kmz\n");
    exit(1);
}

$document = (new KMLReader())->readFile($argv[1]);
(new KMZWriter())->writeFile($document, $argv[2]);

fwrite(STDOUT, sprintf("Packaged %s as %s (main entry doc.kml)\n", $argv[1], $argv[2]));
fwrite(STDOUT, "Relative resources are not bundled automatically; pass them explicitly to GeoData\\KMZ\\KMZWriter.\n");
