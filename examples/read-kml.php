<?php

use GeoData\KML\KMLReader;
use GeoData\Model\Kml\AbstractContainer;
use GeoData\Model\Kml\AbstractFeature;
use GeoData\Model\Kml\Placemark;

require dirname(__DIR__) . '/vendor/autoload.php';

$document = (new KMLReader())->readFile(__DIR__ . '/data/sample.kml');
$kml = $document->getKml();
if ($kml === null) {
    fwrite(STDERR, "Not a KML document.\n");
    exit(1);
}

printf("Root features: %d\n", count($kml->getFeatures()));
foreach ($kml->getFeatures() as $feature) {
    printFeature($feature, 0);
}

/**
 * KML containers nest, so walk the tree to reach every placemark.
 */
function printFeature(AbstractFeature $feature, int $depth): void
{
    $indent = str_repeat('  ', $depth);
    printf("%s%s: %s\n", $indent, shortName($feature), (string) $feature->getName());

    if ($feature instanceof Placemark) {
        $geometry = $feature->getGeometry();
        printf("%s  geometry: %s\n", $indent, $geometry === null ? 'none' : shortName($geometry));
    } elseif ($feature instanceof AbstractContainer) {
        foreach ($feature->getFeatures() as $child) {
            printFeature($child, $depth + 1);
        }
    }
}

function shortName(object $object): string
{
    $class = $object::class;
    return substr($class, strrpos($class, '\\') + 1);
}
