<?php

namespace GeoData\KML;

use GeoData\Exception\ParseException;
use GeoData\Model\Data\Data;
use GeoData\Model\Data\ExtendedData;
use GeoData\Model\Data\GxSimpleArrayData;
use GeoData\Model\Data\GxSimpleArrayField;
use GeoData\Model\Data\Schema;
use GeoData\Model\Data\SchemaData;
use GeoData\Model\Data\SimpleData;
use GeoData\Model\Data\SimpleField;
use GeoData\Model\Document;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Extension\XmlTreeReader;
use GeoData\Model\Geometry\Position;
use GeoData\Model\Kml\AbstractContainer;
use GeoData\Model\Kml\AbstractFeature;
use GeoData\Model\Kml\AnimatedUpdate;
use GeoData\Model\Kml\Document as KmlDocument;
use GeoData\Model\Kml\FlyTo;
use GeoData\Model\Kml\Folder;
use GeoData\Model\Kml\Geometry\AbstractGeometry;
use GeoData\Model\Kml\Geometry\GxAngle;
use GeoData\Model\Kml\Geometry\GxCoord;
use GeoData\Model\Kml\Geometry\GxLatLonQuad;
use GeoData\Model\Kml\Geometry\GxMultiTrack;
use GeoData\Model\Kml\Geometry\GxTrack;
use GeoData\Model\Kml\Geometry\LinearRing;
use GeoData\Model\Kml\Geometry\LineString;
use GeoData\Model\Kml\Geometry\Model as KmlModel;
use GeoData\Model\Kml\Geometry\MultiGeometry;
use GeoData\Model\Kml\Geometry\Point;
use GeoData\Model\Kml\Geometry\Polygon;
use GeoData\Model\Kml\GroundOverlay;
use GeoData\Model\Kml\KmlRoot;
use GeoData\Model\Kml\NetworkLink;
use GeoData\Model\Kml\NetworkLinkControl;
use GeoData\Model\Kml\PhotoOverlay;
use GeoData\Model\Kml\Placemark;
use GeoData\Model\Kml\Playlist;
use GeoData\Model\Kml\ScreenOverlay;
use GeoData\Model\Kml\SoundCue;
use GeoData\Model\Kml\Tour;
use GeoData\Model\Kml\TourControl;
use GeoData\Model\Kml\TourPrimitive;
use GeoData\Model\Kml\Update;
use GeoData\Model\Kml\UpdateGroup;
use GeoData\Model\Kml\ViewerOption;
use GeoData\Model\Kml\ViewerOptions;
use GeoData\Model\Kml\Wait;
use GeoData\Model\Presentation\BalloonStyle;
use GeoData\Model\Presentation\Camera;
use GeoData\Model\Presentation\Color;
use GeoData\Model\Presentation\HotSpot;
use GeoData\Model\Presentation\Icon;
use GeoData\Model\Presentation\IconStyle;
use GeoData\Model\Presentation\ImagePyramid;
use GeoData\Model\Presentation\ItemIcon;
use GeoData\Model\Presentation\LabelStyle;
use GeoData\Model\Presentation\LatLonAltBox;
use GeoData\Model\Presentation\LatLonBox;
use GeoData\Model\Presentation\LineStyle;
use GeoData\Model\Presentation\ListStyle;
use GeoData\Model\Presentation\Location;
use GeoData\Model\Presentation\Lod;
use GeoData\Model\Presentation\LookAt;
use GeoData\Model\Presentation\Orientation;
use GeoData\Model\Presentation\Pair;
use GeoData\Model\Presentation\PlacedModel;
use GeoData\Model\Presentation\PolyStyle;
use GeoData\Model\Presentation\Region;
use GeoData\Model\Presentation\ResourceLink;
use GeoData\Model\Presentation\Scale;
use GeoData\Model\Presentation\Style;
use GeoData\Model\Presentation\StyleMap;
use GeoData\Model\Presentation\StyleOperand;
use GeoData\Model\Presentation\StyleSelector;
use GeoData\Model\Presentation\TimeSpan;
use GeoData\Model\Presentation\TimeStamp;
use GeoData\Model\Presentation\Vec2;
use GeoData\Model\Presentation\ViewVolume;
use GeoData\ReaderInterface;

/**
 * XMLReader based KML 2.2/2.3 reader.
 *
 * Every standard OGC/gx element this library models is parsed into a typed
 * object. Any other child markup is kept in an extension bag so no element is
 * silently dropped. DTDs are rejected and schema locations are never fetched.
 */
final class KMLReader implements ReaderInterface
{
    public const NS_KML = 'http://www.opengis.net/kml/2.2';
    public const NS_GX = 'http://www.google.com/kml/ext/2.2';
    public const NS_ATOM = 'http://www.w3.org/2005/Atom';
    public const NS_XAL = 'urn:oasis:names:tc:ciq:xsdschema:xAL:2.0';

    public function readFile(string $path): Document
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ParseException(sprintf('Unable to read KML file "%s".', $path));
        }

        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!@$reader->open($path, null, LIBXML_NONET)) {
                throw new ParseException(sprintf('Unable to open KML file "%s".', $path));
            }
            try {
                $document = $this->parse($reader);
            } catch (\InvalidArgumentException $exception) {
                throw new ParseException($exception->getMessage(), 0, $exception);
            }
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
                throw new ParseException('Unable to parse KML document.');
            }
            try {
                $document = $this->parse($reader);
            } catch (\InvalidArgumentException $exception) {
                throw new ParseException($exception->getMessage(), 0, $exception);
            }
            $reader->close();

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function parse(\XMLReader $reader): Document
    {
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                break;
            }
        }

        if ($reader->nodeType !== \XMLReader::ELEMENT) {
            throw new ParseException('A KML document must have a root element.');
        }
        if ($reader->localName !== 'kml' || $reader->namespaceURI !== self::NS_KML) {
            throw new ParseException('A KML document must have a <kml> root in the KML namespace.');
        }

        $root = $this->parseRoot($reader);

        $document = new Document();
        $document->setRootType('KML');
        $document->setKml($root);

        return $document;
    }

    private function parseRoot(\XMLReader $reader): KmlRoot
    {
        $namespaces = [];
        $attributes = [];
        $hint = null;
        if ($reader->hasAttributes) {
            $reader->moveToFirstAttribute();
            do {
                if ($reader->namespaceURI === 'http://www.w3.org/2000/xmlns/') {
                    $prefix = $reader->prefix === 'xmlns' ? $reader->localName : '';
                    $namespaces[$prefix] = $reader->value;
                    continue;
                }
                if ($reader->namespaceURI !== '' || $reader->prefix !== '') {
                    continue;
                }
                if ($reader->localName === 'hint') {
                    $hint = $reader->value;
                    continue;
                }
                $attributes[$reader->localName] = $reader->value;
            } while ($reader->moveToNextAttribute());
            $reader->moveToElement();
        }

        $features = [];
        $networkLinkControl = null;
        $this->rootBag = null;

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            $closed = false;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw new ParseException('DTDs are not allowed in KML documents.');
                }
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    $closed = true;
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI === self::NS_KML && $reader->localName === 'NetworkLinkControl') {
                    $networkLinkControl = $this->parseNetworkLinkControl($reader);
                    continue;
                }
                $feature = $this->parseFeatureElement($reader);
                if ($feature !== null) {
                    $features[] = $feature;
                    continue;
                }
                // Foreign root markup is preserved on the root bag.
                $this->parseRootUnknown($reader);
            }
            if (!$closed) {
                throw new ParseException('Unexpected end of KML document.');
            }
        }

        $this->assertDocumentEnd($reader);

        if (count($features) > 1) {
            throw new ParseException('A KML document allows at most one root feature.');
        }

        return new KmlRoot($features, $networkLinkControl, $hint, $namespaces, $attributes, $this->rootBag);
    }

    /**
     * @var ExtensionBag|null
     */
    private $rootBag = null;

    private function parseRootUnknown(\XMLReader $reader): void
    {
        if ($this->rootBag === null) {
            $this->rootBag = new ExtensionBag();
        }
        $this->rootBag->add(XmlTreeReader::readElement($reader));
    }

    private function parseFeatureElement(\XMLReader $reader): ?AbstractFeature
    {
        $namespace = $reader->namespaceURI;
        $name = $reader->localName;

        if ($namespace === self::NS_KML) {
            switch ($name) {
                case 'Document':
                    return $this->parseContainer($reader, new KmlDocument($reader->getAttribute('id'), $reader->getAttribute('targetId')));
                case 'Folder':
                    return $this->parseContainer($reader, new Folder($reader->getAttribute('id'), $reader->getAttribute('targetId')));
                case 'Placemark':
                    return $this->parsePlacemark($reader);
                case 'GroundOverlay':
                    return $this->parseGroundOverlay($reader);
                case 'ScreenOverlay':
                    return $this->parseScreenOverlay($reader);
                case 'PhotoOverlay':
                    return $this->parsePhotoOverlay($reader);
                case 'NetworkLink':
                    return $this->parseNetworkLink($reader);
                case 'Tour':
                    // KML 2.3 moved gx:Tour into the core namespace.
                    return $this->parseTour($reader);
            }
        }
        if ($namespace === self::NS_GX && $name === 'Tour') {
            return $this->parseTour($reader);
        }

        return null;
    }

    private function parseContainer(\XMLReader $reader, AbstractContainer $container): AbstractContainer
    {
        $this->parseFeatureChildren($reader, $container, function (\XMLReader $reader) use ($container): bool {
            if ($reader->namespaceURI === self::NS_KML) {
                switch ($reader->localName) {
                    case 'Style':
                        $container->addStyle($this->parseStyleSelector($reader));
                        return true;
                    case 'StyleMap':
                        $container->addStyle($this->parseStyleSelector($reader));
                        return true;
                    case 'Schema':
                        $container->addSchema($this->parseSchema($reader));
                        return true;
                }
            }
            if (($reader->namespaceURI === self::NS_GX || $reader->namespaceURI === self::NS_KML)
                && $reader->localName === 'Tour'
            ) {
                $container->addTour($this->parseTour($reader));
                return true;
            }

            $feature = $this->parseFeatureElement($reader);
            if ($feature !== null) {
                $container->addFeature($feature);
                return true;
            }

            return false;
        });

        return $container;
    }

    private function parsePlacemark(\XMLReader $reader): Placemark
    {
        $placemark = new Placemark($reader->getAttribute('id'), $reader->getAttribute('targetId'));
        $this->parseFeatureChildren($reader, $placemark, function (\XMLReader $reader) use ($placemark): bool {
            $geometry = $this->parseGeometry($reader);
            if ($geometry !== null) {
                $placemark->setGeometry($geometry);
                return true;
            }

            return false;
        });

        return $placemark;
    }

    /**
     * @param callable(\XMLReader): bool $specific
     */
    private function parseFeatureChildren(\XMLReader $reader, AbstractFeature $feature, callable $specific): void
    {
        if ($reader->isEmptyElement) {
            return;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new ParseException('DTDs are not allowed in KML documents.');
            }
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }

            if ($specific($reader)) {
                continue;
            }
            if ($this->parseCommonChild($reader, $feature)) {
                continue;
            }

            $feature->getUnknown()->add(XmlTreeReader::readElement($reader));
        }

        throw new ParseException('Unexpected end of KML feature.');
    }

    private function parseCommonChild(\XMLReader $reader, AbstractFeature $feature): bool
    {
        $namespace = $reader->namespaceURI;
        $name = $reader->localName;

        if ($namespace === self::NS_ATOM) {
            if ($name === 'author') {
                $feature->setAtomAuthor(XmlTreeReader::readElement($reader));
                return true;
            }
            if ($name === 'link') {
                $feature->setAtomLink(XmlTreeReader::readElement($reader));
                return true;
            }

            return false;
        }

        if ($namespace === self::NS_XAL && $name === 'AddressDetails') {
            $feature->setAddressDetails(XmlTreeReader::readElement($reader));
            return true;
        }

        if (($namespace === self::NS_KML || $namespace === self::NS_GX)
            && ($name === 'TimeStamp' || $name === 'TimeSpan')
        ) {
            $feature->setTimePrimitive($this->parseTimePrimitive($reader));
            return true;
        }

        if ($namespace === self::NS_KML) {
            switch ($name) {
                case 'name':
                    $feature->setName(XmlTreeReader::text($reader));
                    return true;
                case 'visibility':
                    $feature->setVisibility($this->parseBool(XmlTreeReader::text($reader), 'visibility'));
                    return true;
                case 'open':
                    $feature->setOpen($this->parseBool(XmlTreeReader::text($reader), 'open'));
                    return true;
                case 'address':
                    $feature->setAddress(XmlTreeReader::text($reader));
                    return true;
                case 'phoneNumber':
                    $feature->setPhoneNumber(XmlTreeReader::text($reader));
                    return true;
                case 'Snippet':
                    $maxLines = $reader->getAttribute('maxLines');
                    $feature->setSnippet(
                        XmlTreeReader::text($reader),
                        $maxLines === null ? null : $this->parseInt($maxLines, 'Snippet maxLines')
                    );
                    return true;
                case 'description':
                    $feature->setDescription(XmlTreeReader::readElement($reader));
                    return true;
                case 'styleUrl':
                    $feature->setStyleUrl(XmlTreeReader::text($reader));
                    return true;
                case 'Style':
                case 'StyleMap':
                    $feature->addStyle($this->parseStyleSelector($reader));
                    return true;
                case 'Region':
                    $feature->setRegion($this->parseRegion($reader));
                    return true;
                case 'ExtendedData':
                    $feature->setExtendedData($this->parseExtendedData($reader));
                    return true;
                case 'Camera':
                case 'LookAt':
                    $feature->setView($this->parseView($reader));
                    return true;
                case 'Metadata':
                    $feature->getUnknown()->add(XmlTreeReader::readElement($reader));
                    return true;
            }
        }

        return false;
    }

    private function parseGeometry(\XMLReader $reader): ?AbstractGeometry
    {
        $namespace = $reader->namespaceURI;
        $name = $reader->localName;

        if ($namespace === self::NS_KML) {
            switch ($name) {
                case 'Point':
                    return $this->parsePoint($reader);
                case 'LineString':
                    return $this->parseLineString($reader);
                case 'LinearRing':
                    return $this->parseLinearRing($reader);
                case 'Polygon':
                    return $this->parsePolygon($reader);
                case 'MultiGeometry':
                    return $this->parseMultiGeometry($reader);
                case 'Model':
                    return $this->parseModel($reader);
                // KML 2.3 moved these gx geometries into the core namespace.
                case 'Track':
                    return $this->parseGxTrack($reader);
                case 'MultiTrack':
                    return $this->parseGxMultiTrack($reader);
                case 'LatLonQuad':
                    return $this->parseGxLatLonQuad($reader);
            }
        }
        if ($namespace === self::NS_GX) {
            if ($name === 'Track') {
                return $this->parseGxTrack($reader);
            }
            if ($name === 'MultiTrack') {
                return $this->parseGxMultiTrack($reader);
            }
            if ($name === 'LatLonQuad') {
                return $this->parseGxLatLonQuad($reader);
            }
        }

        return null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function geometryAttributes(\XMLReader $reader): array
    {
        return [$reader->getAttribute('id'), $reader->getAttribute('targetId')];
    }

    /**
     * Whether the current element is in a namespace this reader interprets.
     * Children in other namespaces must never be consumed as core KML/gx
     * elements just because their local name matches.
     */
    private function isCoreNamespace(\XMLReader $reader): bool
    {
        $namespace = $reader->namespaceURI;

        return $namespace === self::NS_KML || $namespace === self::NS_GX;
    }

    private function parsePoint(\XMLReader $reader): Point
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $position = null;
        $extrude = null;
        $altitudeMode = null;
        $altitudeModeNamespace = self::NS_KML;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'coordinates':
                        $positions = $this->parseCoordinates(XmlTreeReader::text($reader));
                        if ($positions !== []) {
                            $position = $positions[0];
                        }
                        break;
                    case 'extrude':
                        $extrude = $this->parseBool(XmlTreeReader::text($reader), 'extrude');
                        break;
                    case 'altitudeMode':
                        $altitudeMode = trim(XmlTreeReader::text($reader));
                        $altitudeModeNamespace = $reader->namespaceURI;
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        if ($position === null) {
            throw new ParseException('A KML Point requires coordinates.');
        }

        return $this->finishGeometry(
            new Point($position, $extrude, $altitudeMode, $id, $targetId, $altitudeModeNamespace),
            $unknown
        );
    }

    private function parseLineString(\XMLReader $reader): LineString
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $positions = [];
        $extrude = null;
        $tessellate = null;
        $altitudeMode = null;
        $altitudeModeNamespace = self::NS_KML;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'coordinates':
                        $positions = $this->parseCoordinates(XmlTreeReader::text($reader));
                        break;
                    case 'extrude':
                        $extrude = $this->parseBool(XmlTreeReader::text($reader), 'extrude');
                        break;
                    case 'tessellate':
                        $tessellate = $this->parseBool(XmlTreeReader::text($reader), 'tessellate');
                        break;
                    case 'altitudeMode':
                        $altitudeMode = trim(XmlTreeReader::text($reader));
                        $altitudeModeNamespace = $reader->namespaceURI;
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        return $this->finishGeometry(
            new LineString($positions, $extrude, $tessellate, $altitudeMode, $id, $targetId, $altitudeModeNamespace),
            $unknown
        );
    }

    private function parseLinearRing(\XMLReader $reader): LinearRing
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $positions = [];
        $extrude = null;
        $tessellate = null;
        $altitudeMode = null;
        $altitudeModeNamespace = self::NS_KML;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'coordinates':
                        $positions = $this->parseCoordinates(XmlTreeReader::text($reader));
                        break;
                    case 'extrude':
                        $extrude = $this->parseBool(XmlTreeReader::text($reader), 'extrude');
                        break;
                    case 'tessellate':
                        $tessellate = $this->parseBool(XmlTreeReader::text($reader), 'tessellate');
                        break;
                    case 'altitudeMode':
                        $altitudeMode = trim(XmlTreeReader::text($reader));
                        $altitudeModeNamespace = $reader->namespaceURI;
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        return $this->finishGeometry(
            new LinearRing($positions, $extrude, $tessellate, $altitudeMode, $id, $targetId, $altitudeModeNamespace),
            $unknown
        );
    }

    private function parsePolygon(\XMLReader $reader): Polygon
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $outer = null;
        $inner = [];
        $extrude = null;
        $tessellate = null;
        $altitudeMode = null;
        $altitudeModeNamespace = self::NS_KML;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'outerBoundaryIs':
                        $outer = $this->parseBoundaryRing($reader);
                        break;
                    case 'innerBoundaryIs':
                        $ring = $this->parseBoundaryRing($reader);
                        if ($ring !== null) {
                            $inner[] = $ring;
                        }
                        break;
                    case 'extrude':
                        $extrude = $this->parseBool(XmlTreeReader::text($reader), 'extrude');
                        break;
                    case 'tessellate':
                        $tessellate = $this->parseBool(XmlTreeReader::text($reader), 'tessellate');
                        break;
                    case 'altitudeMode':
                        $altitudeMode = trim(XmlTreeReader::text($reader));
                        $altitudeModeNamespace = $reader->namespaceURI;
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        return $this->finishGeometry(
            new Polygon($outer, $inner, $extrude, $tessellate, $altitudeMode, $id, $targetId, $altitudeModeNamespace),
            $unknown
        );
    }

    private function parseBoundaryRing(\XMLReader $reader): ?LinearRing
    {
        if ($reader->isEmptyElement) {
            return null;
        }

        $ring = null;
        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->namespaceURI === self::NS_KML && $reader->localName === 'LinearRing') {
                $ring = $this->parseLinearRing($reader);
                continue;
            }
            $this->skipUnknownGeometryChild($reader);
        }

        return $ring;
    }

    private function parseMultiGeometry(\XMLReader $reader): MultiGeometry
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $geometries = [];
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $geometry = $this->parseGeometry($reader);
                if ($geometry !== null) {
                    $geometries[] = $geometry;
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        return $this->finishGeometry(new MultiGeometry($geometries, $id, $targetId), $unknown);
    }

    private function parseModel(\XMLReader $reader): KmlModel
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $link = null;
        $location = null;
        $orientation = null;
        $scale = null;
        $altitudeMode = null;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'Link':
                        $link = $this->parseResourceLink($reader);
                        break;
                    case 'Location':
                        $location = $this->parseLocation($reader);
                        break;
                    case 'Orientation':
                        $orientation = $this->parseOrientation($reader);
                        break;
                    case 'Scale':
                        $scale = $this->parseScale($reader);
                        break;
                    case 'altitudeMode':
                        $altitudeMode = trim(XmlTreeReader::text($reader));
                        break;
                    case 'ResourceMap':
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        $model = new PlacedModel($link, $location, $orientation, $scale, $altitudeMode, $unknown);

        return new KmlModel($model, $id, $targetId);
    }

    private function parseGxTrack(\XMLReader $reader): GxTrack
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $whens = [];
        $coords = [];
        $angles = [];
        $extendedData = null;
        $model = null;
        $altitudeMode = null;
        $extrude = null;
        $tessellate = null;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $name = $reader->localName;
                $namespace = $reader->namespaceURI;
                // Google Earth emits <when> in the KML namespace.
                if ($name === 'when' && ($namespace === self::NS_GX || $namespace === self::NS_KML)) {
                    $whens[] = $this->parseKmlTime(XmlTreeReader::text($reader));
                    continue;
                }
                if (($namespace === self::NS_GX || $namespace === self::NS_KML) && $name === 'coord') {
                    $coords[] = $this->parseGxCoord(XmlTreeReader::text($reader));
                    continue;
                }
                if (($namespace === self::NS_GX || $namespace === self::NS_KML) && $name === 'angles') {
                    $angles[] = $this->parseGxAngle(XmlTreeReader::text($reader));
                    continue;
                }
                if ($namespace === self::NS_KML && $name === 'ExtendedData') {
                    $extendedData = $this->parseExtendedData($reader);
                    continue;
                }
                if ($namespace === self::NS_KML && $name === 'Model') {
                    $model = $this->parseModel($reader);
                    continue;
                }
                if ($namespace === self::NS_KML && $name === 'extrude') {
                    $extrude = $this->parseBool(XmlTreeReader::text($reader), 'extrude');
                    continue;
                }
                if ($namespace === self::NS_KML && $name === 'tessellate') {
                    $tessellate = $this->parseBool(XmlTreeReader::text($reader), 'tessellate');
                    continue;
                }
                if (($namespace === self::NS_KML || $namespace === self::NS_GX) && $name === 'altitudeMode') {
                    $altitudeMode = trim(XmlTreeReader::text($reader));
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        return $this->finishGeometry(
            new GxTrack(
                $whens,
                $coords,
                $angles,
                $extendedData,
                $model,
                $altitudeMode,
                $id,
                $targetId,
                $extrude,
                $tessellate
            ),
            $unknown
        );
    }

    private function parseGxMultiTrack(\XMLReader $reader): GxMultiTrack
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $tracks = [];
        $interpolate = null;
        $altitudeMode = null;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $name = $reader->localName;
                $namespace = $reader->namespaceURI;
                if ($name === 'Track' && $this->isCoreNamespace($reader)) {
                    $tracks[] = $this->parseGxTrack($reader);
                    continue;
                }
                if ($name === 'interpolate' && $this->isCoreNamespace($reader)) {
                    // Google Earth emits <interpolate> in the KML namespace.
                    $interpolate = $this->parseBool(XmlTreeReader::text($reader), 'interpolate');
                    continue;
                }
                if ($name === 'altitudeMode' && $namespace === self::NS_KML) {
                    $altitudeMode = trim(XmlTreeReader::text($reader));
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        return $this->finishGeometry(
            new GxMultiTrack($tracks, $interpolate, $altitudeMode, $id, $targetId),
            $unknown
        );
    }

    private function parseGxLatLonQuad(\XMLReader $reader): GxLatLonQuad
    {
        [$id, $targetId] = $this->geometryAttributes($reader);
        $positions = [];
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'coordinates' && $reader->namespaceURI === self::NS_KML) {
                    $positions = $this->parseCoordinates(XmlTreeReader::text($reader));
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        return $this->finishGeometry(new GxLatLonQuad($positions, $id, $targetId), $unknown);
    }

    private function skipUnknownGeometryChild(\XMLReader $reader): void
    {
        XmlTreeReader::skip($reader);
    }

    /**
     * @template T of AbstractGeometry
     * @param T $geometry
     * @return T
     */
    private function finishGeometry(AbstractGeometry $geometry, ExtensionBag $unknown): AbstractGeometry
    {
        foreach ($unknown->all() as $element) {
            $geometry->getUnknown()->add($element);
        }

        return $geometry;
    }

    private function parseGroundOverlay(\XMLReader $reader): GroundOverlay
    {
        $id = $reader->getAttribute('id');
        $targetId = $reader->getAttribute('targetId');
        $values = [
            'color' => null,
            'drawOrder' => null,
            'icon' => null,
            'altitude' => null,
            'altitudeMode' => null,
            'latLonBox' => null,
            'latLonQuad' => null,
        ];

        $overlay = new GroundOverlay(null, null, null, null, null, null, null, $id, $targetId);
        $this->parseFeatureChildren($reader, $overlay, function (\XMLReader $reader) use (&$values): bool {
            if ($reader->localName === 'LatLonQuad') {
                if ($reader->namespaceURI !== self::NS_GX && $reader->namespaceURI !== self::NS_KML) {
                    return false;
                }
                $values['latLonQuad'] = $this->parseGxLatLonQuad($reader);
                return true;
            }
            if ($reader->namespaceURI !== self::NS_KML) {
                return false;
            }
            switch ($reader->localName) {
                case 'color':
                    $values['color'] = $this->parseColor(XmlTreeReader::text($reader));
                    return true;
                case 'drawOrder':
                    $values['drawOrder'] = $this->parseInt(XmlTreeReader::text($reader), 'drawOrder');
                    return true;
                case 'Icon':
                    $values['icon'] = $this->parseResourceLink($reader);
                    return true;
                case 'altitude':
                    $values['altitude'] = $this->parseFloat(XmlTreeReader::text($reader), 'altitude');
                    return true;
                case 'altitudeMode':
                    $values['altitudeMode'] = trim(XmlTreeReader::text($reader));
                    return true;
                case 'LatLonBox':
                    $values['latLonBox'] = $this->parseLatLonBox($reader);
                    return true;
            }

            return false;
        });

        $this->applyGroundOverlay($overlay, $values);

        return $overlay;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function applyGroundOverlay(GroundOverlay $overlay, array $values): void
    {
        $overlay->setColor($values['color']);
        $overlay->setDrawOrder($values['drawOrder']);
        $overlay->setIcon($values['icon']);
        $overlay->setAltitude($values['altitude']);
        $overlay->setAltitudeMode($values['altitudeMode']);
        $overlay->setLatLonBox($values['latLonBox']);
        $overlay->setLatLonQuad($values['latLonQuad']);
    }

    private function parseScreenOverlay(\XMLReader $reader): ScreenOverlay
    {
        $id = $reader->getAttribute('id');
        $targetId = $reader->getAttribute('targetId');
        $values = [
            'color' => null,
            'drawOrder' => null,
            'icon' => null,
            'overlayXY' => null,
            'screenXY' => null,
            'rotationXY' => null,
            'size' => null,
            'rotation' => null,
        ];

        $overlay = new ScreenOverlay(null, null, null, null, null, null, null, null, $id, $targetId);
        $this->parseFeatureChildren($reader, $overlay, function (\XMLReader $reader) use (&$values): bool {
            if ($reader->namespaceURI !== self::NS_KML) {
                return false;
            }
            switch ($reader->localName) {
                case 'color':
                    $values['color'] = $this->parseColor(XmlTreeReader::text($reader));
                    return true;
                case 'drawOrder':
                    $values['drawOrder'] = $this->parseInt(XmlTreeReader::text($reader), 'drawOrder');
                    return true;
                case 'Icon':
                    $values['icon'] = $this->parseResourceLink($reader);
                    return true;
                case 'overlayXY':
                    $values['overlayXY'] = $this->parseVec2($reader);
                    return true;
                case 'screenXY':
                    $values['screenXY'] = $this->parseVec2($reader);
                    return true;
                case 'rotationXY':
                    $values['rotationXY'] = $this->parseVec2($reader);
                    return true;
                case 'size':
                    $values['size'] = $this->parseVec2($reader);
                    return true;
                case 'rotation':
                    $values['rotation'] = $this->parseFloat(XmlTreeReader::text($reader), 'rotation');
                    return true;
            }

            return false;
        });

        $overlay->setColor($values['color']);
        $overlay->setDrawOrder($values['drawOrder']);
        $overlay->setIcon($values['icon']);
        $overlay->setOverlayXY($values['overlayXY']);
        $overlay->setScreenXY($values['screenXY']);
        $overlay->setRotationXY($values['rotationXY']);
        $overlay->setSize($values['size']);
        $overlay->setRotation($values['rotation']);

        return $overlay;
    }

    private function parsePhotoOverlay(\XMLReader $reader): PhotoOverlay
    {
        $id = $reader->getAttribute('id');
        $targetId = $reader->getAttribute('targetId');
        $values = [
            'rotation' => null,
            'viewVolume' => null,
            'imagePyramid' => null,
            'point' => null,
            'shape' => null,
            'icon' => null,
        ];

        $overlay = new PhotoOverlay(null, null, null, null, null, null, $id, $targetId);
        $this->parseFeatureChildren($reader, $overlay, function (\XMLReader $reader) use (&$values): bool {
            if ($reader->namespaceURI !== self::NS_KML) {
                return false;
            }
            switch ($reader->localName) {
                case 'rotation':
                    $values['rotation'] = $this->parseFloat(XmlTreeReader::text($reader), 'rotation');
                    return true;
                case 'ViewVolume':
                    $values['viewVolume'] = $this->parseViewVolume($reader);
                    return true;
                case 'ImagePyramid':
                    $values['imagePyramid'] = $this->parseImagePyramid($reader);
                    return true;
                case 'Point':
                    $values['point'] = $this->parsePoint($reader);
                    return true;
                case 'shape':
                    $values['shape'] = trim(XmlTreeReader::text($reader));
                    return true;
                case 'Icon':
                    $values['icon'] = $this->parseResourceLink($reader);
                    return true;
            }

            return false;
        });

        $overlay->setRotation($values['rotation']);
        $overlay->setViewVolume($values['viewVolume']);
        $overlay->setImagePyramid($values['imagePyramid']);
        $overlay->setPoint($values['point']);
        $overlay->setShape($values['shape']);
        $overlay->setIcon($values['icon']);

        return $overlay;
    }

    private function parseNetworkLink(\XMLReader $reader): NetworkLink
    {
        $id = $reader->getAttribute('id');
        $targetId = $reader->getAttribute('targetId');
        $values = ['refreshVisibility' => null, 'flyToView' => null, 'link' => null];

        $networkLink = new NetworkLink(null, null, null, $id, $targetId);
        $this->parseFeatureChildren($reader, $networkLink, function (\XMLReader $reader) use (&$values): bool {
            if ($reader->namespaceURI !== self::NS_KML) {
                return false;
            }
            switch ($reader->localName) {
                case 'refreshVisibility':
                    $values['refreshVisibility'] = $this->parseBool(XmlTreeReader::text($reader), 'refreshVisibility');
                    return true;
                case 'flyToView':
                    $values['flyToView'] = $this->parseBool(XmlTreeReader::text($reader), 'flyToView');
                    return true;
                case 'Link':
                    $values['link'] = $this->parseResourceLink($reader);
                    return true;
            }

            return false;
        });

        $networkLink->setRefreshVisibility($values['refreshVisibility']);
        $networkLink->setFlyToView($values['flyToView']);
        $networkLink->setLink($values['link']);

        return $networkLink;
    }

    private function parseResourceLink(\XMLReader $reader): ResourceLink
    {
        $href = '';
        $refreshMode = null;
        $refreshInterval = 4.0;
        $viewRefreshMode = null;
        $viewRefreshTime = 4.0;
        $viewBoundScale = null;
        $viewFormat = null;
        $httpQuery = null;
        $gx = [null, null, null, null];
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'href':
                        $href = XmlTreeReader::text($reader);
                        break;
                    case 'refreshMode':
                        $refreshMode = trim(XmlTreeReader::text($reader));
                        break;
                    case 'refreshInterval':
                        $refreshInterval = $this->parseFloat(XmlTreeReader::text($reader), 'refreshInterval') ?? 4.0;
                        break;
                    case 'viewRefreshMode':
                        $viewRefreshMode = trim(XmlTreeReader::text($reader));
                        break;
                    case 'viewRefreshTime':
                        $viewRefreshTime = $this->parseFloat(XmlTreeReader::text($reader), 'viewRefreshTime') ?? 4.0;
                        break;
                    case 'viewBoundScale':
                        $viewBoundScale = $this->parseFloat(XmlTreeReader::text($reader), 'viewBoundScale');
                        break;
                    case 'viewFormat':
                        $viewFormat = XmlTreeReader::text($reader);
                        break;
                    case 'httpQuery':
                        $httpQuery = XmlTreeReader::text($reader);
                        break;
                    case 'x':
                        if ($reader->namespaceURI !== self::NS_GX) {
                            XmlTreeReader::skip($reader);
                            break;
                        }
                        $gx[0] = $this->parseInt(XmlTreeReader::text($reader), 'gx:x');
                        break;
                    case 'y':
                        if ($reader->namespaceURI !== self::NS_GX) {
                            XmlTreeReader::skip($reader);
                            break;
                        }
                        $gx[1] = $this->parseInt(XmlTreeReader::text($reader), 'gx:y');
                        break;
                    case 'w':
                        if ($reader->namespaceURI !== self::NS_GX) {
                            XmlTreeReader::skip($reader);
                            break;
                        }
                        $gx[2] = $this->parseInt(XmlTreeReader::text($reader), 'gx:w');
                        break;
                    case 'h':
                        if ($reader->namespaceURI !== self::NS_GX) {
                            XmlTreeReader::skip($reader);
                            break;
                        }
                        $gx[3] = $this->parseInt(XmlTreeReader::text($reader), 'gx:h');
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        $link = new ResourceLink(
            $href,
            $refreshMode,
            $refreshInterval,
            $viewRefreshMode,
            $viewRefreshTime,
            $viewBoundScale,
            $viewFormat,
            $httpQuery,
            $gx[0],
            $gx[1],
            $gx[2],
            $gx[3],
            $reader->getAttribute('id'),
            $reader->getAttribute('targetId')
        );
        $this->mergeUnknown($link->getUnknown(), $unknown);

        return $link;
    }

    private function parseVec2(\XMLReader $reader): Vec2
    {
        $rawX = $reader->getAttribute('x');
        $rawY = $reader->getAttribute('y');
        $x = $rawX === null ? 1.0 : ($this->parseFloat($rawX, 'Vec2 x') ?? 1.0);
        $y = $rawY === null ? 1.0 : ($this->parseFloat($rawY, 'Vec2 y') ?? 1.0);
        $xUnits = $reader->getAttribute('xunits') ?? Vec2::UNITS_FRACTION;
        $yUnits = $reader->getAttribute('yunits') ?? Vec2::UNITS_FRACTION;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                if ($reader->localName === 'x' && $rawX === null) {
                    $x = $this->parseFloat(XmlTreeReader::text($reader), 'Vec2 x') ?? 1.0;
                } elseif ($reader->localName === 'y' && $rawY === null) {
                    $y = $this->parseFloat(XmlTreeReader::text($reader), 'Vec2 y') ?? 1.0;
                } else {
                    XmlTreeReader::skip($reader);
                }
            }
        }

        return new Vec2($x, $y, $xUnits, $yUnits);
    }

    private function parseViewVolume(\XMLReader $reader): ViewVolume
    {
        $values = [0.0, 0.0, 0.0, 0.0, 0.0];
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                $index = array_search($reader->localName, ['leftFov', 'rightFov', 'bottomFov', 'topFov', 'near'], true);
                if ($index === false) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                $values[$index] = $this->parseFloat(XmlTreeReader::text($reader), $reader->localName) ?? 0.0;
            }
        }

        return new ViewVolume($values[0], $values[1], $values[2], $values[3], $values[4]);
    }

    private function parseImagePyramid(\XMLReader $reader): ImagePyramid
    {
        $values = [null, null, null];
        $gridOrigin = ImagePyramid::GRID_LOWER_LEFT;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                switch ($reader->localName) {
                    case 'tileSize':
                        $values[0] = $this->parseInt(XmlTreeReader::text($reader), 'tileSize');
                        break;
                    case 'maxWidth':
                        $values[1] = $this->parseInt(XmlTreeReader::text($reader), 'maxWidth');
                        break;
                    case 'maxHeight':
                        $values[2] = $this->parseInt(XmlTreeReader::text($reader), 'maxHeight');
                        break;
                    case 'gridOrigin':
                        $gridOrigin = trim(XmlTreeReader::text($reader));
                        break;
                    default:
                        XmlTreeReader::skip($reader);
                        break;
                }
            }
        }

        return new ImagePyramid($values[0], $values[1], $values[2], $gridOrigin);
    }

    private function parseLocation(\XMLReader $reader): Location
    {
        $longitude = 0.0;
        $latitude = 0.0;
        $altitude = null;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                switch ($reader->localName) {
                    case 'longitude':
                        $longitude = $this->parseFloat(XmlTreeReader::text($reader), 'longitude') ?? 0.0;
                        break;
                    case 'latitude':
                        $latitude = $this->parseFloat(XmlTreeReader::text($reader), 'latitude') ?? 0.0;
                        break;
                    case 'altitude':
                        $altitude = $this->parseFloat(XmlTreeReader::text($reader), 'altitude');
                        break;
                    default:
                        XmlTreeReader::skip($reader);
                        break;
                }
            }
        }

        return new Location($longitude, $latitude, $altitude);
    }

    private function parseOrientation(\XMLReader $reader): Orientation
    {
        $values = [0.0, 0.0, 0.0];
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                $index = array_search($reader->localName, ['heading', 'tilt', 'roll'], true);
                if ($index === false) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                $values[$index] = $this->parseFloat(XmlTreeReader::text($reader), $reader->localName) ?? 0.0;
            }
        }

        return new Orientation($values[0], $values[1], $values[2]);
    }

    private function parseScale(\XMLReader $reader): Scale
    {
        $values = [1.0, 1.0, 1.0];
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if (!$this->isCoreNamespace($reader)) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                $index = array_search($reader->localName, ['x', 'y', 'z'], true);
                if ($index === false) {
                    XmlTreeReader::skip($reader);
                    continue;
                }
                $values[$index] = $this->parseFloat(XmlTreeReader::text($reader), $reader->localName) ?? 1.0;
            }
        }

        return new Scale($values[0], $values[1], $values[2]);
    }

    private function parseTimePrimitive(\XMLReader $reader): TimeStamp|TimeSpan
    {
        $namespace = $reader->namespaceURI === self::NS_GX ? self::NS_GX : self::NS_KML;
        $isTimestamp = $reader->localName === 'TimeStamp';
        $first = null;
        $second = null;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML && $reader->namespaceURI !== self::NS_GX) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                if ($isTimestamp && $reader->localName === 'when') {
                    $first = $this->parseKmlTime(XmlTreeReader::text($reader));
                } elseif (!$isTimestamp && $reader->localName === 'begin') {
                    $first = $this->parseKmlTime(XmlTreeReader::text($reader));
                } elseif (!$isTimestamp && $reader->localName === 'end') {
                    $second = $this->parseKmlTime(XmlTreeReader::text($reader));
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        if ($isTimestamp) {
            if ($first === null) {
                throw new ParseException('A KML TimeStamp requires a when value.');
            }
            $primitive = new TimeStamp($first, $namespace);
        } else {
            $primitive = new TimeSpan($first, $second, $namespace);
        }

        $primitive->setId($reader->getAttribute('id'));
        $primitive->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($primitive->getUnknown(), $unknown);

        return $primitive;
    }

    private function parseView(\XMLReader $reader): Camera|LookAt
    {
        $isCamera = $reader->localName === 'Camera';
        $unknown = new ExtensionBag();
        $viewerOptions = null;
        $values = [
            'longitude' => null,
            'latitude' => null,
            'altitude' => null,
            'heading' => null,
            'tilt' => null,
            'roll' => null,
            'range' => null,
            'altitudeMode' => null,
            'altitudeModeNamespace' => self::NS_KML,
            'time' => null,
        ];

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $name = $reader->localName;
                if (($name === 'TimeStamp' || $name === 'TimeSpan')
                    && ($reader->namespaceURI === self::NS_KML || $reader->namespaceURI === self::NS_GX)
                ) {
                    $values['time'] = $this->parseTimePrimitive($reader);
                    continue;
                }
                if ($name === 'altitudeMode'
                    && ($reader->namespaceURI === self::NS_KML || $reader->namespaceURI === self::NS_GX)
                ) {
                    $values['altitudeMode'] = trim(XmlTreeReader::text($reader));
                    $values['altitudeModeNamespace'] = $reader->namespaceURI;
                    continue;
                }
                if ($name === 'ViewerOptions' && $reader->namespaceURI === self::NS_GX) {
                    $viewerOptions = $this->parseViewerOptions($reader);
                    continue;
                }
                if (array_key_exists($name, $values) && $name !== 'time' && $reader->namespaceURI === self::NS_KML) {
                    $values[$name] = $this->parseFloat(XmlTreeReader::text($reader), $name);
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        if ($isCamera) {
            $view = new Camera(
                $values['longitude'],
                $values['latitude'],
                $values['altitude'],
                $values['heading'],
                $values['tilt'],
                $values['roll'],
                $values['altitudeMode'],
                $values['time'],
                $values['altitudeModeNamespace']
            );
        } else {
            $view = new LookAt(
                $values['longitude'],
                $values['latitude'],
                $values['altitude'],
                $values['heading'],
                $values['tilt'],
                $values['range'],
                $values['altitudeMode'],
                $values['time'],
                $values['altitudeModeNamespace']
            );
        }

        $view->setId($reader->getAttribute('id'));
        $view->setTargetId($reader->getAttribute('targetId'));
        $view->setViewerOptions($viewerOptions);
        $this->mergeUnknown($view->getUnknown(), $unknown);

        return $view;
    }

    private function parseRegion(\XMLReader $reader): Region
    {
        $box = null;
        $lod = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI === self::NS_KML && $reader->localName === 'LatLonAltBox') {
                    $box = $this->parseLatLonAltBox($reader);
                } elseif ($reader->namespaceURI === self::NS_KML && $reader->localName === 'Lod') {
                    $lod = $this->parseLod($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $region = new Region($box, $lod);
        $this->mergeUnknown($region->getUnknown(), $unknown);

        return $region;
    }

    private function parseLatLonAltBox(\XMLReader $reader): LatLonAltBox
    {
        $values = ['north' => null, 'south' => null, 'east' => null, 'west' => null];
        $minAltitude = null;
        $maxAltitude = null;
        $altitudeMode = null;
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'north':
                    case 'south':
                    case 'east':
                    case 'west':
                        $values[$reader->localName] = $this->parseFloat(XmlTreeReader::text($reader), $reader->localName);
                        break;
                    case 'minAltitude':
                        $minAltitude = $this->parseFloat(XmlTreeReader::text($reader), 'minAltitude');
                        break;
                    case 'maxAltitude':
                        $maxAltitude = $this->parseFloat(XmlTreeReader::text($reader), 'maxAltitude');
                        break;
                    case 'altitudeMode':
                        $altitudeMode = trim(XmlTreeReader::text($reader));
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        foreach ($values as $name => $value) {
            if ($value === null) {
                throw new ParseException(sprintf('A KML LatLonAltBox requires %s.', $name));
            }
        }

        $box = new LatLonAltBox(
            $values['north'],
            $values['south'],
            $values['east'],
            $values['west'],
            $minAltitude,
            $maxAltitude,
            $altitudeMode
        );
        $this->mergeUnknown($box->getUnknown(), $unknown);

        return $box;
    }

    private function parseLod(\XMLReader $reader): Lod
    {
        $values = [0.0, -1.0, 0.0, 0.0];
        $names = ['minLodPixels', 'maxLodPixels', 'minFadeExtent', 'maxFadeExtent'];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                $index = array_search($reader->localName, $names, true);
                if ($index === false) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                $values[$index] = $this->parseFloat(XmlTreeReader::text($reader), $reader->localName) ?? $values[$index];
            }
        }

        $lod = new Lod($values[0], $values[1], $values[2], $values[3]);
        $this->mergeUnknown($lod->getUnknown(), $unknown);

        return $lod;
    }

    private function parseLatLonBox(\XMLReader $reader): LatLonBox
    {
        $values = ['north' => null, 'south' => null, 'east' => null, 'west' => null];
        $rotation = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                if ($reader->localName === 'rotation') {
                    $rotation = $this->parseFloat(XmlTreeReader::text($reader), 'rotation');
                    continue;
                }
                if (array_key_exists($reader->localName, $values)) {
                    $values[$reader->localName] = $this->parseFloat(XmlTreeReader::text($reader), $reader->localName);
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        foreach ($values as $name => $value) {
            if ($value === null) {
                throw new ParseException(sprintf('A KML LatLonBox requires %s.', $name));
            }
        }

        $box = new LatLonBox($values['north'], $values['south'], $values['east'], $values['west'], $rotation);
        $this->mergeUnknown($box->getUnknown(), $unknown);

        return $box;
    }

    private function parseStyleSelector(\XMLReader $reader): StyleSelector
    {
        return $reader->localName === 'StyleMap' ? $this->parseStyleMap($reader) : $this->parseStyle($reader);
    }

    private function parseStyle(\XMLReader $reader): Style
    {
        $style = new Style($reader->getAttribute('id'), $reader->getAttribute('targetId'));
        $operands = [];

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $style->getUnknown()->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'styleUrl':
                        $style->setStyleUrl(XmlTreeReader::text($reader));
                        break;
                    case 'IconStyle':
                        $operands[] = $this->parseIconStyle($reader);
                        break;
                    case 'LabelStyle':
                        $operands[] = $this->parseLabelStyle($reader);
                        break;
                    case 'LineStyle':
                        $operands[] = $this->parseLineStyle($reader);
                        break;
                    case 'PolyStyle':
                        $operands[] = $this->parsePolyStyle($reader);
                        break;
                    case 'BalloonStyle':
                        $operands[] = $this->parseBalloonStyle($reader);
                        break;
                    case 'ListStyle':
                        $operands[] = $this->parseListStyle($reader);
                        break;
                    default:
                        $style->getUnknown()->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        foreach ($operands as $operand) {
            $style->addOperand($operand);
        }

        return $style;
    }

    private function parseStyleMap(\XMLReader $reader): StyleMap
    {
        $styleMap = new StyleMap($reader->getAttribute('id'), $reader->getAttribute('targetId'));
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'Pair' && $reader->namespaceURI === self::NS_KML) {
                    $styleMap->addPair($this->parsePair($reader));
                } else {
                    $styleMap->getUnknown()->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        return $styleMap;
    }

    private function parsePair(\XMLReader $reader): Pair
    {
        $key = null;
        $styleUrl = null;
        $selector = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                if ($reader->localName === 'key') {
                    $key = trim(XmlTreeReader::text($reader));
                } elseif ($reader->localName === 'styleUrl') {
                    $styleUrl = XmlTreeReader::text($reader);
                } elseif ($reader->localName === 'Style' || $reader->localName === 'StyleMap') {
                    $selector = $this->parseStyleSelector($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $pair = new Pair($key, $styleUrl, $selector);
        $this->mergeUnknown($pair->getUnknown(), $unknown);

        return $pair;
    }

    private function parseIconStyle(\XMLReader $reader): IconStyle
    {
        $color = null;
        $colorMode = null;
        $scale = null;
        $heading = null;
        $icon = null;
        $hotSpot = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'color':
                        $color = $this->parseColor(XmlTreeReader::text($reader));
                        break;
                    case 'colorMode':
                        $colorMode = trim(XmlTreeReader::text($reader));
                        break;
                    case 'scale':
                        $scale = $this->parseFloat(XmlTreeReader::text($reader), 'scale');
                        break;
                    case 'heading':
                        $heading = $this->parseFloat(XmlTreeReader::text($reader), 'heading');
                        break;
                    case 'Icon':
                        $icon = new Icon($this->parseResourceLink($reader));
                        break;
                    case 'hotSpot':
                        $hotSpot = $this->parseHotSpot($reader);
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        $style = new IconStyle($color, $colorMode, $scale, $heading, $icon, $hotSpot);
        $style->setId($reader->getAttribute('id'));
        $style->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($style->getUnknown(), $unknown);

        return $style;
    }

    private function parseHotSpot(\XMLReader $reader): HotSpot
    {
        $x = $this->parseFloat($reader->getAttribute('x') ?? '0', 'hotSpot x') ?? 0.0;
        $y = $this->parseFloat($reader->getAttribute('y') ?? '0', 'hotSpot y') ?? 0.0;
        $xUnits = $reader->getAttribute('xunits') ?? HotSpot::UNITS_FRACTION;
        $yUnits = $reader->getAttribute('yunits') ?? HotSpot::UNITS_FRACTION;
        XmlTreeReader::skip($reader);

        return new HotSpot($x, $y, $xUnits, $yUnits);
    }

    private function parseLabelStyle(\XMLReader $reader): LabelStyle
    {
        $color = null;
        $colorMode = null;
        $scale = null;
        $unknown = new ExtensionBag();
        $this->parseStyleOperandChildren($reader, function (\XMLReader $reader) use (&$color, &$colorMode, &$scale, $unknown): bool {
            if ($reader->namespaceURI !== self::NS_KML) {
                $unknown->add(XmlTreeReader::readElement($reader));
                return true;
            }
            if ($reader->localName === 'color') {
                $color = $this->parseColor(XmlTreeReader::text($reader));
                return true;
            }
            if ($reader->localName === 'colorMode') {
                $colorMode = trim(XmlTreeReader::text($reader));
                return true;
            }
            if ($reader->localName === 'scale') {
                $scale = $this->parseFloat(XmlTreeReader::text($reader), 'scale');
                return true;
            }
            $unknown->add(XmlTreeReader::readElement($reader));

            return true;
        });

        $style = new LabelStyle($color, $colorMode, $scale);
        $style->setId($reader->getAttribute('id'));
        $style->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($style->getUnknown(), $unknown);

        return $style;
    }

    private function parseLineStyle(\XMLReader $reader): LineStyle
    {
        $color = null;
        $colorMode = null;
        $width = null;
        $outerColor = null;
        $outerWidth = null;
        $physicalWidth = null;
        $labelVisibility = null;
        $unknown = new ExtensionBag();
        $this->parseStyleOperandChildren($reader, function (\XMLReader $reader) use (
            &$color,
            &$colorMode,
            &$width,
            &$outerColor,
            &$outerWidth,
            &$physicalWidth,
            &$labelVisibility,
            $unknown
        ): bool {
            // gx:outerColor, gx:outerWidth, gx:physicalWidth and
            // gx:labelVisibility are gx extensions of the KML LineStyle.
            if (!$this->isCoreNamespace($reader)) {
                $unknown->add(XmlTreeReader::readElement($reader));
                return true;
            }
            switch ($reader->localName) {
                case 'color':
                    $color = $this->parseColor(XmlTreeReader::text($reader));
                    return true;
                case 'colorMode':
                    $colorMode = trim(XmlTreeReader::text($reader));
                    return true;
                case 'width':
                    $width = $this->parseFloat(XmlTreeReader::text($reader), 'width');
                    return true;
                case 'outerColor':
                    $outerColor = $this->parseColor(XmlTreeReader::text($reader));
                    return true;
                case 'outerWidth':
                    $outerWidth = $this->parseFloat(XmlTreeReader::text($reader), 'outerWidth');
                    return true;
                case 'physicalWidth':
                    $physicalWidth = $this->parseFloat(XmlTreeReader::text($reader), 'physicalWidth');
                    return true;
                case 'labelVisibility':
                    $labelVisibility = $this->parseBool(XmlTreeReader::text($reader), 'labelVisibility');
                    return true;
            }
            $unknown->add(XmlTreeReader::readElement($reader));

            return true;
        });

        $style = new LineStyle($color, $colorMode, $width, $outerColor, $outerWidth, $physicalWidth, $labelVisibility);
        $style->setId($reader->getAttribute('id'));
        $style->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($style->getUnknown(), $unknown);

        return $style;
    }

    private function parsePolyStyle(\XMLReader $reader): PolyStyle
    {
        $color = null;
        $colorMode = null;
        $fill = null;
        $outline = null;
        $unknown = new ExtensionBag();
        $this->parseStyleOperandChildren($reader, function (\XMLReader $reader) use (&$color, &$colorMode, &$fill, &$outline, $unknown): bool {
            if ($reader->namespaceURI !== self::NS_KML) {
                $unknown->add(XmlTreeReader::readElement($reader));
                return true;
            }
            switch ($reader->localName) {
                case 'color':
                    $color = $this->parseColor(XmlTreeReader::text($reader));
                    return true;
                case 'colorMode':
                    $colorMode = trim(XmlTreeReader::text($reader));
                    return true;
                case 'fill':
                    $fill = $this->parseBool(XmlTreeReader::text($reader), 'fill');
                    return true;
                case 'outline':
                    $outline = $this->parseBool(XmlTreeReader::text($reader), 'outline');
                    return true;
            }
            $unknown->add(XmlTreeReader::readElement($reader));

            return true;
        });

        $style = new PolyStyle($color, $colorMode, $fill, $outline);
        $style->setId($reader->getAttribute('id'));
        $style->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($style->getUnknown(), $unknown);

        return $style;
    }

    private function parseBalloonStyle(\XMLReader $reader): BalloonStyle
    {
        $bgColor = null;
        $textColor = null;
        $text = null;
        $displayMode = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'bgColor':
                        $bgColor = $this->parseColor(XmlTreeReader::text($reader));
                        break;
                    case 'textColor':
                        $textColor = $this->parseColor(XmlTreeReader::text($reader));
                        break;
                    case 'text':
                        $text = XmlTreeReader::readElement($reader);
                        break;
                    case 'displayMode':
                        $displayMode = trim(XmlTreeReader::text($reader));
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        $style = new BalloonStyle($bgColor, $textColor, $text, $displayMode);
        $style->setId($reader->getAttribute('id'));
        $style->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($style->getUnknown(), $unknown);

        return $style;
    }

    private function parseListStyle(\XMLReader $reader): ListStyle
    {
        $listItemType = null;
        $bgColor = null;
        $itemIcons = [];
        $maxSnippetLines = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'listItemType':
                        $listItemType = trim(XmlTreeReader::text($reader));
                        break;
                    case 'bgColor':
                        $bgColor = $this->parseColor(XmlTreeReader::text($reader));
                        break;
                    case 'ItemIcon':
                        $itemIcons[] = $this->parseItemIcon($reader);
                        break;
                    case 'maxSnippetLines':
                        $maxSnippetLines = $this->parseInt(XmlTreeReader::text($reader), 'maxSnippetLines');
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        $style = new ListStyle($listItemType, $bgColor, $itemIcons, $maxSnippetLines);
        $style->setId($reader->getAttribute('id'));
        $style->setTargetId($reader->getAttribute('targetId'));
        $this->mergeUnknown($style->getUnknown(), $unknown);

        return $style;
    }

    private function parseItemIcon(\XMLReader $reader): ItemIcon
    {
        $states = [];
        $href = null;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'state' && $reader->namespaceURI === self::NS_KML) {
                    $states = preg_split('/\s+/', trim(XmlTreeReader::text($reader))) ?: [];
                } elseif ($reader->localName === 'href' && $reader->namespaceURI === self::NS_KML) {
                    // KML ItemIcon carries a direct href.
                    $href = XmlTreeReader::text($reader);
                } elseif ($reader->localName === 'Icon' && $reader->namespaceURI === self::NS_KML) {
                    // Accept the legacy nested Icon spelling for compatibility.
                    $href = $this->parseResourceLink($reader)->getHref();
                } else {
                    XmlTreeReader::skip($reader);
                }
            }
        }

        return new ItemIcon(new Icon(new ResourceLink($href ?? '')), $states);
    }

    /**
     * @param callable(\XMLReader): bool $handler returns true when it consumed the element
     */
    private function parseStyleOperandChildren(\XMLReader $reader, callable $handler): void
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
            if (!$handler($reader)) {
                XmlTreeReader::skip($reader);
            }
        }
    }

    private function mergeUnknown(ExtensionBag $target, ExtensionBag $source): void
    {
        foreach ($source->all() as $element) {
            $target->add($element);
        }
    }

    private function parseExtendedData(\XMLReader $reader): ExtendedData
    {
        $data = [];
        $schemaData = [];
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'Data' && $reader->namespaceURI === self::NS_KML) {
                    $data[] = $this->parseData($reader);
                } elseif ($reader->localName === 'SchemaData' && $reader->namespaceURI === self::NS_KML) {
                    $schemaData[] = $this->parseSchemaData($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        return new ExtendedData($data, $schemaData, $unknown);
    }

    private function parseData(\XMLReader $reader): Data
    {
        $name = $reader->getAttribute('name');
        if ($name === null || trim($name) === '') {
            throw new ParseException('A KML Data element requires a name attribute.');
        }
        $displayName = null;
        $value = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'displayName' && $reader->namespaceURI === self::NS_KML) {
                    $displayName = XmlTreeReader::text($reader);
                } elseif ($reader->localName === 'value' && $reader->namespaceURI === self::NS_KML) {
                    $value = XmlTreeReader::text($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        return new Data($name, $value, $displayName, $unknown);
    }

    private function parseSchemaData(\XMLReader $reader): SchemaData
    {
        $simpleData = [];
        $arrays = [];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'SimpleData' && $reader->namespaceURI === self::NS_KML) {
                    $name = $reader->getAttribute('name');
                    if ($name === null || trim($name) === '') {
                        throw new ParseException('A KML SimpleData element requires a name attribute.');
                    }
                    $simpleData[] = new SimpleData($name, XmlTreeReader::text($reader));
                } elseif ($reader->localName === 'SimpleArrayData' && $this->isCoreNamespace($reader)) {
                    $arrays[] = $this->parseGxSimpleArrayData($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        return new SchemaData($reader->getAttribute('schemaUrl'), $simpleData, $arrays, $unknown);
    }

    private function parseGxSimpleArrayData(\XMLReader $reader): GxSimpleArrayData
    {
        $name = $reader->getAttribute('name');
        if ($name === null || trim($name) === '') {
            throw new ParseException('A gx:SimpleArrayData element requires a name attribute.');
        }
        $values = [];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'value' && $this->isCoreNamespace($reader)) {
                    // KML 2.3 uses core-namespace array values; gx uses gx.
                    $values[] = XmlTreeReader::text($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $data = new GxSimpleArrayData($name, $values);
        $this->mergeUnknown($data->getUnknown(), $unknown);

        return $data;
    }

    private function parseSchema(\XMLReader $reader): Schema
    {
        $fields = [];
        $arrayFields = [];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'SimpleField' && $reader->namespaceURI === self::NS_KML) {
                    $name = $reader->getAttribute('name');
                    if ($name === null || trim($name) === '') {
                        throw new ParseException('A KML SimpleField requires a name attribute.');
                    }
                    $fieldUnknown = new ExtensionBag();
                    $displayName = $reader->getAttribute('displayName');
                    $displayName = $this->parseFieldDisplayName($reader, $fieldUnknown) ?? $displayName;
                    $field = new SimpleField($name, $reader->getAttribute('type'), $displayName);
                    $this->mergeUnknown($field->getUnknown(), $fieldUnknown);
                    $fields[] = $field;
                } elseif ($reader->localName === 'SimpleArrayField' && $this->isCoreNamespace($reader)) {
                    $name = $reader->getAttribute('name');
                    if ($name === null || trim($name) === '') {
                        throw new ParseException('A gx:SimpleArrayField requires a name attribute.');
                    }
                    $fieldUnknown = new ExtensionBag();
                    $displayName = $reader->getAttribute('displayName');
                    $displayName = $this->parseFieldDisplayName($reader, $fieldUnknown) ?? $displayName;
                    $field = new GxSimpleArrayField($name, $reader->getAttribute('type'), $displayName);
                    $this->mergeUnknown($field->getUnknown(), $fieldUnknown);
                    $arrayFields[] = $field;
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $schema = new Schema($reader->getAttribute('id'), $reader->getAttribute('name'), $fields, $arrayFields);
        $this->mergeUnknown($schema->getUnknown(), $unknown);

        return $schema;
    }

    /**
     * Consumes a Schema field element and returns its displayName child, if any.
     * KML defines displayName as a child element; the attribute form is a legacy
     * fallback handled by the caller. Other children are collected in
     * `$unknown` when a bag is given.
     */
    private function parseFieldDisplayName(\XMLReader $reader, ?ExtensionBag &$unknown = null): ?string
    {
        $displayName = null;
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'displayName' && $reader->namespaceURI === self::NS_KML) {
                    $displayName = XmlTreeReader::text($reader);
                } elseif ($unknown !== null) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                } else {
                    XmlTreeReader::skip($reader);
                }
            }
        }

        return $displayName;
    }

    private function parseKmlTime(string $text): \GeoData\Model\Presentation\KmlTime
    {
        try {
            return new \GeoData\Model\Presentation\KmlTime($text);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException($exception->getMessage(), 0, $exception);
        }
    }

    private function parseGxCoord(string $text): GxCoord
    {
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        if (count($parts) < 2) {
            throw new ParseException('A gx:coord needs at least longitude and latitude.');
        }

        return new GxCoord(
            $this->parseFloat($parts[0], 'gx:coord longitude') ?? 0.0,
            $this->parseFloat($parts[1], 'gx:coord latitude') ?? 0.0,
            isset($parts[2]) ? $this->parseFloat($parts[2], 'gx:coord altitude') : null
        );
    }

    private function parseGxAngle(string $text): GxAngle
    {
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        if (count($parts) < 3) {
            throw new ParseException('A gx:angles value needs heading, tilt and roll.');
        }

        return new GxAngle(
            $this->parseFloat($parts[0], 'gx:angles heading') ?? 0.0,
            $this->parseFloat($parts[1], 'gx:angles tilt') ?? 0.0,
            $this->parseFloat($parts[2], 'gx:angles roll') ?? 0.0
        );
    }

    /**
     * @return list<Position>
     */
    private function parseCoordinates(string $text): array
    {
        $positions = [];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $tuple) {
            if ($tuple === '') {
                continue;
            }
            $parts = explode(',', $tuple);
            if (count($parts) < 2) {
                throw new ParseException(sprintf('Invalid KML coordinate tuple "%s".', $tuple));
            }
            $ordinates = [];
            foreach ($parts as $part) {
                $ordinates[] = $this->parseFloat($part, 'coordinate') ?? 0.0;
            }
            try {
                $positions[] = new Position(
                    $ordinates[0],
                    $ordinates[1],
                    array_key_exists(2, $ordinates) ? $ordinates[2] : null,
                    array_slice($ordinates, 3)
                );
            } catch (\InvalidArgumentException $exception) {
                throw new ParseException($exception->getMessage(), 0, $exception);
            }
        }

        return $positions;
    }

    private function parseNetworkLinkControl(\XMLReader $reader): NetworkLinkControl
    {
        $values = [
            'minRefreshPeriod' => null,
            'maxSessionLength' => null,
            'cookie' => null,
            'message' => null,
            'linkName' => null,
            'linkDescription' => null,
            'linkSnippet' => null,
            'linkSnippetMaxLines' => null,
            'expires' => null,
            'update' => null,
        ];
        $unknown = new ExtensionBag();

        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI !== self::NS_KML) {
                    $unknown->add(XmlTreeReader::readElement($reader));
                    continue;
                }
                switch ($reader->localName) {
                    case 'minRefreshPeriod':
                        $values['minRefreshPeriod'] = $this->parseFloat(XmlTreeReader::text($reader), 'minRefreshPeriod');
                        break;                    case 'maxSessionLength':
                        $values['maxSessionLength'] = $this->parseFloat(XmlTreeReader::text($reader), 'maxSessionLength');
                        break;
                    case 'cookie':
                        $values['cookie'] = XmlTreeReader::text($reader);
                        break;
                    case 'message':
                        $values['message'] = XmlTreeReader::text($reader);
                        break;
                    case 'linkName':
                        $values['linkName'] = XmlTreeReader::text($reader);
                        break;
                    case 'linkDescription':
                        $values['linkDescription'] = XmlTreeReader::text($reader);
                        break;
                    case 'linkSnippet':
                        $values['linkSnippet'] = XmlTreeReader::readElement($reader);
                        $maxLines = $reader->getAttribute('maxLines');
                        $values['linkSnippetMaxLines'] = $maxLines === null ? null : $this->parseInt($maxLines, 'linkSnippet maxLines');
                        break;
                    case 'expires':
                        $values['expires'] = $this->parseKmlTime(XmlTreeReader::text($reader));
                        break;
                    case 'Update':
                        $values['update'] = $this->parseUpdate($reader);
                        break;
                    default:
                        $unknown->add(XmlTreeReader::readElement($reader));
                        break;
                }
            }
        }

        return new NetworkLinkControl(
            $values['minRefreshPeriod'],
            $values['maxSessionLength'],
            $values['cookie'],
            $values['message'],
            $values['linkName'],
            $values['linkDescription'],
            $values['linkSnippet'],
            $values['linkSnippetMaxLines'],
            $values['expires'],
            $values['update'],
            $unknown
        );
    }

    private function parseUpdate(\XMLReader $reader): Update
    {
        $targetHref = $reader->getAttribute('targetHref');
        $groups = [];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $name = $reader->localName;
                if ($name === 'targetHref' && $reader->namespaceURI === self::NS_KML) {
                    // KML 2.2 defines targetHref as a child element.
                    $targetHref = XmlTreeReader::text($reader);
                    continue;
                }
                if (($name === 'Change' || $name === 'Create' || $name === 'Delete')
                    && $reader->namespaceURI === self::NS_KML
                ) {
                    $groups[] = $this->parseUpdateGroup($reader, $name);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        return new Update($targetHref, $groups, $unknown);
    }

    private function parseUpdateGroup(\XMLReader $reader, string $kind): UpdateGroup
    {
        $objects = [];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $object = $this->parseObjectElement($reader);
                if ($object !== null) {
                    $objects[] = $object;
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        return new UpdateGroup($kind, $objects, $unknown);
    }

    private function parseObjectElement(\XMLReader $reader): ?\GeoData\Model\Kml\AbstractObject
    {
        if ($reader->namespaceURI === self::NS_KML) {
            switch ($reader->localName) {
                case 'Document':
                    return $this->parseContainer($reader, new KmlDocument($reader->getAttribute('id'), $reader->getAttribute('targetId')));
                case 'Folder':
                    return $this->parseContainer($reader, new Folder($reader->getAttribute('id'), $reader->getAttribute('targetId')));
                case 'Placemark':
                    return $this->parsePlacemark($reader);
                case 'GroundOverlay':
                    return $this->parseGroundOverlay($reader);
                case 'ScreenOverlay':
                    return $this->parseScreenOverlay($reader);
                case 'PhotoOverlay':
                    return $this->parsePhotoOverlay($reader);
                case 'NetworkLink':
                    return $this->parseNetworkLink($reader);
                case 'Style':
                case 'StyleMap':
                    return $this->parseStyleSelector($reader);
                case 'Schema':
                    return $this->parseSchema($reader);
            }
        }
        if ($reader->namespaceURI === self::NS_GX && $reader->localName === 'Tour') {
            return $this->parseTour($reader);
        }

        return null;
    }

    private function parseTour(\XMLReader $reader): Tour
    {
        $tour = new Tour(null, $reader->getAttribute('id'), $reader->getAttribute('targetId'));
        $playlist = null;
        $this->parseFeatureChildren($reader, $tour, function (\XMLReader $reader) use (&$playlist): bool {
            if ($reader->namespaceURI === self::NS_GX && $reader->localName === 'Playlist') {
                $playlist = $this->parsePlaylist($reader);

                return true;
            }

            return false;
        });
        $tour->setPlaylist($playlist);

        return $tour;
    }

    private function parsePlaylist(\XMLReader $reader): Playlist
    {
        $primitives = [];
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                $primitive = $this->parseTourPrimitive($reader);
                if ($primitive !== null) {
                    $primitives[] = $primitive;
                    continue;
                }
                $unknown->add(XmlTreeReader::readElement($reader));
            }
        }

        return new Playlist($primitives, $unknown);
    }

    private function parseTourPrimitive(\XMLReader $reader): ?TourPrimitive
    {
        if ($reader->namespaceURI !== self::NS_GX) {
            return null;
        }

        $id = $reader->getAttribute('id');
        $targetId = $reader->getAttribute('targetId');
        $primitive = null;
        switch ($reader->localName) {
            case 'FlyTo':
                $primitive = $this->parseFlyTo($reader);
                break;
            case 'AnimatedUpdate':
                $primitive = $this->parseAnimatedUpdate($reader);
                break;
            case 'TourControl':
                $primitive = $this->parseTourControl($reader);
                break;
            case 'Wait':
                $primitive = $this->parseWait($reader);
                break;
            case 'SoundCue':
                $primitive = $this->parseSoundCue($reader);
                break;
        }

        if ($primitive !== null) {
            $primitive->setId($id);
            $primitive->setTargetId($targetId);
        }

        return $primitive;
    }

    private function parseFlyTo(\XMLReader $reader): FlyTo
    {
        $duration = null;
        $flyToMode = null;
        $view = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI === self::NS_GX && $reader->localName === 'duration') {
                    $duration = $this->parseFloat(XmlTreeReader::text($reader), 'duration');
                } elseif ($reader->namespaceURI === self::NS_GX && $reader->localName === 'flyToMode') {
                    $flyToMode = trim(XmlTreeReader::text($reader));
                } elseif ($reader->namespaceURI === self::NS_KML
                    && ($reader->localName === 'Camera' || $reader->localName === 'LookAt')
                ) {
                    $view = $this->parseView($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $flyTo = new FlyTo($duration, $flyToMode, $view);
        $this->mergeUnknown($flyTo->getUnknown(), $unknown);

        return $flyTo;
    }

    private function parseAnimatedUpdate(\XMLReader $reader): AnimatedUpdate
    {
        $duration = null;
        $delayedStart = null;
        $update = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->namespaceURI === self::NS_GX && $reader->localName === 'duration') {
                    $duration = $this->parseFloat(XmlTreeReader::text($reader), 'duration');
                } elseif ($reader->namespaceURI === self::NS_GX && $reader->localName === 'delayedStart') {
                    $delayedStart = $this->parseFloat(XmlTreeReader::text($reader), 'delayedStart');
                } elseif ($reader->namespaceURI === self::NS_KML && $reader->localName === 'Update') {
                    $update = $this->parseUpdate($reader);
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $animatedUpdate = new AnimatedUpdate($duration, $delayedStart, $update);
        $this->mergeUnknown($animatedUpdate->getUnknown(), $unknown);

        return $animatedUpdate;
    }

    private function parseTourControl(\XMLReader $reader): TourControl
    {
        $playMode = TourControl::PLAY_PAUSE;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'playMode' && $reader->namespaceURI === self::NS_GX) {
                    $playMode = trim(XmlTreeReader::text($reader));
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $control = new TourControl($playMode);
        $this->mergeUnknown($control->getUnknown(), $unknown);

        return $control;
    }

    private function parseWait(\XMLReader $reader): Wait
    {
        $duration = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'duration' && $reader->namespaceURI === self::NS_GX) {
                    $duration = $this->parseFloat(XmlTreeReader::text($reader), 'duration');
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $wait = new Wait($duration);
        $this->mergeUnknown($wait->getUnknown(), $unknown);

        return $wait;
    }

    private function parseSoundCue(\XMLReader $reader): SoundCue
    {
        $delayedStart = null;
        $href = null;
        $unknown = new ExtensionBag();
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                // gx:SoundCue uses a KML-core href; gx:delayedStart is gx.
                if ($reader->localName === 'href' && $reader->namespaceURI === self::NS_KML) {
                    $href = XmlTreeReader::text($reader);
                } elseif ($reader->localName === 'delayedStart'
                    && ($reader->namespaceURI === self::NS_GX || $reader->namespaceURI === self::NS_KML)
                ) {
                    $delayedStart = $this->parseFloat(XmlTreeReader::text($reader), 'delayedStart');
                } else {
                    $unknown->add(XmlTreeReader::readElement($reader));
                }
            }
        }

        $soundCue = new SoundCue($delayedStart, $href);
        $this->mergeUnknown($soundCue->getUnknown(), $unknown);

        return $soundCue;
    }

    private function parseViewerOptions(\XMLReader $reader): ViewerOptions
    {
        $options = [];
        if (!$reader->isEmptyElement) {
            $depth = $reader->depth;
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                    break;
                }
                if ($reader->nodeType !== \XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->localName === 'option' && $reader->namespaceURI === self::NS_GX) {
                    $type = $reader->getAttribute('type');
                    $name = $reader->getAttribute('name');
                    if ($name === null) {
                        throw new ParseException('A gx:option requires a name attribute.');
                    }
                    $enabledText = $reader->getAttribute('enabled');
                    $value = null;
                    if (!$reader->isEmptyElement) {
                        $optionDepth = $reader->depth;
                        while ($reader->read()) {
                            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $optionDepth) {
                                break;
                            }
                            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->localName === 'value'
                                && $reader->namespaceURI === self::NS_GX
                            ) {
                                $value = XmlTreeReader::text($reader);
                            } elseif ($reader->nodeType === \XMLReader::ELEMENT) {
                                XmlTreeReader::skip($reader);
                            }
                        }
                    }
                    $options[] = new ViewerOption(
                        $type,
                        $name,
                        $value,
                        $enabledText === null ? null : $this->parseBool($enabledText, 'gx:option enabled')
                    );
                    continue;
                }
                XmlTreeReader::skip($reader);
            }
        }

        return new ViewerOptions($options);
    }

    private function parseColor(string $text): ?Color
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }

        try {
            return new Color($trimmed);
        } catch (\InvalidArgumentException $exception) {
            throw new ParseException($exception->getMessage(), 0, $exception);
        }
    }

    private function parseBool(string $text, string $field): ?bool
    {
        $value = strtolower(trim($text));
        if ($value === '1' || $value === 'true') {
            return true;
        }
        if ($value === '0' || $value === 'false') {
            return false;
        }
        if ($value === '') {
            return null;
        }

        throw new ParseException(sprintf('Invalid KML boolean for %s: "%s".', $field, $text));
    }

    private function parseFloat(string $text, string $field): ?float
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }
        if (!is_numeric($trimmed)) {
            throw new ParseException(sprintf('Invalid KML number for %s: "%s".', $field, $text));
        }
        $value = (float) $trimmed;
        if (!is_finite($value)) {
            throw new ParseException(sprintf('KML %s must be finite.', $field));
        }

        return $value;
    }

    private function parseInt(string $text, string $field): ?int
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('/^[+-]?\d+$/', $trimmed) !== 1) {
            throw new ParseException(sprintf('Invalid KML integer for %s: "%s".', $field, $text));
        }

        $negative = str_starts_with($trimmed, '-');
        $digits = ltrim($negative ? substr($trimmed, 1) : ltrim($trimmed, '+'), '0');
        if ($digits === '') {
            $digits = '0';
        }
        $canonical = ($negative && $digits !== '0' ? '-' : '') . $digits;
        $value = (int) $canonical;
        if ((string) $value !== $canonical) {
            throw new ParseException(sprintf('KML integer for %s is outside the supported range: "%s".', $field, $text));
        }

        return $value;
    }

    private function assertDocumentEnd(\XMLReader $reader): void
    {
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                throw new ParseException('Unexpected content after the KML root element.');
            }
            if (
                ($reader->nodeType === \XMLReader::TEXT || $reader->nodeType === \XMLReader::CDATA)
                && trim($reader->value) !== ''
            ) {
                throw new ParseException('Unexpected text after the KML root element.');
            }
        }

        $error = libxml_get_last_error();
        if ($error !== false && $error->level >= LIBXML_ERR_ERROR) {
            throw new ParseException('Malformed KML document: ' . trim($error->message));
        }
    }
}
