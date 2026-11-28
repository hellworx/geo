<?php

namespace Tests\GeoData\GPX;

use GeoData\Exception\ParseException;
use GeoData\GPX\Reader;
use GeoData\GPX\StreamEvent;
use GeoData\Model\Document;
use GeoData\Model\Geometry\Position;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\Metadata;
use PHPUnit\Framework\TestCase;

class GPXStreamTest extends TestCase
{
    public function testStreamEventOrderAndValues(): void
    {
        $path = $this->writeFixture($this->fixture());

        try {
            $events = iterator_to_array((new Reader())->stream($path), false);
        } finally {
            unlink($path);
        }

        $names = array_map(static fn (StreamEvent $event): string => $event->getName(), $events);

        $this->assertSame([
            StreamEvent::DOCUMENT_START,
            StreamEvent::METADATA,
            StreamEvent::WAYPOINT,
            StreamEvent::ROUTE_START,
            StreamEvent::ROUTE_POINT,
            StreamEvent::ROUTE_POINT,
            StreamEvent::ROUTE_END,
            StreamEvent::TRACK_START,
            StreamEvent::TRACK_SEGMENT_START,
            StreamEvent::TRACK_POINT,
            StreamEvent::TRACK_SEGMENT_END,
            StreamEvent::TRACK_SEGMENT_START,
            StreamEvent::TRACK_POINT,
            StreamEvent::TRACK_POINT,
            StreamEvent::TRACK_SEGMENT_END,
            StreamEvent::TRACK_END,
            StreamEvent::DOCUMENT_END,
        ], $names);

        $this->assertInstanceOf(Document::class, $events[0]->getValue());
        $this->assertSame('stream-test', $events[0]->getValue()->getCreator());
        $this->assertInstanceOf(Metadata::class, $events[1]->getValue());
        $this->assertSame('Stream', $events[1]->getValue()->getName());
        $this->assertInstanceOf(Route::class, $events[3]->getValue());
        $this->assertSame('Route', $events[3]->getValue()->getName());
        $this->assertInstanceOf(Track::class, $events[7]->getValue());
        $this->assertSame('Track', $events[7]->getValue()->getName());

        $points = array_values(array_filter(
            $events,
            static fn (StreamEvent $event): bool => $event->getName() === StreamEvent::TRACK_POINT
        ));
        $this->assertCount(3, $points);
        $first = $points[0]->getValue();
        $this->assertInstanceOf(TrackPoint::class, $first);
        $this->assertSame(1.0, $first->getPosition()->getLongitude());
        $this->assertSame(101.0, $first->getPosition()->getAltitude());
        $this->assertSame('2026-01-01T10:00:00Z', $first->getTime()?->format('Y-m-d\TH:i:s\Z'));

        $last = $points[2]->getValue();
        $this->assertSame(4.0, $last->getPosition()->getLongitude());

        $document = $events[count($events) - 1]->getValue();
        $this->assertInstanceOf(Document::class, $document);
        $this->assertSame('Stream', $document->getMetadata()?->getName());
    }

    public function testStreamRejectsMissingFile(): void
    {
        $this->expectException(ParseException::class);
        iterator_to_array((new Reader())->stream('/nonexistent/file.gpx'));
    }

    public function testTruncatedStreamDoesNotEmitCompletionEvents(): void
    {
        $path = $this->writeFixture(
            '<gpx version="1.1" creator="x" xmlns="http://www.topografix.com/GPX/1/1">'
            . '<trk><trkseg><trkpt lat="1" lon="2"/>'
        );

        $names = [];
        try {
            foreach ((new Reader())->stream($path) as $event) {
                $names[] = $event->getName();
            }
            $this->fail('Truncated stream should throw.');
        } catch (ParseException $exception) {
            $this->assertNotContains(StreamEvent::TRACK_SEGMENT_END, $names);
            $this->assertNotContains(StreamEvent::TRACK_END, $names);
            $this->assertNotContains(StreamEvent::DOCUMENT_END, $names);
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
            iterator_to_array((new Reader())->stream($path));
        } finally {
            unlink($path);
        }
    }

    public function testStreamPointCountMatchesFullLoad(): void
    {
        $path = $this->writeFixture($this->fixture());

        try {
            $reader = new Reader();
            $full = $reader->readFile($path);

            $count = 0;
            foreach ($reader->stream($path) as $event) {
                if ($event->getName() === StreamEvent::TRACK_POINT) {
                    $count++;
                }
            }

            $expected = 0;
            foreach ($full->getTracks() as $track) {
                foreach ($track->getSegments() as $segment) {
                    $expected += count($segment->getPoints());
                }
            }

            $this->assertSame($expected, $count);
        } finally {
            unlink($path);
        }
    }

    private function writeFixture(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'geodata-stream-');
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
