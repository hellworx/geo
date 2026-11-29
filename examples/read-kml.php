<?php

use Geo\KML\KMLReader;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = (new KMLReader())->readFile(__DIR__ . '/data/sample.kml');

printf("Name:     %s\n", (string) $document->getMetadata()?->getName());
printf("Features: %d\n", count($document->getFeatures()));

foreach ($document->getFeatures() as $feature) {
    $geometry = $feature->getGeometry();
    printf(
        "  %-15s %s\n",
        $geometry === null ? 'none' : $geometry->getType(),
        (string) $feature->getProperty('name')
    );
}
