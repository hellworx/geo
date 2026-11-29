<?php

use Geo\GPX\GPXReader;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\Waypoint;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = (new GPXReader())->readFile(__DIR__ . '/data/sample.gpx');

printf("Creator: %s\n", (string) $document->getCreator());
printf("Name:    %s\n", (string) $document->getMetadata()?->getName());

foreach ($document->getFeatures() as $feature) {
    if ($feature instanceof Waypoint) {
        printf(
            "Waypoint %s at %.5f, %.5f\n",
            (string) $feature->getName(),
            $feature->getPosition()->getLatitude(),
            $feature->getPosition()->getLongitude()
        );
    } elseif ($feature instanceof Route) {
        printf("Route    %s: %d points\n", (string) $feature->getName(), count($feature->getPoints()));
    } elseif ($feature instanceof Track) {
        $points = 0;
        foreach ($feature->getSegments() as $segment) {
            $points += count($segment->getPoints());
        }
        printf(
            "Track    %s: %d segments, %d points\n",
            (string) $feature->getName(),
            count($feature->getSegments()),
            $points
        );
    }
}
