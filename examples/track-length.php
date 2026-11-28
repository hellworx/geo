<?php

use GeoData\Algorithm\Statistics;
use GeoData\GPX\GPXReader;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = (new GPXReader())->readFile(__DIR__ . '/data/sample.gpx');
$statistics = Statistics::analyze($document);

printf("Points:        %d in %d segments\n", $statistics->getPointCount(), $statistics->getSegmentCount());
printf("Length:        %.3f km\n", $statistics->getLength() / 1000);
printf("Elevation:     %.1f m gain, %.1f m loss\n", $statistics->getElevationGain(), $statistics->getElevationLoss());
printf("Elapsed:       %d s, moving %d s\n", round($statistics->getElapsedSeconds()), round($statistics->getMovingSeconds()));
printf(
    "Max speed:     %s km/h\n",
    $statistics->getMaxSpeed() === null ? 'n/a' : sprintf('%.1f', $statistics->getMaxSpeed() * 3.6)
);

$bounds = $statistics->getBounds();
if ($bounds !== null) {
    printf(
        "Bounds:        %.5f, %.5f to %.5f, %.5f\n",
        $bounds->getMinLatitude(),
        $bounds->getMinLongitude(),
        $bounds->getMaxLatitude(),
        $bounds->getMaxLongitude()
    );
}
