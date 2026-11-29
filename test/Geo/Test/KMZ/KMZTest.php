<?php

namespace Tests\Geo\KMZ;

use Geo\Exception\InvalidArgumentException;
use Geo\Exception\ParseException;
use Geo\KML\KMLReader;
use Geo\KMZ\KMZReader;
use Geo\KMZ\KMZWriter;
use Geo\Model\Document;
use Geo\Model\Feature;
use Geo\Model\Geometry\LineString;
use Geo\Model\Geometry\Point;
use Geo\Model\Geometry\Position;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KMZTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ext-zip is not available.');
        }
    }

    public function testKmlKmzKmlRoundTrip(): void
    {
        $document = $this->document();
        $path = $this->temporaryPath();

        try {
            (new KMZWriter())->writeFile($document, $path);
            $reloaded = (new KMZReader())->readFile($path);

            $this->assertCount(3, $reloaded->getFeatures());
            $this->assertSame('Summit', $reloaded->getFeatures()[0]->getProperty('name'));
            $this->assertInstanceOf(Point::class, $reloaded->getFeatures()[0]->getGeometry());
            $this->assertSame(
                ['2026-01-01T00:00:00Z', null],
                $reloaded->getFeatures()[1]->getProperty('coordTimes')
            );
        } finally {
            @unlink($path);
        }
    }

    public function testWriteStringAndReadString(): void
    {
        $archive = (new KMZWriter())->writeString($this->document());
        $reloaded = (new KMZReader())->readString($archive);

        $this->assertCount(3, $reloaded->getFeatures());
        $this->assertSame('Line', $reloaded->getFeatures()[1]->getProperty('name'));
    }

    public function testReadsMainEntryThroughZipStreamAndStreamsFeatures(): void
    {
        $path = $this->temporaryPath();
        try {
            (new KMZWriter())->writeFile($this->document(), $path);
            $features = iterator_to_array((new KMZReader())->streamFeatures($path), false);
            $this->assertCount(3, $features);
            $this->assertSame('Summit', $features[0]->getProperty('name'));
        } finally {
            @unlink($path);
        }
    }

    public function testChoosesDocKmlOverOtherRootEntries(): void
    {
        $path = $this->archive([
            'b.kml' => $this->kml('Root B'),
            'a.kml' => $this->kml('Root A'),
            'doc.kml' => $this->kml('Doc'),
        ]);

        try {
            $this->assertSame('Doc', (new KMZReader())->readFile($path)->getFeatures()[0]->getProperty('name'));
        } finally {
            @unlink($path);
        }
    }

    public function testChoosesFirstSortedRootKml(): void
    {
        $path = $this->archive(['b.kml' => $this->kml('Root B'), 'a.kml' => $this->kml('Root A')]);

        try {
            $this->assertSame('Root A', (new KMZReader())->readFile($path)->getFeatures()[0]->getProperty('name'));
        } finally {
            @unlink($path);
        }
    }

    public function testChoosesFirstSortedNestedKml(): void
    {
        $path = $this->archive([
            'nested/z.kml' => $this->kml('Nested Z'),
            'other/y.kml' => $this->kml('Nested Y'),
        ]);

        try {
            $this->assertSame('Nested Z', (new KMZReader())->readFile($path)->getFeatures()[0]->getProperty('name'));
        } finally {
            @unlink($path);
        }
    }

    public function testWriterAddsResourcesInSortedOrder(): void
    {
        $first = $this->temporaryPath();
        $second = $this->temporaryPath();
        $path = $this->temporaryPath();
        file_put_contents($first, 'first');
        file_put_contents($second, 'second');

        try {
            (new KMZWriter())->writeFile($this->document(), $path, [
                'z.txt' => $second,
                'a.txt' => $first,
            ]);

            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path));
            $names = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $names[] = $zip->getNameIndex($index);
            }
            $this->assertSame(['doc.kml', 'a.txt', 'z.txt'], $names);
            $this->assertSame('first', (string) $zip->getFromName('a.txt'));
            $zip->close();
        } finally {
            @unlink($first);
            @unlink($second);
            @unlink($path);
        }
    }

    public function testRejectsTraversalAndAbsoluteEntries(): void
    {
        foreach (['../evil.kml', '/evil.kml', 'a/../../evil.kml', 'C:/evil.kml', 'a\\evil.kml'] as $name) {
            $path = $this->archive([$name => $this->kml('Evil'), 'doc.kml' => $this->kml('Doc')]);
            try {
                (new KMZReader())->readFile($path);
                $this->fail('entry name "' . $name . '" must be rejected');
            } catch (ParseException) {
                $this->addToAssertionCount(1);
            } finally {
                @unlink($path);
            }
        }
    }

    public function testRejectsArchiveWithoutKml(): void
    {
        $path = $this->archive(['readme.txt' => 'nothing']);
        try {
            $this->expectException(ParseException::class);
            (new KMZReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsGarbageInput(): void
    {
        $this->expectException(ParseException::class);
        (new KMZReader())->readString('not a zip archive');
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
        $path = $this->archive($entries);
        try {
            $this->expectException(ParseException::class);
            (new KMZReader($maxEntries, $maxEntryBytes, $maxTotalBytes))->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<string, array{array<string, string>, int, int, int}>
     */
    public static function limitedArchives(): array
    {
        $kml = '<kml xmlns="' . KMLReader::NS . '"><Document><Placemark><name>Doc</name>'
            . '<Point><coordinates>1,2</coordinates></Point></Placemark></Document></kml>';

        return [
            'entry count' => [['doc.kml' => $kml, 'a.txt' => 'a'], 1, 1000000, 1000000],
            'entry size' => [['doc.kml' => $kml], 100, 10, 1000000],
            'total size' => [['doc.kml' => $kml, 'a.txt' => 'a'], 100, 1000000, 10],
        ];
    }

    public function testRejectsCompressionRatioOverLimit(): void
    {
        $path = $this->rawArchive([[
            'name' => 'doc.kml',
            'data' => '',
            'size' => 1000,
            'compressed' => 1,
        ]]);

        try {
            $this->expectException(ParseException::class);
            (new KMZReader(100, 1000000, 1000000, 1))->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsDuplicateEntries(): void
    {
        $path = $this->rawArchive([
            ['name' => 'doc.kml', 'data' => $this->kml('One')],
            ['name' => 'doc.kml', 'data' => $this->kml('Two')],
        ]);

        try {
            $this->expectException(ParseException::class);
            (new KMZReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsNonEmptyEntryWithZeroCompressedSize(): void
    {
        $path = $this->rawArchive([[
            'name' => 'doc.kml',
            'data' => $this->kml('Doc'),
            'compressed' => 0,
        ]]);

        try {
            $this->expectException(ParseException::class);
            (new KMZReader())->readFile($path);
        } finally {
            @unlink($path);
        }
    }

    public function testWriterRejectsDestinationContainingHash(): void
    {
        $directory = sys_get_temp_dir() . '/geo-kmz-hash-' . uniqid('', true);
        $this->assertTrue(mkdir($directory));
        $path = $directory . '/doc#1.kmz';

        try {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('must not contain "#"');
            (new KMZWriter())->writeFile($this->document(), $path);
        } finally {
            $this->assertFileDoesNotExist($path);
            @rmdir($directory);
        }
    }

    public function testWriterCreatesArchiveBesideDestinationAndCleansUp(): void
    {
        $directory = sys_get_temp_dir() . '/geo-kmz-dir-' . uniqid('', true);
        $this->assertTrue(mkdir($directory));
        $path = $directory . '/doc.kmz';

        try {
            (new KMZWriter())->writeFile($this->document(), $path);

            $this->assertFileExists($path);
            $this->assertTrue(is_readable($path));
            $this->assertSame(
                ['doc.kmz'],
                array_values(array_diff(scandir($directory) ?: [], ['.', '..']))
            );
            $this->assertCount(3, (new KMZReader())->readFile($path)->getFeatures());
        } finally {
            @unlink($path);
            @rmdir($directory);
        }
    }

    public function testWriterRejectsUnsafeResourceNames(): void
    {
        $source = $this->temporaryPath();
        $path = $this->temporaryPath();
        file_put_contents($source, 'resource');

        try {
            foreach (['../escape.txt', '/absolute.txt', 'doc.kml', 'a//b.txt', 'a\\b.txt'] as $name) {
                try {
                    (new KMZWriter())->writeFile($this->document(), $path, [$name => $source]);
                    $this->fail('resource name "' . $name . '" must be rejected');
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            @unlink($source);
            @unlink($path);
        }
    }

    public function testEncryptedArchivesAreRejectedWhenZipCanCreateThem(): void
    {
        if (@trim((string) shell_exec('command -v zip')) === '') {
            $this->markTestSkipped('The zip command is not available.');
        }

        $directory = sys_get_temp_dir() . '/geo-kmz-encrypted-' . uniqid('', true);
        $this->assertTrue(mkdir($directory));
        $plain = $directory . '/doc.kml';
        $path = $directory . '/encrypted.zip';
        file_put_contents($plain, $this->kml('Secret'));

        try {
            $command = 'zip -q -P secret ' . escapeshellarg($path) . ' ' . escapeshellarg('doc.kml');
            exec('cd ' . escapeshellarg($directory) . ' && ' . $command, $output, $status);
            if ($status !== 0) {
                $this->markTestSkipped('The zip command could not create an encrypted archive.');
            }

            $this->expectException(ParseException::class);
            (new KMZReader())->readFile($path);
        } finally {
            @unlink($plain);
            @unlink($path);
            @rmdir($directory);
        }
    }

    private function document(): Document
    {
        $document = new Document();
        $document->addFeature(new Feature(new Point(new Position(19.9, 50.0, 220.0)), (object) ['name' => 'Summit']));
        $document->addFeature(new Feature(
            new LineString([new Position(1.0, 2.0), new Position(3.0, 4.0)]),
            (object) ['name' => 'Line', 'coordTimes' => ['2026-01-01T00:00:00Z', null]]
        ));
        $document->addFeature(new Feature(new Point(new Position(5.0, 6.0)), (object) ['name' => 'End']));

        return $document;
    }

    private function kml(string $name): string
    {
        return '<kml xmlns="' . KMLReader::NS . '"><Document><Placemark><name>' . $name
            . '</name><Point><coordinates>1,2</coordinates></Point></Placemark></Document></kml>';
    }

    /**
     * Builds a stored ZIP file directly so tests can create entries that
     * ZipArchive itself would normalise (duplicates, bogus sizes).
     *
     * @param list<array{name: string, data: string, size?: int, compressed?: int}> $entries
     */
    private function rawArchive(array $entries): string
    {
        $local = '';
        $central = '';
        foreach ($entries as $entry) {
            $name = $entry['name'];
            $data = $entry['data'];
            $size = $entry['size'] ?? strlen($data);
            $compressed = $entry['compressed'] ?? strlen($data);
            $crc = crc32($data);
            $offset = strlen($local);

            $local .= pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $compressed,
                $size,
                strlen($name),
                0
            ) . $name . $data;
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $compressed,
                $size,
                strlen($name),
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;
        }

        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            count($entries),
            count($entries),
            strlen($central),
            strlen($local),
            0
        );
        $path = $this->temporaryPath();
        file_put_contents($path, $local . $central . $eocd);

        return $path;
    }

    /**
     * @param array<string, string> $entries
     */
    private function archive(array $entries): string
    {
        $path = $this->temporaryPath();
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            $this->fail('Unable to create a test archive.');
        }
        foreach ($entries as $name => $contents) {
            if (!$zip->addFromString($name, $contents)) {
                $zip->close();
                $this->fail('Unable to add "' . $name . '" to a test archive.');
            }
        }
        $zip->close();

        return $path;
    }

    private function temporaryPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-kmz-');
        $this->assertNotFalse($path);
        @unlink($path);

        return (string) $path;
    }
}
