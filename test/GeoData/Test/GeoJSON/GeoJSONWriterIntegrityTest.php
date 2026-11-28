<?php

namespace Tests\GeoData\GeoJSON;

use GeoData\Exception\InvalidArgumentException;
use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GeoJSON\GeoJSONWriter;
use GeoData\Model\Document;
use GeoData\Model\Feature;
use GeoData\Model\Geometry\LineString;
use GeoData\Model\Geometry\Point;
use GeoData\Model\Geometry\Position;
use PHPUnit\Framework\TestCase;
use Tests\GeoData\Support\FaultyStream;

/**
 * File output must be complete (short writes looped) and atomic (a failure
 * never truncates an existing destination), see P0-1.7 in temp/Improvements.md.
 */
final class GeoJSONWriterIntegrityTest extends TestCase
{
    /** @var list<string> */
    private array $directories = [];

    protected function setUp(): void
    {
        FaultyStream::register();
    }

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            foreach (glob($directory . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($directory);
        }
        $this->directories = [];
    }

    public function testShortWritesAreLoopedUntilTheDocumentIsComplete(): void
    {
        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0)), (object) ['name' => 'a']));

        $expected = (new GeoJSONWriter())->writeString($document);
        FaultyStream::partialWrites(7);

        (new GeoJSONWriter())->writeFile($document, FaultyStream::path('partial-feature'));

        $this->assertSame($expected, FaultyStream::$contents);
        $this->assertSame(strlen($expected), FaultyStream::$accepted);
    }

    public function testFeatureCollectionShortWritesStillProduceValidJson(): void
    {
        $document = new Document();
        $document->addFeature(new Feature(new Point(new Position(1.0, 2.0)), (object) ['name' => 'a']));
        $document->addFeature(new Feature(new Point(new Position(3.0, 4.0)), (object) ['name' => 'b']));
        FaultyStream::partialWrites(11);

        (new GeoJSONWriter())->writeFile($document, FaultyStream::path('partial-collection'));

        $decoded = json_decode(FaultyStream::$contents, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('FeatureCollection', $decoded['type']);
        $this->assertCount(2, $decoded['features']);
        $this->assertSame(strlen(FaultyStream::$contents), FaultyStream::$accepted);
    }

    public function testFailedWriteLeavesAnExistingFileUntouched(): void
    {
        $path = $this->tempDirectory() . '/collection.geojson';
        file_put_contents($path, '{"original":true}');

        $document = new Document();
        $document->addFeature(new Feature(new LineString([new Position(1.0, 2.0)]), null));

        try {
            (new GeoJSONWriter())->writeFile($document, $path);
            $this->fail('the invalid feature must be reported');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('at least two positions', $exception->getMessage());
        }

        $this->assertSame('{"original":true}', file_get_contents($path));
        $this->assertSame([], glob($path . '.tmp.*') ?: [], 'the temporary file must be cleaned up');
    }

    public function testSuccessfulWriteReplacesTheFileAndLeavesNoTemporary(): void
    {
        $path = $this->tempDirectory() . '/point.geojson';
        file_put_contents($path, 'stale');

        $document = new Document();
        $document->setRootType('Feature');
        $document->addFeature(new Feature(new Point(new Position(5.0, 6.0)), null));

        (new GeoJSONWriter())->writeFile($document, $path);

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Feature', $decoded['type']);
        $this->assertSame([5.0, 6.0], $decoded['geometry']['coordinates']);
        $this->assertSame([], glob($path . '.tmp.*') ?: []);
    }

    private function tempDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/geodata-geojson-' . uniqid('', true);
        self::assertTrue(mkdir($directory, 0700));
        $this->directories[] = $directory;

        return $directory;
    }
}
