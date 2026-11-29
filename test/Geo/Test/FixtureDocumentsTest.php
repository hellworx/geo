<?php

namespace Tests\Geo;

use Geo\GeoJSON\GeoJSONReader;
use Geo\GeoJSON\GeoJSONWriter;
use Geo\GPX\GPXReader;
use Geo\GPX\GPXWriter;
use Geo\KML\KMLReader;
use Geo\KML\KMLWriter;
use PHPUnit\Framework\TestCase;
use Tests\Geo\Support\XmlSchemas;

final class FixtureDocumentsTest extends TestCase
{
    private const DIRECTORY = __DIR__ . '/fixtures/documents/';

    public function testGpxFixtureReadsAndRoundTrips(): void
    {
        $document = (new GPXReader())->readFile(self::DIRECTORY . 'sample.gpx');

        $this->assertCount(3, $document->getFeatures());
        $this->assertSame([], XmlSchemas::errors((new GPXWriter())->writeString($document), XmlSchemas::gpx()));
    }

    public function testGeoJsonFixtureReadsAndRoundTrips(): void
    {
        $document = (new GeoJSONReader())->readFile(self::DIRECTORY . 'sample.geojson');

        $this->assertCount(6, $document->getFeatures());
        $roundTripped = (new GeoJSONReader())->readString((new GeoJSONWriter())->writeString($document));
        $this->assertCount(6, $roundTripped->getFeatures());
    }

    public function testKmlFixtureReadsAndRoundTrips(): void
    {
        $document = (new KMLReader())->readFile(self::DIRECTORY . 'sample.kml');

        $this->assertCount(1, $document->getFeatures());
        $this->assertSame([], XmlSchemas::errors((new KMLWriter())->writeString($document), XmlSchemas::kml()));
    }
}
