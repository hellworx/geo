<?php

namespace Tests\GeoData\Symmetry;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Exception\ParseException;
use GeoData\GeoJSON\GeoJSONReader;
use GeoData\GeoJSON\GeoJSONWriter;
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\KML\KMLReader;
use GeoData\KML\KMLWriter;
use GeoData\KMZ\KMZReader;
use GeoData\KMZ\KMZWriter;
use GeoData\Model\Document;
use GeoData\Model\Presentation\KmlTime;
use GeoData\Model\Presentation\TimeStamp;
use PHPUnit\Framework\TestCase;

/**
 * Read/write symmetry: what a reader accepts, its format's writer must be able
 * to write back without losing or altering data, so `read -> write -> read`
 * settles on a fixed point. The shared fixtures in `fixtures/documents` cover
 * every modelled family; the ledger at the bottom pins the cases where the
 * library is asymmetric today, with the id of its entry in temp/Improvements.md.
 */
final class RoundTripTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/documents';

    public function testGpxSampleIsSymmetric(): void
    {
        $fixture = self::fixture('sample.gpx');
        $reader = new GPXReader();
        $writer = new GPXWriter();

        $first = $writer->writeString($reader->readString($fixture));
        $second = $writer->writeString($reader->readString($first));

        $this->assertSame($first, $second, 'the second pass must be byte identical');
        $this->assertStringContainsString('<gpxtpx:hr>120</gpxtpx:hr>', $first);
        $this->assertSame(4, substr_count($first, '<v:colour'), 'every preserved extension element must survive');
        $this->assertStringContainsString('domain="example.com"', $first);

        $original = $reader->readString($fixture);
        $reparsed = $reader->readString($first);
        $this->assertSame($first, $writer->writeString($reparsed));
    }

    public function testGeoJsonSampleIsSymmetric(): void
    {
        $fixture = self::fixture('sample.geojson');
        $reader = new GeoJSONReader();
        $writer = new GeoJSONWriter();

        $first = $writer->writeString($reader->readString($fixture));
        $second = $writer->writeString($reader->readString($first));

        $this->assertSame($first, $second, 'the second pass must be byte identical');
        foreach (['"bbox"', '"note":"foreign member"', '"vendor"', '"nested"', 'null', 'GeometryCollection'] as $needle) {
            $this->assertStringContainsString($needle, $first, 'foreign members, ids and null geometry must survive');
        }

        $this->assertCount(6, $reader->readString($fixture)->getFeatures());
        $this->assertCount(6, $reader->readString($first)->getFeatures());
    }

    public function testKmlSampleIsSymmetric(): void
    {
        $fixture = self::fixture('sample.kml');
        $reader = new KMLReader();
        $writer = new KMLWriter();

        $first = $writer->writeString($reader->readString($fixture));
        $second = $writer->writeString($reader->readString($first));

        $this->assertSame($first, $second, 'the second pass must be byte identical');
        foreach (
            ['jane@example.com', 'Bold', '<x:extra', 'gx:playMode', 'rectangle', 'SimpleArrayData', 'delayedStart'] as $needle
        ) {
            $this->assertStringContainsString($needle, $first, 'every modelled family must survive');
        }

        $original = $reader->readString($fixture);
        $reparsed = $reader->readString($first);
        $this->assertSame(
            self::kmlFeatureCounts($original),
            self::kmlFeatureCounts($reparsed),
            'the re-parsed model must contain the same features'
        );
    }

    public function testKmzSampleIsSymmetric(): void
    {
        $document = (new KMLReader())->readString(self::fixture('sample.kml'));

        $archive = (new KMZWriter())->writeString($document);
        $fromArchive = (new KMZReader())->readString($archive);

        $kmlWriter = new KMLWriter();
        $this->assertSame($kmlWriter->writeString($document), $kmlWriter->writeString($fromArchive));
    }

    /**
     * Ledger: the GeoJSON reader accepts what its writer rejects. Fixing
     * P0-1.5 makes one of the two sides change and this test fail.
     */
    public function testGeoJsonReaderAndWriterAreAsymmetricToday(): void
    {
        $hint = 'P0-1.5 changed reader or writer validation: the two now disagree differently (or agree), '
            . 'so update this test and temp/Improvements.md.';

        $line = (new GeoJSONReader())->readString('{"type":"LineString","coordinates":[[1,2]]}');
        $ring = (new GeoJSONReader())->readString('{"type":"Polygon","coordinates":[[[0,0],[1,0],[1,1]]]}');

        $cases = [
            'one-point LineString' => [$line, 'needs at least two positions'],
            'three-position ring' => [$ring, 'needs at least four positions'],
        ];
        foreach ($cases as $name => [$document, $expected]) {
            try {
                (new GeoJSONWriter())->writeString($document);
                $this->fail($hint . ' (' . $name . ' is now writable)');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($expected, $exception->getMessage(), $hint);
            }
        }
    }

    /**
     * Ledger: the writer emits core-namespace children inside gx time
     * primitives (P0-2.2), which its own reader rejects. Fixing the reader to
     * accept them makes this test fail with the hint.
     */
    public function testGxTimeStampWrittenByTheLibraryCannotBeReReadToday(): void
    {
        $document = (new KMLReader())->readString(
            '<kml xmlns="http://www.opengis.net/kml/2.2"><Placemark><Point><coordinates>1,2</coordinates></Point></Placemark></kml>'
        );
        $placemark = $document->getKml()->getFeatures()[0];
        $this->assertInstanceOf(\GeoData\Model\Kml\Placemark::class, $placemark);
        $placemark->setTimePrimitive(new TimeStamp(new KmlTime('2026-01-02T03:04:05Z'), TimeStamp::NS_GX));

        $written = (new KMLWriter())->writeString($document);
        $this->assertStringContainsString('<gx:TimeStamp>', $written);

        try {
            (new KMLReader())->readString($written);
            $this->fail('P0-2.2 fixed: gx time primitives re-read, so assert the round-trip instead of the failure.');
        } catch (ParseException $exception) {
            $this->assertStringContainsString('when', $exception->getMessage());
        }
    }

    private static function fixture(string $name): string
    {
        $contents = file_get_contents(self::FIXTURES . '/' . $name);
        self::assertIsString($contents, 'the shared fixture "documents/' . $name . '" must exist');

        return $contents;
    }

    /**
     * Feature class and child counts of every container, as plain arrays.
     *
     * @return array<string, mixed>
     */
    private static function kmlFeatureCounts(Document $document): array
    {
        $counts = [];
        foreach ($document->getKml()->getFeatures() as $feature) {
            $counts[get_class($feature)] = self::countKml($feature);
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private static function countKml(\GeoData\Model\Kml\AbstractObject $feature): array
    {
        if (!$feature instanceof \GeoData\Model\Kml\AbstractContainer) {
            return ['leaf' => 1];
        }

        $counts = ['self' => 1];
        foreach ($feature->getFeatures() as $child) {
            $counts[get_class($child)] = 1;
        }

        return $counts;
    }
}
