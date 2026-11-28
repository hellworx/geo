<?php

use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GPX\GPXWriter;
use GeoData\Model\Document;
use GeoData\Model\Geometry\Geometry;
use GeoData\Model\Geometry\GeometryCollection;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\MultiLineString;
use GeoData\Model\Geometry\MultiPoint;
use GeoData\Model\Geometry\Point;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php examples/geojson-to-gpx.php input.geojson output.gpx\n");
    exit(1);
}

$source = (new GeoJSONReader())->readFile($argv[1]);
$gpx = new Document();
$gpx->setCreator('hellworx/geodata');

/**
 * Appends one geometry, and every part of a collection, to the GPX document.
 */
function addGeometry(Document $gpx, Geometry $geometry, ?string $name): void
{
    foreach (geometryParts($geometry) as $part) {
        if ($part instanceof Point) {
            $waypoint = new Waypoint($part->getPosition());
            $waypoint->setName($name);
            $gpx->addWaypoint($waypoint);
        } elseif ($part instanceof LineString) {
            $track = new Track();
            $track->setName($name);
            $segment = new TrackSegment();
            foreach ($part->getPositions() as $position) {
                $segment->addPoint(new TrackPoint($position));
            }
            $track->addSegment($segment);
            $gpx->addTrack($track);
        }
    }
}

foreach ($source->getFeatures() as $feature) {
    $geometry = $feature->getGeometry();
    if ($geometry === null) {
        continue;
    }
    $name = $feature->getProperty('name');
    addGeometry($gpx, $geometry, is_string($name) ? $name : null);
}

// A GeoJSON root may be a bare geometry rather than a FeatureCollection.
if ($source->getGeometry() !== null) {
    addGeometry($gpx, $source->getGeometry(), null);
}

(new GPXWriter())->writeFile($gpx, $argv[2]);
fwrite(STDOUT, sprintf(
    "Wrote %d waypoints and %d tracks to %s\n",
    count($gpx->getWaypoints()),
    count($gpx->getTracks()),
    $argv[2]
));

/**
 * @return list<Geometry>
 */
function geometryParts(Geometry $geometry): array
{
    if ($geometry instanceof Point || $geometry instanceof LineString) {
        return [$geometry];
    }
    if ($geometry instanceof MultiPoint) {
        $points = [];
        foreach ($geometry->getPositions() as $position) {
            $points[] = new Point($position);
        }
        return $points;
    }
    if ($geometry instanceof MultiLineString) {
        return $geometry->getLineStrings();
    }
    if ($geometry instanceof GeometryCollection) {
        $parts = [];
        foreach ($geometry->getGeometries() as $child) {
            $parts = array_merge($parts, geometryParts($child));
        }
        return $parts;
    }

    // Polygons and multi polygons have no lossless GPX equivalent.
    return [];
}
