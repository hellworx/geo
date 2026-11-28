<?php

namespace Tests\GeoData\Writer;

use GeoData\Exception\GeoDataException;
use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GeoJSON\GeoJSONWriter;
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\KML\KMLReader;
use GeoData\KML\KMLWriter;
use GeoData\KMZ\KMZWriter;
use PHPUnit\Framework\TestCase;
use Tests\GeoData\Support\FaultyStream;

/**
 * What happens to a writer when the sink fails underneath it. The sink is
 * {@see FaultyStream}, which takes bytes up to a budget and then rejects every
 * write, or the real `/dev/full` where a plain path is required.
 *
 * GeoJSON (and KMZ through `ZipArchive`) already check their writes and throw.
 * The XMLWriter-based GPX/KML writers do not yet — the ledger at the bottom
 * pins that silent data loss until `P0-1.13` in temp/Improvements.md lands.
 */
final class WriterFaultTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/documents';

    protected function setUp(): void
    {
        FaultyStream::register();
    }

    public function testGeoJsonReportsAShortWrite(): void
    {
        $document = (new GeoJSONReader())->readString(self::fixture('sample.geojson'));
        FaultyStream::failAfter(100);

        try {
            (new GeoJSONWriter())->writeFile($document, FaultyStream::path('geojson'));
            $this->fail('A short write must be reported.');
        } catch (GeoDataException $exception) {
            $this->assertStringContainsString('Unable to write GeoJSON file', $exception->getMessage());
            $this->assertGreaterThan(0, FaultyStream::$rejected, 'the sink must actually have failed');
        }
    }

    public function testGeoJsonReportsAFailedClose(): void
    {
        $document = (new GeoJSONReader())->readString(self::fixture('sample.geojson'));
        FaultyStream::failAfter(PHP_INT_MAX);
        FaultyStream::failOnClose();

        try {
            (new GeoJSONWriter())->writeFile($document, FaultyStream::path('geojson-close'));
            $this->fail('A failed close must be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('refused to close', $exception->getMessage());
            $this->assertGreaterThan(0, FaultyStream::$accepted, 'the write itself must have succeeded');
        }
    }

    public function testKmzReportsAFullDisk(): void
    {
        if (!FaultyStream::fullDiskWorks()) {
            $this->markTestSkipped('This host has no usable /dev/full.');
        }
        $document = (new KMLReader())->readString(self::fixture('sample.kml'));

        $this->expectException(GeoDataException::class);
        (new KMZWriter())->writeFile($document, FaultyStream::FULL_DISK);
    }

    /**
     * Ledger: `GPXWriter` ignores the failed `flush()`, so a broken sink is
     * silently accepted. Turns red (the writer throws) once `P0-1.13` is fixed.
     */
    public function testGpxWriteFileCurrentlyIgnoresAFailedSink(): void
    {
        $document = (new GPXReader())->readString(self::fixture('sample.gpx'));
        FaultyStream::failAfter(0);

        $this->assertSwallowed('P0-1.13', function () use ($document): void {
            (new GPXWriter())->writeFile($document, FaultyStream::path('gpx'));
        });
    }

    /**
     * Ledger: same silent loss through the incremental start/apply/end path.
     */
    public function testGpxIncrementalWriteCurrentlyIgnoresAFailedSink(): void
    {
        $source = self::FIXTURES . '/sample.gpx';
        FaultyStream::failAfter(0);

        $this->assertSwallowed('P0-1.13', function () use ($source): void {
            $writer = new GPXWriter();
            $writer->start(FaultyStream::path('gpx-stream'), 'geodata tests');
            foreach ((new GPXReader())->stream($source) as $event) {
                $writer->apply($event);
            }
            $writer->end();
        });
    }

    /**
     * Ledger: `KMLWriter` ignores the failed `flush()` too.
     */
    public function testKmlWriteFileCurrentlyIgnoresAFailedSink(): void
    {
        $document = (new KMLReader())->readString(self::fixture('sample.kml'));
        FaultyStream::failAfter(0);

        $this->assertSwallowed('P0-1.13', function () use ($document): void {
            (new KMLWriter())->writeFile($document, FaultyStream::path('kml'));
        });
    }

    /**
     * Asserts the callback completed without reporting the failed sink, which
     * is the bug; and that the sink really did fail, so the test is not vacuous.
     */
    private function assertSwallowed(string $improvementId, callable $write): void
    {
        $thrown = null;
        try {
            $write();
        } catch (GeoDataException $exception) {
            $thrown = $exception;
        }

        $this->assertGreaterThan(0, FaultyStream::$rejected, 'the fault sink must have rejected the write');
        $this->assertNull(
            $thrown,
            sprintf(
                '%s is fixed: the writer now reports the failed sink (%s). Invert this ledger test to '
                . 'expectException(GeoDataException::class) and, when all ledger entries are gone, delete it.',
                $improvementId,
                $thrown === null ? '' : $thrown->getMessage()
            )
        );
    }

    private static function fixture(string $name): string
    {
        $contents = file_get_contents(self::FIXTURES . '/' . $name);
        self::assertIsString($contents, 'the shared fixture "documents/' . $name . '" must exist');

        return $contents;
    }
}
