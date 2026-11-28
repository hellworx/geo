<?php

use GeoData\GPX\GPXReader;
use GeoData\GeoJSON\GeoJSONWriter;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\GeometryCollection;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Point;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/gpx-to-geojson.php input.gpx output.geojson\n");
    exit(1);
}

$gpx = (new GPXReader())->readFile($argv[1]);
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
    // GeoJSON has no one-position LineString; a single point is a Point.
    if (count($positions) === 1) {
        $feature = new Feature(new Point($positions[0]));
        $feature->setProperties((object) ['name' => $route->getName(), 'type' => 'route']);
        $geojson->addFeature($feature);
    } elseif ($positions !== []) {
        $feature = new Feature(new LineString($positions));
        $feature->setProperties((object) ['name' => $route->getName(), 'type' => 'route']);
        $geojson->addFeature($feature);
    }
}

foreach ($gpx->getTracks() as $track) {
    $geometries = [];
    foreach ($track->getSegments() as $segment) {
        $positions = [];
        foreach ($segment->getPoints() as $point) {
            $positions[] = $point->getPosition();
        }
        // GeoJSON has no one-position LineString; a single point is a Point.
        if (count($positions) === 1) {
            $geometries[] = new Point($positions[0]);
        } elseif ($positions !== []) {
            $geometries[] = new LineString($positions);
        }
    }

    if ($geometries === []) {
        continue;
    }
    $geometry = count($geometries) === 1
        ? $geometries[0]
        : new GeometryCollection($geometries);
    $feature = new Feature($geometry);
    $feature->setProperties((object) ['name' => $track->getName(), 'type' => 'track']);
    $geojson->addFeature($feature);
}

(new GeoJSONWriter())->writeFile($geojson, $argv[2]);
fwrite(STDOUT, sprintf("Wrote %d features to %s\n", count($geojson->getFeatures()), $argv[2]));
