<?php

namespace GeoData\GPX;

use GeoData\Model\Bounds;
use GeoData\Model\Copyright;
use GeoData\Model\Document;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\GPS\Path;
use GeoData\Model\GPS\Point;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;
use GeoData\Model\Link;
use GeoData\Model\Metadata;
use GeoData\Model\Person;
use GeoData\WriterInterface;

/**
 * XMLWriter based GPX 1.1 writer in schema order.
 */
final class Writer implements WriterInterface
{
    private const NS = 'http://www.topografix.com/GPX/1/1';

    private const KNOWN_PREFIXES = [
        'http://www.garmin.com/xmlschemas/TrackPointExtension/v1' => 'gpxtpx',
        'http://www.garmin.com/xmlschemas/TrackPointExtension/v2' => 'gpxtpx',
        'http://www.garmin.com/xmlschemas/GpxExtensions/v3' => 'gpxx',
        'http://www.garmin.com/xmlschemas/WaypointExtension/v1' => 'wptx1',
        'http://www.topografix.com/GPX/gpx_style/0/2' => 'gpx_style',
        'http://www.topografix.com/GPX/gpx_overlay/0/4' => 'gpx_overlay',
        'http://www.topografix.com/GPX/gpx_modified/0/1' => 'gpx_modified',
        'http://www.w3.org/2001/XMLSchema-instance' => 'xsi',
    ];

    /** @var array<string, string> */
    private array $prefixes = [];
    private int $prefixCounter = 0;

    public function writeFile(Document $document, string $path): void
    {
        $writer = new \XMLWriter();
        if (!@$writer->openURI($path)) {
            throw new \RuntimeException(sprintf('Unable to write GPX file "%s".', $path));
        }
        $this->writeDocument($writer, $document);
        $writer->flush();
    }

    public function writeString(Document $document): string
    {
        $writer = new \XMLWriter();
        $writer->openMemory();
        $this->writeDocument($writer, $document);
        return $writer->outputMemory();
    }

    private function writeDocument(\XMLWriter $writer, Document $document): void
    {
        $this->prefixes = self::KNOWN_PREFIXES;
        $this->prefixCounter = 0;

        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $writer->startDocument('1.0', 'UTF-8');

        $version = $this->defaultString($document->getVersion(), '1.1');
        if ($version !== '1.1') {
            throw new \InvalidArgumentException('Only GPX version 1.1 can be written.');
        }
        $creator = $this->defaultString($document->getCreator(), 'GeoData');
        $this->assertValidString($creator, 'creator');

        $writer->startElement('gpx');
        $writer->writeAttribute('version', $version);
        $writer->writeAttribute('creator', $creator);
        $writer->writeAttribute('xmlns', self::NS);

        if ($document->getMetadata() !== null) {
            $this->writeMetadata($writer, $document->getMetadata());
        }
        foreach ($document->getWaypoints() as $waypoint) {
            $this->writePoint($writer, 'wpt', $waypoint);
        }
        foreach ($document->getRoutes() as $route) {
            $this->writeRoute($writer, $route);
        }
        foreach ($document->getTracks() as $track) {
            $this->writeTrack($writer, $track);
        }
        $this->writeExtensions($writer, $document->getExtensions());

        $writer->endElement();
        $writer->endDocument();
    }

    private function writeMetadata(\XMLWriter $writer, Metadata $metadata): void
    {
        $writer->startElement('metadata');
        $this->writeText($writer, 'name', $metadata->getName());
        $this->writeText($writer, 'desc', $metadata->getDescription());
        if ($metadata->getAuthor() !== null) {
            $this->writePerson($writer, $metadata->getAuthor());
        }
        if ($metadata->getCopyright() !== null) {
            $this->writeCopyright($writer, $metadata->getCopyright());
        }
        foreach ($metadata->getLinks() as $link) {
            $this->writeLink($writer, $link);
        }
        $this->writeTime($writer, 'time', $metadata->getTime(), $metadata->getTimeString());
        $this->writeText($writer, 'keywords', $metadata->getKeywords());
        if ($metadata->getBounds() !== null) {
            $this->writeBounds($writer, $metadata->getBounds());
        }
        $this->writeExtensions($writer, $metadata->getExtensions());
        $writer->endElement();
    }

    private function writePerson(\XMLWriter $writer, Person $person): void
    {
        $writer->startElement('author');
        $this->writeText($writer, 'name', $person->getName());
        if ($person->getEmailId() !== null && $person->getEmailDomain() !== null) {
            $this->assertValidString($person->getEmailId(), 'author email id');
            $this->assertValidString($person->getEmailDomain(), 'author email domain');
            $writer->startElement('email');
            $writer->writeAttribute('id', $person->getEmailId());
            $writer->writeAttribute('domain', $person->getEmailDomain());
            $writer->endElement();
        }
        if (count($person->getLinks()) > 1) {
            throw new \InvalidArgumentException('A GPX author may have only one link.');
        }
        foreach ($person->getLinks() as $link) {
            $this->writeLink($writer, $link);
        }
        $writer->endElement();
    }

    private function writeCopyright(\XMLWriter $writer, Copyright $copyright): void
    {
        $writer->startElement('copyright');
        $this->assertValidString($copyright->getAuthor(), 'copyright author');
        $writer->writeAttribute('author', $copyright->getAuthor());
        $this->writeText($writer, 'year', $copyright->getYear());
        $this->writeText($writer, 'license', $copyright->getLicense());
        $writer->endElement();
    }

    private function writeLink(\XMLWriter $writer, Link $link): void
    {
        $writer->startElement('link');
        $this->assertValidString($link->getHref(), 'link href');
        $writer->writeAttribute('href', $link->getHref());
        $this->writeText($writer, 'text', $link->getText());
        $this->writeText($writer, 'type', $link->getType());
        $writer->endElement();
    }

    private function writeBounds(\XMLWriter $writer, Bounds $bounds): void
    {
        $writer->startElement('bounds');
        $this->assertGpxLongitude($bounds->getMinLongitude());
        $this->assertGpxLongitude($bounds->getMaxLongitude());
        $writer->writeAttribute('minlat', $this->number($bounds->getMinLatitude()));
        $writer->writeAttribute('minlon', $this->number($bounds->getMinLongitude()));
        $writer->writeAttribute('maxlat', $this->number($bounds->getMaxLatitude()));
        $writer->writeAttribute('maxlon', $this->number($bounds->getMaxLongitude()));
        $writer->endElement();
    }

    private function writePoint(\XMLWriter $writer, string $element, Point $point): void
    {
        $position = $point->getPosition();
        $this->assertGpxLongitude($position->getLongitude());

        $writer->startElement($element);
        $writer->writeAttribute('lat', $this->number($position->getLatitude()));
        $writer->writeAttribute('lon', $this->number($position->getLongitude()));

        $altitude = $position->getAltitude();
        if ($altitude !== null) {
            $writer->writeElement('ele', $this->number($altitude));
        }
        $this->writeTime($writer, 'time', $point->getTime(), $point->getTimeString());
        $this->writeNumberElement($writer, 'magvar', $point->getMagneticVariation());
        $this->writeNumberElement($writer, 'geoidheight', $point->getGeoidHeight());
        $this->writeText($writer, 'name', $point->getName());
        $this->writeText($writer, 'cmt', $point->getComment());
        $this->writeText($writer, 'desc', $point->getDescription());
        $this->writeText($writer, 'src', $point->getSource());
        foreach ($point->getLinks() as $link) {
            $this->writeLink($writer, $link);
        }
        $this->writeText($writer, 'sym', $point->getSymbol());
        $this->writeText($writer, 'type', $point->getType());
        $this->writeText($writer, 'fix', $point->getFix());
        if ($point->getSatellites() !== null) {
            $writer->writeElement('sat', (string) $point->getSatellites());
        }
        $this->writeNumberElement($writer, 'hdop', $point->getHdop());
        $this->writeNumberElement($writer, 'vdop', $point->getVdop());
        $this->writeNumberElement($writer, 'pdop', $point->getPdop());
        $this->writeNumberElement($writer, 'ageofdgpsdata', $point->getAgeOfDgpsData());
        if ($point->getDgpsStationId() !== null) {
            $writer->writeElement('dgpsid', (string) $point->getDgpsStationId());
        }
        $this->writeExtensions($writer, $point->getExtensions());

        $writer->endElement();
    }

    private function writeRoute(\XMLWriter $writer, Route $route): void
    {
        $writer->startElement('rte');
        $this->writePathFields($writer, $route);
        foreach ($route->getPoints() as $point) {
            $this->writePoint($writer, 'rtept', $point);
        }
        $writer->endElement();
    }

    private function writeTrack(\XMLWriter $writer, Track $track): void
    {
        $writer->startElement('trk');
        $this->writePathFields($writer, $track);
        foreach ($track->getSegments() as $segment) {
            $this->writeTrackSegment($writer, $segment);
        }
        $writer->endElement();
    }

    private function writeTrackSegment(\XMLWriter $writer, TrackSegment $segment): void
    {
        $writer->startElement('trkseg');
        foreach ($segment->getPoints() as $point) {
            $this->writePoint($writer, 'trkpt', $point);
        }
        $this->writeExtensions($writer, $segment->getExtensions());
        $writer->endElement();
    }

    private function writePathFields(\XMLWriter $writer, Path $path): void
    {
        $this->writeText($writer, 'name', $path->getName());
        $this->writeText($writer, 'cmt', $path->getComment());
        $this->writeText($writer, 'desc', $path->getDescription());
        $this->writeText($writer, 'src', $path->getSource());
        foreach ($path->getLinks() as $link) {
            $this->writeLink($writer, $link);
        }
        if ($path->getNumber() !== null) {
            $writer->writeElement('number', (string) $path->getNumber());
        }
        $this->writeText($writer, 'type', $path->getType());
        $this->writeExtensions($writer, $path->getExtensions());
    }

    private function writeExtensions(\XMLWriter $writer, ExtensionBag $extensions): void
    {
        if ($extensions->isEmpty()) {
            return;
        }

        // Indentation would inject whitespace into mixed-content extension
        // subtrees and corrupt their semantic round-trip.
        $writer->setIndent(false);
        $writer->startElement('extensions');
        foreach ($extensions->all() as $element) {
            $declared = ['' => self::NS];
            $this->writeXmlElement($writer, $element, $declared);
        }
        $writer->endElement();
        $writer->setIndent(true);
    }

    /**
     * @param array<string, string> $declared prefix to namespace URI in scope
     */
    private function writeXmlElement(\XMLWriter $writer, XmlElement $element, array &$declared): void
    {
        $namespace = $element->getNamespace();
        $prefix = $element->getPrefix();

        if ($namespace === '') {
            $prefix = '';
        } else {
            $prefix = $prefix ?? $this->prefixFor($namespace);
        }

        $name = $prefix === '' ? $element->getLocalName() : $prefix . ':' . $element->getLocalName();
        $writer->startElement($name);

        if (($declared[$prefix] ?? null) !== $namespace) {
            $writer->writeAttribute($prefix === '' ? 'xmlns' : 'xmlns:' . $prefix, $namespace);
            $declared[$prefix] = $namespace;
        }

        foreach ($element->getNamespaces() as $declaredPrefix => $declaredNamespace) {
            if (($declared[$declaredPrefix] ?? null) === $declaredNamespace) {
                continue;
            }
            $writer->writeAttribute(
                $declaredPrefix === '' ? 'xmlns' : 'xmlns:' . $declaredPrefix,
                $declaredNamespace
            );
            $declared[$declaredPrefix] = $declaredNamespace;
        }

        foreach ($element->getAttributes() as $attribute) {
            $this->assertValidString($attribute->getValue(), 'extension attribute');
            $attributeNamespace = $attribute->getNamespace();
            if ($attributeNamespace === null) {
                $writer->writeAttribute($attribute->getLocalName(), $attribute->getValue());
                continue;
            }

            $attributePrefix = $attribute->getPrefix();
            if ($attributePrefix === null || $attributePrefix === '') {
                $attributePrefix = $this->prefixFor($attributeNamespace);
            }
            if (($declared[$attributePrefix] ?? null) !== $attributeNamespace) {
                $writer->writeAttribute('xmlns:' . $attributePrefix, $attributeNamespace);
                $declared[$attributePrefix] = $attributeNamespace;
            }
            $writer->writeAttribute($attributePrefix . ':' . $attribute->getLocalName(), $attribute->getValue());
        }

        foreach ($element->getChildren() as $child) {
            if ($child instanceof XmlElement) {
                $childScope = $declared;
                $this->writeXmlElement($writer, $child, $childScope);
            } else {
                $this->assertValidString($child, 'extension text');
                $writer->text($child);
            }
        }

        $writer->endElement();
    }

    private function prefixFor(string $namespace): string
    {
        if (!isset($this->prefixes[$namespace])) {
            $this->prefixCounter++;
            $this->prefixes[$namespace] = 'ns' . $this->prefixCounter;
        }
        return $this->prefixes[$namespace];
    }

    private function writeText(\XMLWriter $writer, string $element, ?string $value): void
    {
        if ($value === null) {
            return;
        }
        $this->assertValidString($value, $element);
        $writer->writeElement($element, $value);
    }

    private function assertValidString(?string $value, string $field): void
    {
        if ($value === null) {
            return;
        }
        if (preg_match('//u', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('GPX field "%s" must be valid UTF-8.', $field));
        }
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            throw new \InvalidArgumentException(sprintf('GPX field "%s" contains invalid XML characters.', $field));
        }
    }

    private function assertGpxLongitude(float $longitude): void
    {
        if ($longitude <= -180.0 || $longitude >= 180.0) {
            throw new \InvalidArgumentException('GPX longitudes must be greater than -180 and less than 180 degrees.');
        }
    }

    private function writeTime(
        \XMLWriter $writer,
        string $element,
        ?\DateTimeImmutable $time,
        ?string $original = null
    ): void {
        if ($time === null) {
            return;
        }
        $value = $original ?? $this->formatTime($time);
        $this->assertValidString($value, $element);
        $writer->writeElement($element, $value);
    }

    private function writeNumberElement(\XMLWriter $writer, string $element, ?float $value): void
    {
        if ($value === null) {
            return;
        }
        $writer->writeElement($element, $this->number($value));
    }

    private function formatTime(\DateTimeImmutable $time): string
    {
        $utc = $time->setTimezone(new \DateTimeZone('UTC'));
        $microseconds = (int) $utc->format('u');
        if ($microseconds === 0) {
            return $utc->format('Y-m-d\TH:i:s\Z');
        }

        $fraction = rtrim($utc->format('u'), '0');
        return $utc->format('Y-m-d\TH:i:s') . '.' . $fraction . 'Z';
    }

    private function number(float $value): string
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException('GPX numeric values must be finite.');
        }
        if ($value === 0.0) {
            return '0';
        }

        // json_encode emits the shortest decimal that round-trips to the same
        // float, without the binary artefacts of a fixed precision sprintf.
        $encoded = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
        if (is_string($encoded) && preg_match('/[eE]/', $encoded) !== 1) {
            return $encoded;
        }

        $decimals = 15;
        if (is_string($encoded) && preg_match('/^-?\d+(?:\.(\d+))?[eE]([+-]?\d+)$/', $encoded, $matches) === 1) {
            $fractionDigits = strlen($matches[1]);
            $decimals = max(0, -((int) $matches[2]) + $fractionDigits);
            $decimals = min($decimals, 324);
        }
        $formatted = rtrim(rtrim(sprintf('%.' . $decimals . 'F', $value), '0'), '.');
        if ($formatted === '-0' || $formatted === '') {
            return '0';
        }
        return $formatted;
    }

    private function defaultString(?string $value, string $default): string
    {
        $value = trim((string) $value);
        return $value === '' ? $default : $value;
    }
}
