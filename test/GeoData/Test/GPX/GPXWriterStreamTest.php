<?php

namespace Tests\GeoData\GPX;

use GeoData\Exception\GeoDataException;
use GeoData\GPX\GPXReader;
use GeoData\GPX\GPXWriter;
use GeoData\Model\Copyright;
use GeoData\Model\Document;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\RoutePoint;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;
use GeoData\Model\Geometry\Position;
use GeoData\Model\Link;
use GeoData\Model\Metadata;
use GeoData\Model\Person;
use PHPUnit\Framework\TestCase;

final class GPXWriterStreamTest extends TestCase
{
    private const GARMIN = 'http://www.garmin.com/xmlschemas/TrackPointExtension/v1';

    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->paths = [];
    }

    public function testIncrementalOutputMatchesDocumentOutput(): void
    {
        $document = $this->sampleDocument();
        $documentOutput = (new GPXWriter())->writeString($document);

        $writer = new GPXWriter();
        $writer->startString($document->getCreator());
        $this->writeIncrementally($writer, $document);

        $this->assertSame($documentOutput, $writer->end());
    }

    public function testAppliesReaderEventsAndRoundTrips(): void
    {
        $source = $this->tempFile('source');
        file_put_contents($source, (new GPXWriter())->writeString($this->sampleDocument()));
        $target = $this->tempFile('target');

        $writer = new GPXWriter();
        $writer->start($target, 'GeoData tests');
        foreach ((new GPXReader())->stream($source) as $event) {
            $writer->apply($event);
        }
        $this->assertNull($writer->end());

        $document = (new GPXReader())->readFile($target);
        $this->assertSame('GeoData tests', $document->getCreator());
        $this->assertSame('Sample', $document->getMetadata()?->getName());
        $this->assertCount(1, $document->getWaypoints());
        $this->assertCount(2, $document->getRoutes()[0]->getPoints());
        $this->assertCount(2, $document->getTracks()[0]->getSegments());
        $this->assertCount(2, $document->getTracks()[0]->getSegments()[0]->getPoints());
        $this->assertSame(
            self::GARMIN,
            $document->getTracks()[0]->getSegments()[0]->getPoints()[0]->getExtensions()->first()?->getNamespace()
        );
        $this->assertSame(
            'urn:example',
            $document->getExtensions()->first()?->getNamespace()
        );
        $this->assertSame(
            'root',
            $document->getExtensions()->first()?->getText()
        );
    }

    public function testStreamCopyMatchesDocumentWriterOutput(): void
    {
        $source = $this->tempFile('source');
        file_put_contents($source, (new GPXWriter())->writeString($this->sampleDocument()));

        $writer = new GPXWriter();
        $writer->startString('GeoData tests');
        foreach ((new GPXReader())->stream($source) as $event) {
            $writer->apply($event);
        }

        $this->assertXmlStringEqualsXmlString(
            (string) file_get_contents($source),
            (string) $writer->end()
        );
    }

    public function testRejectsPointOutsideOpenSegment(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');
        $writer->startTrack(new Track());

        $this->expectException(\LogicException::class);
        $writer->writeTrackPoint($this->trackPoint(1.0, 2.0, 1.0));
    }

    public function testRejectsOutOfSchemaOrderContent(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');
        $writer->startTrack(new Track());
        $writer->endTrack();

        $this->expectException(\LogicException::class);
        $writer->writeWaypoint($this->waypoint(1.0, 2.0, 'late'));
    }

    public function testRejectsEndingWithUnclosedElements(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');
        $writer->startTrack(new Track());
        $writer->startSegment();

        $this->expectException(\LogicException::class);
        $writer->end();
    }

    public function testRejectsUnknownStreamEvent(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');

        $this->expectException(GeoDataException::class);
        $writer->apply(['event' => 'bogus', 'value' => null]);
    }

    public function testRejectsWrongStreamEventValueType(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');

        $this->expectException(GeoDataException::class);
        $writer->apply(['event' => GPXReader::WAYPOINT, 'value' => new Track()]);
    }

    public function testRejectsSecondDocumentUntilEnded(): void
    {
        $writer = new GPXWriter();
        $writer->startString('x');

        $this->expectException(\LogicException::class);
        $writer->startString('y');
    }

    public function testRejectsOperationsWithoutOpenDocument(): void
    {
        $this->expectException(\LogicException::class);
        (new GPXWriter())->writeWaypoint($this->waypoint(1.0, 2.0, 'x'));
    }

    public function testRejectsApplyWithoutOpenDocument(): void
    {
        $this->expectException(\LogicException::class);
        (new GPXWriter())->apply(['event' => GPXReader::WAYPOINT, 'value' => $this->waypoint(1.0, 2.0, 'x')]);
    }

    private function writeIncrementally(GPXWriter $writer, Document $document): void
    {
        $metadata = $document->getMetadata();
        if ($metadata !== null) {
            $writer->writeMetadata($metadata);
        }
        foreach ($document->getWaypoints() as $waypoint) {
            $writer->writeWaypoint($waypoint);
        }
        foreach ($document->getRoutes() as $route) {
            $writer->startRoute($route);
            foreach ($route->getPoints() as $point) {
                $writer->writeRoutePoint($point);
            }
            $writer->endRoute();
        }
        foreach ($document->getTracks() as $track) {
            $writer->startTrack($track);
            foreach ($track->getSegments() as $segment) {
                $writer->startSegment();
                foreach ($segment->getPoints() as $point) {
                    $writer->writeTrackPoint($point);
                }
                $writer->endSegment($segment);
            }
            $writer->endTrack();
        }
        $writer->writeExtensions($document->getExtensions());
    }

    private function tempFile(string $label): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'geodata-stream-' . $label . '-');
        $this->paths[] = $path;

        return $path;
    }

    private function sampleDocument(): Document
    {
        $document = new Document();
        $document->setCreator('GeoData tests');
        $document->setVersion('1.1');

        $metadata = new Metadata();
        $metadata->setName('Sample');
        $metadata->setDescription('Streamed');
        $metadata->setAuthor(new Person('Jane Doe', 'jane', 'example.com'));
        $metadata->setCopyright(new Copyright('Hellworx', '2026'));
        $metadata->addLink(new Link('https://example.com', 'Example'));
        $metadata->setKeywords('test, gpx');
        $metadata->setTime(new \DateTimeImmutable('2026-01-02T03:04:05Z'));
        $document->setMetadata($metadata);

        $document->addWaypoint($this->waypoint(1.0, 2.0, 'Waypoint'));

        $route = new Route();
        $route->setName('Route');
        $route->setNumber(3);
        $route->setType('exercise');
        $route->addPoint(new RoutePoint(new Position(1.0, 2.0)));
        $route->addPoint(new RoutePoint(new Position(1.5, 2.5)));
        $document->addRoute($route);

        $track = new Track();
        $track->setName('Track');
        $track->setDescription('Streamed track');
        $track->addSegment(new TrackSegment([
            $this->trackPoint(1.0, 2.0, 10.0),
            $this->trackPoint(1.5, 2.5, 12.0),
        ]));
        $track->addSegment(new TrackSegment([$this->trackPoint(2.0, 3.0, 14.0)]));
        $document->addTrack($track);

        $note = new XmlElement('urn:example', 'note');
        $note->addChild('root');
        $document->getExtensions()->add($note);

        return $document;
    }

    private function waypoint(float $longitude, float $latitude, ?string $name): Waypoint
    {
        $waypoint = new Waypoint(new Position($longitude, $latitude, 100.0));
        $waypoint->setName($name);
        $waypoint->setFix('3d');

        return $waypoint;
    }

    private function trackPoint(float $longitude, float $latitude, float $altitude): TrackPoint
    {
        $point = new TrackPoint(new Position($longitude, $latitude, $altitude));
        $point->setTime(new \DateTimeImmutable('2026-01-02T03:04:05Z'));

        $heartRate = new XmlElement(self::GARMIN, 'hr');
        $heartRate->addChild('120');
        $wrapper = new XmlElement(self::GARMIN, 'TrackPointExtension');
        $wrapper->addChild($heartRate);
        $point->getExtensions()->add($wrapper);

        return $point;
    }
}
