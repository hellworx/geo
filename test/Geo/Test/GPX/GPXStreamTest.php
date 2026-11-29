<?php

namespace Tests\Geo\GPX;

use Geo\Exception\ParseException;
use Geo\GPX\GPXReader;
use Geo\Model\Document;
use Geo\Model\GPS\Route;
use Geo\Model\GPS\Track;
use Geo\Model\GPS\TrackPoint;
use Geo\Model\Metadata;
use PHPUnit\Framework\TestCase;

final class GPXStreamTest extends TestCase
{
    public function testStreamOrderAndValues(): void
    {
        $path = $this->writeFixture($this->fixture());

        try {
            $events = iterator_to_array((new GPXReader())->stream($path), false);
        } finally {
            unlink($path);
        }

        $names = array_map(static fn (array $event): string => $event['event'], $events);

        $this->assertSame([
            GPXReader::DOCUMENT_START,
            GPXReader::METADATA,
            GPXReader::WAYPOINT,
            GPXReader::ROUTE_START,
            GPXReader::ROUTE_POINT,
            GPXReader::ROUTE_POINT,
            GPXReader::ROUTE_END,
            GPXReader::TRACK_START,
            GPXReader::TRACK_SEGMENT_START,
            GPXReader::TRACK_POINT,
            GPXReader::TRACK_SEGMENT_END,
            GPXReader::TRACK_SEGMENT_START,
            GPXReader::TRACK_POINT,
            GPXReader::TRACK_POINT,
            GPXReader::TRACK_SEGMENT_END,
            GPXReader::TRACK_END,
            GPXReader::DOCUMENT_END,
        ], $names);

        $this->assertInstanceOf(Document::class, $events[0]['value']);
        $this->assertSame('stream-test', $events[0]['value']->getCreator());
        $this->assertInstanceOf(Metadata::class, $events[1]['value']);
        $this->assertSame('Stream', $events[1]['value']->getName());
        $this->assertInstanceOf(Route::class, $events[3]['value']);
        $this->assertSame('Route', $events[3]['value']->getName());
        $this->assertInstanceOf(Track::class, $events[7]['value']);
        $this->assertSame('Track', $events[7]['value']->getName());

        $points = array_values(array_filter(
            $events,
            static fn (array $event): bool => $event['event'] === GPXReader::TRACK_POINT
        ));
        $this->assertCount(3, $points);
        $first = $points[0]['value'];
        $this->assertInstanceOf(TrackPoint::class, $first);
        $this->assertSame(1.0, $first->getPosition()->getLongitude());
        $this->assertSame(101.0, $first->getPosition()->getAltitude());
        $this->assertSame('2026-01-01T10:00:00', $first->getTime()?->format('Y-m-d\TH:i:s'));

        $last = $points[2]['value'];
        $this->assertSame(4.0, $last->getPosition()->getLongitude());

        $document = $events[count($events) - 1]['value'];
        $this->assertInstanceOf(Document::class, $document);
        $this->assertSame('Stream', $document->getMetadata()?->getName());
    }

    public function testStreamRejectsMissingFile(): void
    {
        $this->expectException(ParseException::class);
        iterator_to_array((new GPXReader())->stream('/nonexistent/file.gpx'));
    }

    public function testTruncatedStreamDoesNotEmitCompletionEvents(): void
    {
        $path = $this->writeFixture(
            '<gpx version="1.1" creator="x" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<trk><trkseg><trkpt lat="1" lon="2"/>'
        );

        $names = [];
        try {
            foreach ((new GPXReader())->stream($path) as $event) {
                $names[] = $event['event'];
            }
            $this->fail('Truncated stream should throw.');
        } catch (ParseException) {
            $this->assertNotContains(GPXReader::TRACK_SEGMENT_END, $names);
            $this->assertNotContains(GPXReader::TRACK_END, $names);
            $this->assertNotContains(GPXReader::DOCUMENT_END, $names);
        } finally {
            unlink($path);
        }
    }

    public function testStreamRejectsWrongRootNamespace(): void
    {
        $path = $this->writeFixture(
            '<gpx version="1.1" creator="x" xmlns="urn:not-gpx"><trk><trkseg><trkpt lat="1" lon="2"/></trkseg></trk></gpx>'
        );

        try {
            $this->expectException(ParseException::class);
            iterator_to_array((new GPXReader())->stream($path));
        } finally {
            unlink($path);
        }
    }

    public function testStreamRejectsDoctype(): void
    {
        $path = $this->writeFixture(
            '<!DOCTYPE gpx><gpx version="1.1" creator="x" xmlns="http://www.topografix.com/GPX/1/1"/>'
        );

        try {
            $this->expectException(ParseException::class);
            iterator_to_array((new GPXReader())->stream($path));
        } finally {
            unlink($path);
        }
    }

    public function testStreamPointCountMatchesFullLoad(): void
    {
        $path = $this->writeFixture($this->fixture());

        try {
            $reader = new GPXReader();
            $full = $reader->readFile($path);

            $count = 0;
            foreach ($reader->stream($path) as $event) {
                if ($event['event'] === GPXReader::TRACK_POINT) {
                    $count++;
                }
            }

            $expected = 0;
            foreach ($full->getFeatures() as $feature) {
                if ($feature instanceof Track) {
                    foreach ($feature->getSegments() as $segment) {
                        $expected += count($segment->getPoints());
                    }
                }
            }

            $this->assertSame($expected, $count);
        } finally {
            unlink($path);
        }
    }

    private function writeFixture(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geo-stream-');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        return $path;
    }

    private function fixture(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gpx version="1.1" creator="stream-test" xmlns="http://www.topografix.com/GPX/1/1">
  <metadata><name>Stream</name></metadata>
  <wpt lat="50.0" lon="19.0"><ele>10.0</ele></wpt>
  <rte>
    <name>Route</name>
    <rtept lat="50.1" lon="19.1"/>
    <rtept lat="50.2" lon="19.2"/>
  </rte>
  <trk>
    <name>Track</name>
    <trkseg>
      <trkpt lat="50.0" lon="1.0"><ele>101.0</ele><time>2026-01-01T10:00:00Z</time></trkpt>
    </trkseg>
    <trkseg>
      <trkpt lat="50.0" lon="3.0"/>
      <trkpt lat="50.0" lon="4.0"/>
    </trkseg>
  </trk>
</gpx>
XML;
    }
}
