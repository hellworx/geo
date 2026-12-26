<?php

namespace Tests\Geo\OSF;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\GPX\GPXWriter;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\Waypoint;
use Geo\OSF\OSFReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Geo\Support\ZipArchiveFactory;

final class OSFTest extends TestCase
{
    private const OSMAND = 'https://osmand.net/docs/technical/osmand-file-formats/osmand-gpx';

    protected function setUp(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ext-zip is not available.');
        }
    }

    public function testExtractsGpxItemsInManifestOrder(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/tracks/rec/second.gpx', 'subtype' => 'gpx'],
                ['type' => 'GPX', 'file' => 'tracks/rec/first.gpx', 'subtype' => 'gpx'],
            ]),
            'tracks/rec/first.gpx' => $this->gpx('First', '50.0', '19.0'),
            'tracks/rec/second.gpx' => $this->gpx('Second', '51.0', '20.0'),
        ]);

        try {
            $document = (new OSFReader())->readFile($path);

            $this->assertCount(2, $document->getFeatures());
            $this->assertInstanceOf(Track::class, $document->getFeatures()[0]);
            $this->assertSame('Second', $document->getFeatures()[0]->getName());
            $this->assertSame('First', $document->getFeatures()[1]->getName());
            $point = $document->getFeatures()[1]->getSegments()[0]->getPoints()[0];
            $this->assertSame(50.0, $point->getPosition()->getLatitude());
            $this->assertSame(19.0, $point->getPosition()->getLongitude());
            $this->assertSame(100.0, $point->getPosition()->getAltitude());
            $this->assertSame(6.6, $point->getHdop());
            $this->assertSame('2026-12-01T12:13:26Z', $point->getTimeString());
        } finally {
            @unlink($path);
        }
    }

    public function testPreservesOsmAndPointExtensions(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/tracks/rec/ride.gpx', 'subtype' => 'gpx'],
            ]),
            'tracks/rec/ride.gpx' => $this->gpx('Ride', '50.0', '19.0'),
        ]);

        try {
            $document = (new OSFReader())->readFile($path);
            $point = $document->getFeatures()[0]->getSegments()[0]->getPoints()[0];
            $speed = $point->getExtensions()->findByNamespace(self::OSMAND);
            $this->assertCount(1, $speed);
            $this->assertSame('speed', $speed[0]->getLocalName());
            $this->assertSame('7.5', $speed[0]->getText());

            // The extracted track still writes back as valid GPX.
            $this->assertStringContainsString('>7.5</osmand:speed>', (new GPXWriter())->writeString($document));
        } finally {
            @unlink($path);
        }
    }

    public function testStoresManifestInMetadataProperties(): void
    {
        $items = [
            ['type' => 'GPX', 'file' => '/tracks/rec/ride.gpx', 'show_arrows' => true, 'total_distance' => 42.5],
        ];
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest($items, 3),
            'tracks/rec/ride.gpx' => $this->gpx('Ride', '50.0', '19.0'),
        ]);

        try {
            $document = (new OSFReader())->readFile($path);
            $manifest = $document->getMetadata()?->getProperty('osf');
            $this->assertIsArray($manifest);
            $this->assertSame(3, $manifest['version']);
            $this->assertSame($items, $manifest['items']);
            // The metadata bag is not written by other formats.
            $this->assertStringNotContainsString('total_distance', (new GPXWriter())->writeString($document));
        } finally {
            @unlink($path);
        }
    }

    public function testSkipsNonGpxItemsAndUnlistedEntries(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'FAVOURITES', 'file' => '/favourites.gpx'],
                ['type' => 'GLOBAL', 'file' => 'general_settings.json'],
                ['type' => 'GPX', 'file' => '/tracks/rec/kept.gpx', 'subtype' => 'gpx'],
            ]),
            'favourites.gpx' => $this->gpx('Favourite', '52.0', '21.0'),
            'general_settings.json' => '{}',
            'tracks/rec/kept.gpx' => $this->gpx('Kept', '50.0', '19.0'),
            'tracks/rec/unlisted.gpx' => $this->gpx('Unlisted', '53.0', '22.0'),
        ]);

        try {
            $document = (new OSFReader())->readFile($path);
            $this->assertCount(1, $document->getFeatures());
            $this->assertSame('Kept', $document->getFeatures()[0]->getName());
        } finally {
            @unlink($path);
        }
    }

    public function testEmptyItemsReturnsDocumentWithManifest(): void
    {
        $path = ZipArchiveFactory::create(['items.json' => $this->manifest([], 1)]);

        try {
            $document = (new OSFReader())->readFile($path);
            $this->assertSame([], $document->getFeatures());
            $manifest = $document->getMetadata()?->getProperty('osf');
            $this->assertIsArray($manifest);
            $this->assertSame(1, $manifest['version']);
            $this->assertSame([], $manifest['items']);
        } finally {
            @unlink($path);
        }
    }

    public function testReadsFromString(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/tracks/rec/ride.gpx', 'subtype' => 'gpx'],
            ]),
            'tracks/rec/ride.gpx' => $this->gpx('Ride', '50.0', '19.0'),
        ]);

        try {
            $contents = (string) file_get_contents($path);
            $document = (new OSFReader())->readString($contents);
            $this->assertCount(1, $document->getFeatures());
            $this->assertSame('Ride', $document->getFeatures()[0]->getName());
        } finally {
            @unlink($path);
        }
    }

    public function testReadsSampleOsfIfPresent(): void
    {
        $path = dirname(__DIR__, 4) . '/temp/sample.osf';
        if (!is_file($path)) {
            $this->markTestSkipped('temp/sample.osf is not present.');
        }

        $document = (new OSFReader())->readFile($path);
        $this->assertCount(4, $document->getFeatures());
        $points = 0;
        foreach ($document->getFeatures() as $feature) {
            $this->assertInstanceOf(Track::class, $feature);
            foreach ($feature->getSegments() as $segment) {
                $points += count($segment->getPoints());
            }
        }
        $this->assertSame(12737, $points);
        $manifest = $document->getMetadata()?->getProperty('osf');
        $this->assertIsArray($manifest);
        $this->assertSame(3, $manifest['version']);
        $this->assertCount(4, $manifest['items']);
    }

    public function testRejectsMissingManifest(): void
    {
        $path = ZipArchiveFactory::create(['tracks/rec/ride.gpx' => $this->gpx('Ride', '50.0', '19.0')]);
        try {
            $this->expectException(ParseException::class);
            $this->expectExceptionMessage('no items.json manifest');
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    #[DataProvider('invalidManifests')]
    public function testRejectsInvalidManifests(string $contents): void
    {
        $path = ZipArchiveFactory::create(['items.json' => $contents]);
        try {
            $this->expectException(ParseException::class);
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidManifests(): array
    {
        return [
            'not JSON' => ['{oops'],
            'JSON scalar' => ['42'],
            'missing items' => ['{"version": 3}'],
            'items not a list' => ['{"version": 3, "items": {"a": {}}}'],
            'item not an object' => ['{"version": 3, "items": ["GPX"]}'],
            'GPX item without file' => ['{"version": 3, "items": [{"type": "GPX"}]}'],
            'GPX item with empty file' => ['{"version": 3, "items": [{"type": "GPX", "file": ""}]}'],
            'GPX item with non-string file' => ['{"version": 3, "items": [{"type": "GPX", "file": 12}]}'],
        ];
    }

    #[DataProvider('unsafeManifestFiles')]
    public function testRejectsUnsafeManifestFilePaths(string $file): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([['type' => 'GPX', 'file' => $file, 'subtype' => 'gpx']]),
            'tracks/rec/ride.gpx' => $this->gpx('Ride', '50.0', '19.0'),
        ]);
        try {
            $this->expectException(ParseException::class);
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeManifestFiles(): array
    {
        return [
            'parent traversal' => ['../ride.gpx'],
            'nested traversal' => ['tracks/../../ride.gpx'],
            'backslash' => ['tracks\\rec\\ride.gpx'],
            'hash' => ['tracks/rec/ride#1.gpx'],
            'drive letter' => ['C:/ride.gpx'],
        ];
    }

    public function testRejectsMissingGpxEntry(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/tracks/rec/missing.gpx', 'subtype' => 'gpx'],
            ]),
        ]);
        try {
            $this->expectException(ParseException::class);
            $this->expectExceptionMessage('missing entry');
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsDuplicateFileReferences(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/tracks/rec/ride.gpx', 'subtype' => 'gpx'],
                ['type' => 'GPX', 'file' => 'tracks/rec/ride.gpx', 'subtype' => 'gpx'],
            ]),
            'tracks/rec/ride.gpx' => $this->gpx('Ride', '50.0', '19.0'),
        ]);
        try {
            $this->expectException(ParseException::class);
            $this->expectExceptionMessage('repeats GPX entry');
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsTraversalAndAbsoluteEntries(): void
    {
        foreach (['../evil.gpx', '/evil.gpx', 'a/../../evil.gpx', 'C:/evil.gpx', 'a\\evil.gpx'] as $name) {
            $path = ZipArchiveFactory::create([
                'items.json' => $this->manifest([]),
                $name => $this->gpx('Evil', '50.0', '19.0'),
            ]);
            try {
                (new OSFReader())->readFile($path);
                $this->fail('entry name "' . $name . '" must be rejected');
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            } finally {
                @unlink($path);
            }
        }
    }

    public function testRejectsDuplicateEntries(): void
    {
        $path = ZipArchiveFactory::createRaw([
            ['name' => 'items.json', 'data' => $this->manifest([])],
            ['name' => 'items.json', 'data' => $this->manifest([])],
        ]);

        try {
            $this->expectException(ParseException::class);
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsGarbageInput(): void
    {
        $this->expectException(ParseException::class);
        (new OSFReader())->readString('not a zip archive');
    }

    public function testRejectsNonPositiveLimits(): void
    {
        foreach ([[0, 1, 1, 1], [1, 0, 1, 1], [1, 1, 0, 1], [1, 1, 1, 0]] as $limits) {
            try {
                new OSFReader(...$limits);
                $this->fail('OSF limits must be positive.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testFlattensEveryFeatureKindFromOneEntry(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/mixed.gpx', 'subtype' => 'gpx'],
            ]),
            'mixed.gpx' => $this->mixedGpx(),
        ]);

        try {
            $document = (new OSFReader())->readFile($path);

            $this->assertCount(3, $document->getFeatures());
            $this->assertInstanceOf(Waypoint::class, $document->getFeatures()[0]);
            $this->assertSame('Summit', $document->getFeatures()[0]->getName());
            $this->assertInstanceOf(Route::class, $document->getFeatures()[1]);
            $this->assertSame('Road', $document->getFeatures()[1]->getName());
            $this->assertCount(2, $document->getFeatures()[1]->getPoints());
            $this->assertInstanceOf(Track::class, $document->getFeatures()[2]);
            $this->assertSame('Ride', $document->getFeatures()[2]->getName());
            $this->assertCount(2, $document->getFeatures()[2]->getSegments());
            $this->assertCount(1, $document->getFeatures()[2]->getSegments()[0]->getPoints());
            $this->assertCount(2, $document->getFeatures()[2]->getSegments()[1]->getPoints());
        } finally {
            @unlink($path);
        }
    }

    public function testEncryptedArchivesAreRejectedWhenZipCanCreateThem(): void
    {
        if (@trim((string) shell_exec('command -v zip')) === '') {
            $this->markTestSkipped('The zip command is not available.');
        }

        $directory = sys_get_temp_dir() . '/geo-osf-encrypted-' . uniqid('', true);
        $this->assertTrue(mkdir($directory));
        file_put_contents($directory . '/items.json', $this->manifest([]));
        $path = $directory . '/encrypted.osf';

        try {
            $command = 'zip -q -P secret ' . escapeshellarg($path) . ' items.json';
            exec('cd ' . escapeshellarg($directory) . ' && ' . $command, $output, $status);
            if ($status !== 0) {
                $this->markTestSkipped('The zip command could not create an encrypted archive.');
            }

            $this->expectException(ParseException::class);
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($directory . '/items.json');
            @unlink($path);
            @rmdir($directory);
        }
    }

    /**
     * @param array<string, string> $entries
     */
    #[DataProvider('limitedArchives')]
    public function testRejectsArchivesOverLimits(
        array $entries,
        int $maxEntries,
        int $maxEntryBytes,
        int $maxTotalBytes
    ): void {
        $path = ZipArchiveFactory::create($entries);
        try {
            $this->expectException(ParseException::class);
            (new OSFReader($maxEntries, $maxEntryBytes, $maxTotalBytes))->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<string, array{array<string, string>, int, int, int}>
     */
    public static function limitedArchives(): array
    {
        return [
            'entry count' => [
                ['items.json' => self::manifestJson([]), 'a.txt' => 'a'],
                1,
                1000000,
                1000000,
            ],
            'entry size' => [
                ['items.json' => self::manifestJson([])],
                100,
                10,
                1000000,
            ],
            'total size' => [
                ['items.json' => self::manifestJson([]), 'a.txt' => 'a'],
                100,
                1000000,
                10,
            ],
        ];
    }

    public function testRejectsCompressionRatioOverLimit(): void
    {
        $path = ZipArchiveFactory::createRaw([[
            'name' => 'items.json',
            'data' => '',
            'size' => 1000,
            'compressed' => 1,
        ]]);

        try {
            $this->expectException(ParseException::class);
            (new OSFReader(100, 1000000, 1000000, 1))->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsMalformedInnerGpx(): void
    {
        $path = ZipArchiveFactory::create([
            'items.json' => $this->manifest([
                ['type' => 'GPX', 'file' => '/tracks/rec/broken.gpx', 'subtype' => 'gpx'],
            ]),
            'tracks/rec/broken.gpx' => '<gpx><trk>',
        ]);
        try {
            $this->expectException(ParseException::class);
            $this->expectExceptionMessage('Unable to parse GPX entry');
            (new OSFReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function manifest(array $items, int $version = 3): string
    {
        return self::manifestJson($items, $version);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private static function manifestJson(array $items, int $version = 3): string
    {
        return (string) json_encode(['version' => $version, 'items' => $items], JSON_THROW_ON_ERROR);
    }

    private function gpx(string $name, string $lat, string $lon): string
    {
        return '<gpx version="1.1" creator="OsmAnd 5.5.3" xmlns="http://www.topografix.com/GPX/1/1"'
            . ' xmlns:osmand="' . self::OSMAND . '">'
            . '<metadata><name>' . $name . '</name></metadata>'
            . '<trk><name>' . $name . '</name><trkseg>'
            . '<trkpt lat="' . $lat . '" lon="' . $lon . '">'
            . '<ele>100</ele><time>2026-12-01T12:13:26Z</time><hdop>6.6</hdop>'
            . '<extensions><osmand:speed>7.5</osmand:speed></extensions>'
            . '</trkpt></trkseg></trk></gpx>';
    }

    private function mixedGpx(): string
    {
        return '<gpx version="1.1" creator="OsmAnd 5.5.3" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<wpt lat="50.0" lon="19.0"><name>Summit</name></wpt>'
            . '<rte><name>Road</name>'
            . '<rtept lat="50.0" lon="19.0"/><rtept lat="50.1" lon="19.1"/>'
            . '</rte>'
            . '<trk><name>Ride</name>'
            . '<trkseg><trkpt lat="50.2" lon="19.2"/></trkseg>'
            . '<trkseg><trkpt lat="50.3" lon="19.3"/><trkpt lat="50.4" lon="19.4"/></trkseg>'
            . '</trk></gpx>';
    }
}
