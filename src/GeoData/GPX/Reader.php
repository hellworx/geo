<?php

namespace GeoData\GPX;

use GeoData\Exception\ParseException;
use GeoData\Model\Bounds;
use GeoData\Model\Copyright;
use GeoData\Model\Document;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlAttribute;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\GPS\Point;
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
use GeoData\ReaderInterface;

/**
 * Streaming XMLReader based GPX 1.1 reader.
 *
 * Unknown namespaced extension markup is preserved as generic XmlElement trees.
 * Schema locations are never fetched and DTDs are rejected.
 */
final class Reader implements ReaderInterface
{
    private const NS = 'http://www.topografix.com/GPX/1/1';

    public function readFile(string $path): Document
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read GPX file "%s".', $path));
        }

        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->open($path, null, LIBXML_NONET)) {
                throw new ParseException(sprintf('Unable to open GPX file "%s".', $path));
            }
            $document = $this->parse($reader);
            $reader->close();
            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function readString(string $contents): Document
    {
        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->XML($contents, null, LIBXML_NONET)) {
                throw new ParseException('Unable to parse GPX document.');
            }
            $document = $this->parse($reader);
            $reader->close();
            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Bounded-memory GPX stream. Track and route points are emitted one at a
     * time and are not accumulated in the document graph.
     *
     * @return \Generator<int, StreamEvent>
     */
    public function stream(string $path): \Generator
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read GPX file "%s".', $path));
        }

        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->open($path, null, LIBXML_NONET)) {
                throw new ParseException(sprintf('Unable to open GPX file "%s".', $path));
            }

            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in GPX documents.');
                }
                if ($reader->nodeType === \XMLReader::ELEMENT) {
                    break;
                }
            }
            $document = $this->createDocument($reader);
            yield new StreamEvent(StreamEvent::DOCUMENT_START, $document);

            if (!$reader->isEmptyElement) {
                $rootDepth = $reader->depth;
                $closed = false;
                while ($reader->read()) {
                    if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                        throw new ParseException('DTDs are not allowed in GPX documents.');
                    }
                    if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $rootDepth) {
                        $closed = true;
                        break;
                    }
                    if ($reader->nodeType !== \XMLReader::ELEMENT) {
                        continue;
                    }
                    if (!$this->isCore($reader)) {
                        $this->skipElement($reader);
                        continue;
                    }

                    switch ($reader->localName) {
                        case 'metadata':
                            $metadata = $this->parseMetadata($reader);
                            $document->setMetadata($metadata);
                            yield new StreamEvent(StreamEvent::METADATA, $metadata);
                            break;
                        case 'wpt':
                            yield new StreamEvent(
                                StreamEvent::WAYPOINT,
                                $this->parsePoint($reader, static fn (Position $p): Waypoint => new Waypoint($p))
                            );
                            break;
                        case 'rte':
                            yield from $this->streamRoute($reader);
                            break;
                        case 'trk':
                            yield from $this->streamTrack($reader);
                            break;
                        case 'extensions':
                            $this->parseExtensions($reader, $document->getExtensions());
                            break;
                        default:
                            $this->skipElement($reader);
                            break;
                    }
                }

                if (!$closed) {
                    throw new ParseException('Unexpected end of GPX document.');
                }
            }

            $this->assertDocumentEnd($reader);
            yield new StreamEvent(StreamEvent::DOCUMENT_END, $document);
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @return \Generator<int, StreamEvent>
     */
    private function streamRoute(\XMLReader $reader): \Generator
    {
        $route = new Route();
        $started = false;
        $closed = $reader->isEmptyElement;

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    $closed = true;
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }

                switch ($reader->localName) {
                    case 'name':
                        $route->setName($this->text($reader));
                        break;
                    case 'cmt':
                        $route->setComment($this->text($reader));
                        break;
                    case 'desc':
                        $route->setDescription($this->text($reader));
                        break;
                    case 'src':
                        $route->setSource($this->text($reader));
                        break;
                    case 'link':
                        $route->addLink($this->parseLink($reader));
                        break;
                    case 'number':
                        $route->setNumber($this->nonNegativeInteger($this->text($reader), 'number'));
                        break;
                    case 'type':
                        $route->setType($this->text($reader));
                        break;
                    case 'extensions':
                        $this->parseExtensions($reader, $route->getExtensions());
                        break;
                    case 'rtept':
                        if (!$started) {
                            $started = true;
                            yield new StreamEvent(StreamEvent::ROUTE_START, $route);
                        }
                        yield new StreamEvent(
                            StreamEvent::ROUTE_POINT,
                            $this->parsePoint($reader, static fn (Position $p): RoutePoint => new RoutePoint($p))
                        );
                        break;
                    default:
                        $this->skipElement($reader);
                        break;
                }
            }
        }

        if (!$closed) {
            throw new ParseException('Unexpected end of GPX route.');
        }
        if (!$started) {
            yield new StreamEvent(StreamEvent::ROUTE_START, $route);
        }
        yield new StreamEvent(StreamEvent::ROUTE_END, $route);
    }

    /**
     * @return \Generator<int, StreamEvent>
     */
    private function streamTrack(\XMLReader $reader): \Generator
    {
        $track = new Track();
        $started = false;
        $closed = $reader->isEmptyElement;

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    $closed = true;
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }

                switch ($reader->localName) {
                    case 'name':
                        $track->setName($this->text($reader));
                        break;
                    case 'cmt':
                        $track->setComment($this->text($reader));
                        break;
                    case 'desc':
                        $track->setDescription($this->text($reader));
                        break;
                    case 'src':
                        $track->setSource($this->text($reader));
                        break;
                    case 'link':
                        $track->addLink($this->parseLink($reader));
                        break;
                    case 'number':
                        $track->setNumber($this->nonNegativeInteger($this->text($reader), 'number'));
                        break;
                    case 'type':
                        $track->setType($this->text($reader));
                        break;
                    case 'extensions':
                        $this->parseExtensions($reader, $track->getExtensions());
                        break;
                    case 'trkseg':
                        if (!$started) {
                            $started = true;
                            yield new StreamEvent(StreamEvent::TRACK_START, $track);
                        }
                        yield from $this->streamTrackSegment($reader);
                        break;
                    default:
                        $this->skipElement($reader);
                        break;
                }
            }
        }

        if (!$closed) {
            throw new ParseException('Unexpected end of GPX track.');
        }
        if (!$started) {
            yield new StreamEvent(StreamEvent::TRACK_START, $track);
        }
        yield new StreamEvent(StreamEvent::TRACK_END, $track);
    }

    /**
     * @return \Generator<int, StreamEvent>
     */
    private function streamTrackSegment(\XMLReader $reader): \Generator
    {
        $segment = new TrackSegment();
        $closed = $reader->isEmptyElement;
        yield new StreamEvent(StreamEvent::TRACK_SEGMENT_START, $segment);

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    $closed = true;
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }

                if ($reader->localName === 'trkpt') {
                    yield new StreamEvent(
                        StreamEvent::TRACK_POINT,
                        $this->parsePoint($reader, static fn (Position $p): TrackPoint => new TrackPoint($p))
                    );
                } elseif ($reader->localName === 'extensions') {
                    $this->parseExtensions($reader, $segment->getExtensions());
                } else {
                    $this->skipElement($reader);
                }
            }
        }

        if (!$closed) {
            throw new ParseException('Unexpected end of GPX track segment.');
        }
        yield new StreamEvent(StreamEvent::TRACK_SEGMENT_END, $segment);
    }

    private function createDocument(\XMLReader $reader): Document
    {
        if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'gpx') {
            throw new ParseException('A GPX document must have a <gpx> root element.');
        }
        if ($reader->namespaceURI !== self::NS) {
            throw new ParseException(sprintf('Unsupported GPX namespace "%s".', $reader->namespaceURI));
        }

        $version = $reader->getAttribute('version');
        if ($version !== '1.1') {
            throw new ParseException('A GPX document must declare version="1.1".');
        }
        $creator = $reader->getAttribute('creator');
        if ($creator === null || trim($creator) === '') {
            throw new ParseException('A GPX document requires a non-empty creator attribute.');
        }

        $document = new Document();
        $document->setVersion($version);
        $document->setCreator($creator);

        return $document;
    }

    private function isCore(\XMLReader $reader): bool
    {
        return $reader->namespaceURI === self::NS;
    }

    private function parse(\XMLReader $reader): Document
    {
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in GPX documents.');
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                break;
            }
        }

        $document = $this->createDocument($reader);

        if ($reader->isEmptyElement) {
            $this->assertDocumentEnd($reader);
            return $document;
        }

        $rootDepth = $reader->depth;
        $closed = false;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in GPX documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $rootDepth) {
                $closed = true;
                break;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if (!$this->isCore($reader)) {
                $this->skipElement($reader);
                continue;
            }

            switch ($reader->localName) {
                case 'metadata':
                    $document->setMetadata($this->parseMetadata($reader));
                    break;
                case 'wpt':
                    $document->addWaypoint($this->parsePoint($reader, static fn (Position $p): Waypoint => new Waypoint($p)));
                    break;
                case 'rte':
                    $document->addRoute($this->parseRoute($reader));
                    break;
                case 'trk':
                    $document->addTrack($this->parseTrack($reader));
                    break;
                case 'extensions':
                    $this->parseExtensions($reader, $document->getExtensions());
                    break;
                default:
                    $this->skipElement($reader);
                    break;
            }
        }

        if (!$closed) {
            throw new ParseException('Unexpected end of GPX document.');
        }
        $this->assertDocumentEnd($reader);

        return $document;
    }

    private function assertDocumentEnd(\XMLReader $reader): void
    {
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                throw new ParseException('Unexpected content after the GPX root element.');
            }
            if (
                ($reader->nodeType === \XMLReader::TEXT || $reader->nodeType === \XMLReader::CDATA)
                && trim($reader->value) !== ''
            ) {
                throw new ParseException('Unexpected text after the GPX root element.');
            }
        }

        $error = libxml_get_last_error();
        if ($error !== false && $error->level >= LIBXML_ERR_ERROR) {
            throw new ParseException('Malformed GPX document: ' . trim($error->message));
        }
    }

    private function parseMetadata(\XMLReader $reader): Metadata
    {
        $metadata = new Metadata();
        if ($reader->isEmptyElement) {
            return $metadata;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return $metadata;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if (!$this->isCore($reader)) {
                $this->skipElement($reader);
                continue;
            }

            switch ($reader->localName) {
                case 'name':
                    $metadata->setName($this->text($reader));
                    break;
                case 'desc':
                    $metadata->setDescription($this->text($reader));
                    break;
                case 'author':
                    $metadata->setAuthor($this->parsePerson($reader));
                    break;
                case 'copyright':
                    $metadata->setCopyright($this->parseCopyright($reader));
                    break;
                case 'link':
                    $metadata->addLink($this->parseLink($reader));
                    break;
                case 'time':
                    $rawTime = $this->text($reader);
                    $metadata->setTime($this->parseTime($rawTime));
                    $metadata->setTimeString(trim($rawTime) === '' ? null : trim($rawTime));
                    break;
                case 'keywords':
                    $metadata->setKeywords($this->text($reader));
                    break;
                case 'bounds':
                    $metadata->setBounds($this->parseBounds($reader));
                    break;
                case 'extensions':
                    $this->parseExtensions($reader, $metadata->getExtensions());
                    break;
                default:
                    $this->skipElement($reader);
                    break;
            }
        }

        throw new ParseException('Unexpected end of GPX metadata.');
    }

    private function parsePerson(\XMLReader $reader): Person
    {
        $name = null;
        $emailId = null;
        $emailDomain = null;
        $links = [];

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }
                if ($reader->localName === 'name') {
                    $name = $this->text($reader);
                } elseif ($reader->localName === 'email') {
                    $emailId = $reader->getAttribute('id');
                    $emailDomain = $reader->getAttribute('domain');
                    $this->skipElement($reader);
                } elseif ($reader->localName === 'link') {
                    $links[] = $this->parseLink($reader);
                } else {
                    $this->skipElement($reader);
                }
            }
        }

        if (count($links) > 1) {
            throw new ParseException('A GPX author may have only one link.');
        }
        $person = new Person($name, $emailId, $emailDomain);
        foreach ($links as $link) {
            $person->addLink($link);
        }

        return $person;
    }

    private function parseCopyright(\XMLReader $reader): Copyright
    {
        $author = $reader->getAttribute('author');
        if ($author === null) {
            throw new ParseException('GPX copyright requires an author attribute.');
        }

        $year = null;
        $license = null;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }
                if ($reader->localName === 'year') {
                    $year = $this->text($reader);
                } elseif ($reader->localName === 'license') {
                    $license = $this->text($reader);
                } else {
                    $this->skipElement($reader);
                }
            }
        }

        try {
            return new Copyright($author, $year, $license);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException('Invalid GPX copyright: ' . $exception->getMessage(), 0, $exception);
        }
    }

    private function parseLink(\XMLReader $reader): Link
    {
        $href = $reader->getAttribute('href');
        if ($href === null) {
            throw new ParseException('GPX link requires an href attribute.');
        }

        $text = null;
        $type = null;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }
                if ($reader->localName === 'text') {
                    $text = $this->text($reader);
                } elseif ($reader->localName === 'type') {
                    $type = $this->text($reader);
                } else {
                    $this->skipElement($reader);
                }
            }
        }

        return new Link($href, $text, $type);
    }

    private function parseBounds(\XMLReader $reader): Bounds
    {
        $names = ['minlat', 'minlon', 'maxlat', 'maxlon'];
        $values = [];
        foreach ($names as $name) {
            $attribute = $reader->getAttribute($name);
            if ($attribute === null || !is_numeric(trim($attribute))) {
                throw new ParseException(sprintf('GPX bounds requires a numeric %s attribute.', $name));
            }
            $values[$name] = (float) $attribute;
        }

        if (
            $values['minlon'] <= -180.0 || $values['minlon'] >= 180.0
            || $values['maxlon'] <= -180.0 || $values['maxlon'] >= 180.0
        ) {
            throw new ParseException('GPX bounds longitudes must be greater than -180 and less than 180 degrees.');
        }
        try {
            return new Bounds($values['minlat'], $values['minlon'], $values['maxlat'], $values['maxlon']);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException('Invalid GPX bounds: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @template T of Point
     * @param callable(Position): T $factory
     * @return T
     */
    private function parsePoint(\XMLReader $reader, callable $factory): Point
    {
        $latitude = $this->requiredFloatAttribute($reader, 'lat');
        $longitude = $this->requiredFloatAttribute($reader, 'lon');
        if ($longitude <= -180.0 || $longitude >= 180.0) {
            throw new ParseException('GPX longitude must be greater than -180 and less than 180 degrees.');
        }
        try {
            $point = $factory(new Position($longitude, $latitude));
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException('Invalid GPX point position: ' . $exception->getMessage(), 0, $exception);
        }
        $elevation = null;
        $closed = $reader->isEmptyElement;

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    $closed = true;
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCore($reader)) {
                    $this->skipElement($reader);
                    continue;
                }

                switch ($reader->localName) {
                    case 'ele':
                        $elevation = $this->parseFloat($this->text($reader), 'ele');
                        break;
                    case 'time':
                        $rawTime = $this->text($reader);
                        $point->setTime($this->parseTime($rawTime));
                        $point->setTimeString(trim($rawTime) === '' ? null : trim($rawTime));
                        break;
                    case 'magvar':
                        $magneticVariation = $this->parseFloat($this->text($reader), 'magvar');
                        if ($magneticVariation !== null && ($magneticVariation < 0.0 || $magneticVariation >= 360.0)) {
                            throw new ParseException('GPX magvar must be in the range [0, 360).');
                        }
                        $point->setMagneticVariation($magneticVariation);
                        break;
                    case 'geoidheight':
                        $point->setGeoidHeight($this->parseFloat($this->text($reader), 'geoidheight'));
                        break;
                    case 'name':
                        $point->setName($this->text($reader));
                        break;
                    case 'cmt':
                        $point->setComment($this->text($reader));
                        break;
                    case 'desc':
                        $point->setDescription($this->text($reader));
                        break;
                    case 'src':
                        $point->setSource($this->text($reader));
                        break;
                    case 'link':
                        $point->addLink($this->parseLink($reader));
                        break;
                    case 'sym':
                        $point->setSymbol($this->text($reader));
                        break;
                    case 'type':
                        $point->setType($this->text($reader));
                        break;
                    case 'fix':
                        $fix = $this->text($reader);
                        if ($fix !== '' && !in_array($fix, ['none', '2d', '3d', 'dgps', 'pps'], true)) {
                            throw new ParseException(sprintf('Invalid GPX fix value "%s".', $fix));
                        }
                        $point->setFix($fix === '' ? null : $fix);
                        break;
                    case 'sat':
                        $point->setSatellites($this->nonNegativeInteger($this->text($reader), 'sat'));
                        break;
                    case 'hdop':
                        $point->setHdop($this->parseFloat($this->text($reader), 'hdop'));
                        break;
                    case 'vdop':
                        $point->setVdop($this->parseFloat($this->text($reader), 'vdop'));
                        break;
                    case 'pdop':
                        $point->setPdop($this->parseFloat($this->text($reader), 'pdop'));
                        break;
                    case 'ageofdgpsdata':
                        $point->setAgeOfDgpsData($this->parseFloat($this->text($reader), 'ageofdgpsdata'));
                        break;
                    case 'dgpsid':
                        $point->setDgpsStationId($this->rangedInteger($this->text($reader), 'dgpsid', 0, 1023));
                        break;
                    case 'extensions':
                        $this->parseExtensions($reader, $point->getExtensions());
                        break;
                    default:
                        $this->skipElement($reader);
                        break;
                }
            }
        }

        if (!$closed) {
            throw new ParseException('Unexpected end of GPX point.');
        }
        if ($elevation !== null) {
            try {
                $point->setPosition(new Position($longitude, $latitude, $elevation));
            } catch (\InvalidArgumentException $exception) {
                throw new ParseException('Invalid GPX elevation: ' . $exception->getMessage(), 0, $exception);
            }
        }

        return $point;
    }

    private function parseRoute(\XMLReader $reader): Route
    {
        $route = new Route();
        $this->parsePath($reader, $route, 'rtept');

        return $route;
    }

    private function parseTrack(\XMLReader $reader): Track
    {
        $track = new Track();
        if ($reader->isEmptyElement) {
            return $track;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return $track;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if (!$this->isCore($reader)) {
                $this->skipElement($reader);
                continue;
            }

            switch ($reader->localName) {
                case 'name':
                    $track->setName($this->text($reader));
                    break;
                case 'cmt':
                    $track->setComment($this->text($reader));
                    break;
                case 'desc':
                    $track->setDescription($this->text($reader));
                    break;
                case 'src':
                    $track->setSource($this->text($reader));
                    break;
                case 'link':
                    $track->addLink($this->parseLink($reader));
                    break;
                case 'number':
                    $track->setNumber($this->nonNegativeInteger($this->text($reader), 'number'));
                    break;
                case 'type':
                    $track->setType($this->text($reader));
                    break;
                case 'extensions':
                    $this->parseExtensions($reader, $track->getExtensions());
                    break;
                case 'trkseg':
                    $track->addSegment($this->parseTrackSegment($reader));
                    break;
                default:
                    $this->skipElement($reader);
                    break;
            }
        }

        throw new ParseException('Unexpected end of GPX track.');
    }

    private function parsePath(\XMLReader $reader, Route $route, string $pointName): void
    {
        if ($reader->isEmptyElement) {
            return;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if (!$this->isCore($reader)) {
                $this->skipElement($reader);
                continue;
            }

            switch ($reader->localName) {
                case 'name':
                    $route->setName($this->text($reader));
                    break;
                case 'cmt':
                    $route->setComment($this->text($reader));
                    break;
                case 'desc':
                    $route->setDescription($this->text($reader));
                    break;
                case 'src':
                    $route->setSource($this->text($reader));
                    break;
                case 'link':
                    $route->addLink($this->parseLink($reader));
                    break;
                case 'number':
                    $route->setNumber($this->nonNegativeInteger($this->text($reader), 'number'));
                    break;
                case 'type':
                    $route->setType($this->text($reader));
                    break;
                case 'extensions':
                    $this->parseExtensions($reader, $route->getExtensions());
                    break;
                case $pointName:
                    $route->addPoint($this->parsePoint(
                        $reader,
                        static fn (Position $p): RoutePoint => new RoutePoint($p)
                    ));
                    break;
                default:
                    $this->skipElement($reader);
                    break;
            }
        }

        throw new ParseException('Unexpected end of GPX route.');
    }

    private function parseTrackSegment(\XMLReader $reader): TrackSegment
    {
        $segment = new TrackSegment();
        if ($reader->isEmptyElement) {
            return $segment;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return $segment;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if (!$this->isCore($reader)) {
                $this->skipElement($reader);
                continue;
            }

            if ($reader->localName === 'trkpt') {
                $segment->addPoint($this->parsePoint(
                    $reader,
                    static fn (Position $p): TrackPoint => new TrackPoint($p)
                ));
            } elseif ($reader->localName === 'extensions') {
                $this->parseExtensions($reader, $segment->getExtensions());
            } else {
                $this->skipElement($reader);
            }
        }

        throw new ParseException('Unexpected end of GPX track segment.');
    }

    private function parseExtensions(\XMLReader $reader, ExtensionBag $bag): void
    {
        if ($reader->isEmptyElement) {
            return;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                $bag->add($this->parseXmlElement($reader));
            }
        }

        throw new ParseException('Unexpected end of GPX extensions.');
    }

    private function parseXmlElement(\XMLReader $reader): XmlElement
    {
        $element = new XmlElement(
            $reader->namespaceURI,
            $reader->localName,
            $reader->prefix !== '' ? $reader->prefix : null
        );

        $qnamePrefixes = [];
        if ($reader->hasAttributes) {
            $reader->moveToFirstAttribute();
            do {
                if ($reader->namespaceURI === 'http://www.w3.org/2000/xmlns/') {
                    $prefix = $reader->prefix === 'xmlns' ? $reader->localName : '';
                    $element->addNamespace($prefix, $reader->value);
                    continue;
                }
                if (preg_match('/^([A-Za-z_][\w.-]*):/', $reader->value, $matches) === 1) {
                    $qnamePrefixes[$matches[1]] = true;
                }
                $element->addAttribute(new XmlAttribute(
                    $reader->namespaceURI !== '' ? $reader->namespaceURI : null,
                    $reader->localName,
                    $reader->value,
                    $reader->prefix !== '' ? $reader->prefix : null
                ));
            } while ($reader->moveToNextAttribute());
            $reader->moveToElement();

            // Namespace declarations inherited from ancestors are not reported
            // as attributes here; resolve QName value prefixes explicitly.
            foreach (array_keys($qnamePrefixes) as $qnamePrefix) {
                $namespace = $reader->lookupNamespace($qnamePrefix);
                if ($namespace !== null && $namespace !== '') {
                    $element->addNamespace($qnamePrefix, $namespace);
                }
            }
        }

        if ($reader->isEmptyElement) {
            return $element;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                $element->addChild($this->parseXmlElement($reader));
            } elseif (
                $reader->nodeType === \XMLReader::TEXT
                || $reader->nodeType === \XMLReader::CDATA
                || $reader->nodeType === \XMLReader::WHITESPACE
                || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE
            ) {
                $element->addChild($reader->value);
            }
        }

        return $element;
    }

    private function text(\XMLReader $reader): string
    {
        if ($reader->isEmptyElement) {
            return '';
        }

        $text = '';
        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if (
                $reader->nodeType === \XMLReader::TEXT
                || $reader->nodeType === \XMLReader::CDATA
                || $reader->nodeType === \XMLReader::WHITESPACE
                || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE
            ) {
                $text .= $reader->value;
            } elseif ($reader->nodeType === \XMLReader::ELEMENT) {
                $this->skipElement($reader);
            }
        }

        return $text;
    }

    private function skipElement(\XMLReader $reader): void
    {
        if ($reader->isEmptyElement) {
            return;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
        }
    }

    private function requiredFloatAttribute(\XMLReader $reader, string $name): float
    {
        $value = $reader->getAttribute($name);
        if ($value === null || !is_numeric(trim($value))) {
            throw new ParseException(sprintf('GPX point requires a numeric %s attribute.', $name));
        }
        $float = (float) $value;
        if (!is_finite($float)) {
            throw new ParseException(sprintf('GPX attribute "%s" must be finite.', $name));
        }
        return $float;
    }

    private function parseFloat(string $value, string $field): ?float
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new ParseException(sprintf('GPX field "%s" must be numeric.', $field));
        }
        $float = (float) $value;
        if (!is_finite($float)) {
            throw new ParseException(sprintf('GPX field "%s" must be finite.', $field));
        }
        return $float;
    }

    private function parseInteger(string $value, string $field): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^[+-]?\d+$/', $value) !== 1) {
            throw new ParseException(sprintf('GPX field "%s" must be an integer.', $field));
        }

        $normalized = ltrim($value, '+');
        $negative = str_starts_with($normalized, '-');
        $digits = ltrim($negative ? substr($normalized, 1) : $normalized, '0');
        if ($digits === '') {
            return 0;
        }
        $limit = $negative
            ? (PHP_INT_SIZE === 8 ? '9223372036854775808' : '2147483648')
            : (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new ParseException(sprintf('GPX field "%s" is outside the integer range.', $field));
        }

        return (int) $value;
    }

    private function nonNegativeInteger(string $value, string $field): ?int
    {
        $integer = $this->parseInteger($value, $field);
        if ($integer !== null && $integer < 0) {
            throw new ParseException(sprintf('GPX field "%s" must not be negative.', $field));
        }
        return $integer;
    }

    private function rangedInteger(string $value, string $field, int $min, int $max): ?int
    {
        $integer = $this->parseInteger($value, $field);
        if ($integer !== null && ($integer < $min || $integer > $max)) {
            throw new ParseException(sprintf('GPX field "%s" must be between %d and %d.', $field, $min, $max));
        }
        return $integer;
    }

    private function parseTime(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/i', $value) !== 1) {
            throw new ParseException(sprintf('Invalid GPX time "%s".', $value));
        }

        $normalized = preg_replace('/(\.\d{6})\d+/', '$1', $value);
        try {
            $time = new \DateTimeImmutable((string) $normalized, new \DateTimeZone('UTC'));
        } catch (\Exception $exception) {
            throw new ParseException(sprintf('Invalid GPX time "%s".', $value), 0, $exception);
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new ParseException(sprintf('Invalid GPX time "%s".', $value));
        }
        return $time;
    }
}
