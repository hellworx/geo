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

    public function testChoosesDocKmlThenRootThenNested(): void
    {
        $docKml = $this->kml('Doc');
        $root = $this->kml('Root');
        $nested = $this->kml('Nested');

        $path = $this->archive(['b.kml' => $root, 'a.kml' => $root, 'doc.kml' => $docKml]);
        try {
            $this->assertSame('Doc', (new KMZReader())->readFile($path)->getFeatures()[0]->getProperty('name'));
        } finally {
            @unlink($path);
        }

        $path = $this->archive(['b.kml' => $root, 'a.kml' => $root]);
        try {
            $this->assertSame('Root', (new KMZReader())->readFile($path)->getFeatures()[0]->getProperty('name'));
        } finally {
            @unlink($path);
        }

        $path = $this->archive(['nested/z.kml' => $nested, 'other/y.kml' => $nested]);
        try {
            $this->assertSame('Nested', (new KMZReader())->readFile($path)->getFeatures()[0]->getProperty('name'));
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

    public function testRejectsMissingKmlAndGarbageInput(): void
    {
        $path = $this->archive(['readme.txt' => 'nothing']);
        try {
            $this->expectException(ParseException::class);
            (new KMZReader())->readFile($path);
        } finally {
            @unlink($path);
        }

        $this->expectException(ParseException::class);
        (new KMZReader())->readString('not a zip archive');
    }

    public function testEntryCountEntrySizeAndCompressionRatioLimits(): void
    {
        $path = $this->archive(['doc.kml' => $this->kml('Doc'), 'a.txt' => 'a']);
        try {
            $this->expectException(ParseException::class);
            (new KMZReader(1))->readFile($path);
        } finally {
            @unlink($path);
        }

        $path = $this->archive(['doc.kml' => $this->kml('Doc')]);
        try {
            $this->expectException(ParseException::class);
            (new KMZReader(100, 10))->readFile($path);
        } finally {
            @unlink($path);
        }

        $path = $this->archive(['doc.kml' => $this->kml('Doc')]);
        try {
            $this->expectException(ParseException::class);
            (new KMZReader(100, 1000000, 1000000, 1))->readFile($path);
        } finally {
            @unlink($path);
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
