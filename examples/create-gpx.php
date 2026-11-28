<?php

use GeoData\GPX\GPXWriter;
use GeoData\Model\Document;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\Geometry\Position;
use GeoData\Model\Metadata;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = new Document();
$document->setCreator('hellworx/geodata examples');

$metadata = new Metadata();
$metadata->setName('Evening stroll');
$document->setMetadata($metadata);

// Positions are longitude, latitude, then altitude in metres. Each group is one
// segment: a GPS gap starts a new segment and existing segments are never joined.
$segments = [
    [
        [new Position(19.9372, 50.0614, 219.0), '2026-01-01T17:00:00Z'],
        [new Position(19.9400, 50.0620, 221.0), '2026-01-01T17:05:00Z'],
    ],
    [
        [new Position(19.9450, 50.0630, 224.0), '2026-01-01T17:20:00Z'],
        [new Position(19.9500, 50.0640, 226.0), '2026-01-01T17:25:00Z'],
    ],
];

$track = new Track();
$track->setName('Evening stroll');

foreach ($segments as $points) {
    $segment = new TrackSegment();
    foreach ($points as [$position, $when]) {
        $point = new TrackPoint($position);
        $point->setTime(new DateTimeImmutable($when));
        $segment->addPoint($point);
    }
    $track->addSegment($segment);
}
$document->addTrack($track);

echo (new GPXWriter())->writeString($document);
