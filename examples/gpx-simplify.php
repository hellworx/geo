<?php

use GeoData\Algorithm\Simplify;
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\Model\Document;
use GeoData\Model\GPS\Path;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackSegment;

require dirname(__DIR__) . '/vendor/autoload.php';

if ($argc < 4) {
    fwrite(STDERR, "Usage: php examples/gpx-simplify.php input.gpx output.gpx tolerance_meters\n");
    exit(1);
}

if (!is_numeric($argv[3])) {
    fwrite(STDERR, "Tolerance must be a number of meters.\n");
    exit(1);
}
$tolerance = (float) $argv[3];
if (!is_finite($tolerance) || $tolerance < 0) {
    fwrite(STDERR, "Tolerance must be a finite, non-negative number of meters.\n");
    exit(1);
}

$source = (new GPXReader())->readFile($argv[1]);
$output = new Document();
$output->setCreator($source->getCreator() ?? 'hellworx/geodata');
$output->setVersion($source->getVersion());
$output->setMetadata($source->getMetadata());

foreach ($source->getWaypoints() as $waypoint) {
    $output->addWaypoint($waypoint);
}
foreach ($source->getRoutes() as $route) {
    $output->addRoute($route);
}
foreach ($source->getExtensions()->all() as $extension) {
    $output->getExtensions()->add($extension);
}

$before = 0;
$after = 0;
foreach ($source->getTracks() as $sourceTrack) {
    $track = new Track();
    copyPath($sourceTrack, $track);

    foreach ($sourceTrack->getSegments() as $sourceSegment) {
        $points = $sourceSegment->getPoints();
        $positions = [];
        foreach ($points as $point) {
            $positions[] = $point->getPosition();
        }

        $before += count($positions);
        $indices = Simplify::indices($positions, $tolerance);
        $after += count($indices);

        $segment = new TrackSegment();
        foreach ($indices as $index) {
            // Reuse the original point so timestamps, GPS fields and vendor
            // extensions survive simplification.
            $segment->addPoint($points[$index]);
        }
        foreach ($sourceSegment->getExtensions()->all() as $extension) {
            $segment->getExtensions()->add($extension);
        }
        $track->addSegment($segment);
    }
    $output->addTrack($track);
}

(new GPXWriter())->writeFile($output, $argv[2]);
fwrite(STDOUT, sprintf(
    "Simplified %d points to %d with %.1f m tolerance; wrote %s\n",
    $before,
    $after,
    $tolerance,
    $argv[2]
));

function copyPath(Path $source, Path $target): void
{
    $target->setName($source->getName());
    $target->setComment($source->getComment());
    $target->setDescription($source->getDescription());
    $target->setSource($source->getSource());
    $target->setNumber($source->getNumber());
    $target->setType($source->getType());
    foreach ($source->getLinks() as $link) {
        $target->addLink($link);
    }
    foreach ($source->getExtensions()->all() as $extension) {
        $target->getExtensions()->add($extension);
    }
}
