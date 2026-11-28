<?php

use GeoData\GeoJSON\GeoJSONReader;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = (new GeoJSONReader())->readFile(__DIR__ . '/data/sample.geojson');

printf("Root type: %s\n", (string) $document->getRootType());
printf("Features:  %d\n", count($document->getFeatures()));

foreach ($document->getFeatures() as $feature) {
    $geometry = $feature->getGeometry();
    printf(
        "  %-15s %s\n",
        $geometry === null ? 'none' : $geometry->getType(),
        (string) $feature->getProperty('name')
    );
}
