<?php

use GeoData\GPX\Reader;
use GeoData\GeoJSON\Writer;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\MultiLineString;
use GeoData\Model\Geometry\Point;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/gpx-to-geojson.php input.gpx output.geojson\n");
    exit(1);
}

$gpx = (new Reader())->readFile($argv[1]);
$geojson = new Document();
$geojson->setRootType('FeatureCollection');

foreach ($gpx->getWaypoints() as $waypoint) {
    $feature = new Feature(new Point($waypoint->getPosition()));
    $feature->setProperties((object) ['name' => $waypoint->getName(), 'type' => 'waypoint']);
    $geojson->addFeature($feature);
}

foreach ($gpx->getRoutes() as $route) {
    $positions = [];
    foreach ($route->getPoints() as $point) {
        $positions[] = $point->getPosition();
    }
    if ($positions !== []) {
        $feature = new Feature(new LineString($positions));
        $feature->setProperties((object) ['name' => $route->getName(), 'type' => 'route']);
        $geojson->addFeature($feature);
    }
}

foreach ($gpx->getTracks() as $track) {
    $lines = [];
    foreach ($track->getSegments() as $segment) {
        $positions = [];
        foreach ($segment->getPoints() as $point) {
            $positions[] = $point->getPosition();
        }
        if ($positions !== []) {
            $lines[] = new LineString($positions);
        }
    }
    if ($lines !== []) {
        $geometry = count($lines) === 1 ? $lines[0] : new MultiLineString($lines);
        $feature = new Feature($geometry);
        $feature->setProperties((object) ['name' => $track->getName(), 'type' => 'track']);
        $geojson->addFeature($feature);
    }
}

(new Writer())->writeFile($geojson, $argv[2]);
fwrite(STDOUT, sprintf("Wrote %d features to %s\n", count($geojson->getFeatures()), $argv[2]));
