<?php

use GeoData\KML\KMLWriter;
use GeoData\KMZ\KMZReader;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/kmz-to-kml.php input.kmz output.kml\n");
    exit(1);
}

$document = (new KMZReader())->readFile($argv[1]);
$resources = $document->getKml()?->getResources();
(new KMLWriter())->writeFile($document, $argv[2]);

$count = $resources === null ? 0 : count($resources->names());
fwrite(STDOUT, sprintf(
    "Wrote %s from main entry %s (%d other archive resources)\n",
    $argv[2],
    $resources?->getMainEntry() ?? 'n/a',
    $count
));
$resources?->close();
