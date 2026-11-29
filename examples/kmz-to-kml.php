<?php

use Geo\KML\KMLWriter;
use Geo\KMZ\KMZReader;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/kmz-to-kml.php input.kmz output.kml\n");
    exit(1);
}

$document = (new KMZReader())->readFile($argv[1]);
(new KMLWriter())->writeFile($document, $argv[2]);

fwrite(STDOUT, sprintf(
    "Wrote %s with %d features from %s\n",
    $argv[2],
    count($document->getFeatures()),
    $argv[1]
));
