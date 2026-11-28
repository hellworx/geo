<?php

use GeoData\GPX\GPXReader;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = (new GPXReader())->readFile(__DIR__ . '/data/sample.gpx');

printf("Creator: %s\n", (string) $document->getCreator());
printf("Name:    %s\n", (string) $document->getMetadata()?->getName());

foreach ($document->getWaypoints() as $waypoint) {
    printf(
        "Waypoint %s at %.5f, %.5f\n",
        (string) $waypoint->getName(),
        $waypoint->getPosition()->getLatitude(),
        $waypoint->getPosition()->getLongitude()
    );
}

foreach ($document->getTracks() as $track) {
    $points = 0;
    foreach ($track->getSegments() as $segment) {
        $points += count($segment->getPoints());
    }
    printf(
        "Track    %s: %d segments, %d points\n",
        (string) $track->getName(),
        count($track->getSegments()),
        $points
    );
}
