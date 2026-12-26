<?php

use Geo\OSF\OSFReader;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!class_exists(\ZipArchive::class)) {
    fwrite(STDERR, "OSF examples require the zip extension.\n");
    exit(1);
}

// Build a small OsmAnd package from the sample GPX, then extract it back.
$path = tempnam(sys_get_temp_dir(), 'geo-osf-');
if ($path === false) {
    fwrite(STDERR, "Unable to create a temporary OSF file.\n");
    exit(1);
}

try {
    $zip = new \ZipArchive();
    if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Unable to create a temporary OSF archive.\n");
        exit(1);
    }
    $zip->addFromString('items.json', (string) json_encode([
        'version' => 3,
        'items' => [
            [
                'type' => 'GPX',
                'file' => '/tracks/rec/sample.gpx',
                'subtype' => 'gpx',
                'show_arrows' => false,
                'total_distance' => 1234.5,
            ],
        ],
    ], JSON_THROW_ON_ERROR));
    $zip->addFile(__DIR__ . '/data/sample.gpx', 'tracks/rec/sample.gpx');
    $zip->close();

    $document = (new OSFReader())->readFile($path);

    printf("Features: %d\n", count($document->getFeatures()));
    foreach ($document->getFeatures() as $feature) {
        $properties = $feature->getProperties();
        printf(
            "  %-15s %s\n",
            $feature->getGeometry()?->getType() ?? 'none',
            (string) ($properties->name ?? '')
        );
    }
    $manifest = $document->getMetadata()?->getProperty('osf');
    printf("Manifest version: %s\n", is_array($manifest) ? (string) $manifest['version'] : 'n/a');
} finally {
    @unlink($path);
}
