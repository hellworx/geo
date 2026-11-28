<?php

namespace GeoData\KML;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Exception\RuntimeException;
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
use GeoData\Model\Extension\XmlTreeWriter;
use GeoData\Model\Geometry\Position;
use GeoData\Model\Kml\AbstractContainer;
use GeoData\Model\Kml\AbstractFeature;
use GeoData\Model\Kml\AbstractObject;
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
use GeoData\Model\Kml\ViewerOptions;
use GeoData\Model\Kml\Wait;
use GeoData\Model\Presentation\AbstractView;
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
use GeoData\Model\Presentation\Lod;
use GeoData\Model\Presentation\LookAt;
use GeoData\Model\Presentation\PlacedModel;
use GeoData\Model\Presentation\PolyStyle;
use GeoData\Model\Presentation\Region;
use GeoData\Model\Presentation\ResourceLink;
use GeoData\Model\Presentation\Style;
use GeoData\Model\Presentation\StyleMap;
use GeoData\Model\Presentation\StyleOperand;
use GeoData\Model\Presentation\StyleSelector;
use GeoData\Model\Presentation\TimePrimitive;
use GeoData\Model\Presentation\TimeSpan;
use GeoData\Model\Presentation\TimeStamp;
use GeoData\Model\Presentation\Vec2;
use GeoData\Model\Presentation\ViewVolume;
use GeoData\WriterInterface;

/**
 * XMLWriter based KML 2.2/2.3 writer.
 *
 * Typed objects are written in schema order. Preserved foreign markup is
 * written from its extension bags without injected indentation, so mixed
 * content stays byte-for-byte meaningful.
 */
final class KMLWriter implements WriterInterface
{
    public const NS_KML = KMLReader::NS_KML;
    public const NS_GX = KMLReader::NS_GX;
    public const NS_ATOM = KMLReader::NS_ATOM;
    public const NS_XAL = KMLReader::NS_XAL;

    private ?\XMLWriter $writer = null;
    private ?XmlTreeWriter $tree = null;
    private bool $memory = false;

    public function writeFile(Document $document, string $path): void
    {
        $this->openFile($document, $path);
        $this->writeDocument($document);
        $this->finish();
    }

    public function writeString(Document $document): string
    {
        $this->openMemory($document);
        $this->writeDocument($document);
        $output = $this->finish();

        return (string) $output;
    }

    private function openMemory(Document $document): void
    {
        $writer = new \XMLWriter();
        if (!$writer->openMemory()) {
            throw new RuntimeException('Unable to open the KML memory writer.');
        }
        $this->writer = $writer;
        $this->memory = true;
        $this->prepare($document);
    }

    private function openFile(Document $document, string $path): void
    {
        if (is_dir($path)) {
            throw new InvalidArgumentException(sprintf('Cannot write KML to the directory "%s".', $path));
        }
        $writer = new \XMLWriter();
        if (!@$writer->openURI($path)) {
            throw new RuntimeException(sprintf('Unable to open KML file "%s" for writing.', $path));
        }
        $this->writer = $writer;
        $this->memory = false;
        $this->prepare($document);
    }

    private function prepare(Document $document): void
    {
        $root = $document->getKml();
        if ($root === null) {
            throw new InvalidArgumentException('A KML document requires a KmlRoot; build one before writing.');
        }

        $this->tree = new XmlTreeWriter([
            self::NS_KML => '',
            self::NS_GX => 'gx',
            self::NS_ATOM => 'atom',
            self::NS_XAL => 'xal',
        ]);

        $writer = $this->requireWriter();
        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('kml');

        $namespaces = $root->getNamespaces();
        $namespaces[''] = self::NS_KML;
        $hasGx = false;
        foreach ($namespaces as $prefix => $namespace) {
            if ($namespace === self::NS_GX && $prefix === 'gx') {
                $hasGx = true;
            }
        }
        if (!$hasGx) {
            $namespaces['gx'] = self::NS_GX;
        }
        foreach ($namespaces as $prefix => $namespace) {
            $this->assertValidString($namespace, 'namespace URI');
            $writer->writeAttribute($prefix === '' ? 'xmlns' : 'xmlns:' . $prefix, $namespace);
        }

        if ($root->getHint() !== null) {
            $this->assertValidString($root->getHint(), 'hint');
            $writer->writeAttribute('hint', $root->getHint());
        }
        foreach ($root->getAttributes() as $name => $value) {
            $this->assertValidString($value, 'root attribute');
            $writer->writeAttribute($name, $value);
        }
    }

    private function writeDocument(Document $document): void
    {
        $root = $document->getKml();
        if ($root === null) {
            throw new InvalidArgumentException('A KML document requires a KmlRoot; build one before writing.');
        }

        if ($root->getNetworkLinkControl() !== null) {
            $this->writeNetworkLinkControl($root->getNetworkLinkControl());
        }
        $features = $root->getFeatures();
        if (count($features) > 1) {
            throw new InvalidArgumentException('A KML document allows at most one root feature.');
        }
        foreach ($features as $feature) {
            $this->writeFeature($feature);
        }
        $this->writeUnknownChildren($root->getUnknown());
    }

    private function finish(): ?string
    {
        $writer = $this->requireWriter();
        $writer->endElement();
        if (!$writer->endDocument()) {
            $this->writer = null;
            $this->tree = null;
            throw new RuntimeException('Unable to finish the KML document.');
        }
        $output = null;
        if ($this->memory) {
            $output = $writer->outputMemory(true);
        } else {
            $flushed = (int) $writer->flush();
            if ($flushed < 0) {
                $this->writer = null;
                $this->tree = null;
                throw new RuntimeException('Unable to write the KML document: the output sink failed.');
            }
        }
        $this->writer = null;
        $this->tree = null;

        return $output;
    }

    private function writeFeature(AbstractFeature $feature): void
    {
        if ($feature instanceof KmlDocument) {
            $this->writeContainer('Document', $feature);
            return;
        }
        if ($feature instanceof Folder) {
            $this->writeContainer('Folder', $feature);
            return;
        }
        if ($feature instanceof Placemark) {
            $this->writePlacemark($feature);
            return;
        }
        if ($feature instanceof GroundOverlay) {
            $this->writeGroundOverlay($feature);
            return;
        }
        if ($feature instanceof ScreenOverlay) {
            $this->writeScreenOverlay($feature);
            return;
        }
        if ($feature instanceof PhotoOverlay) {
            $this->writePhotoOverlay($feature);
            return;
        }
        if ($feature instanceof NetworkLink) {
            $this->writeNetworkLink($feature);
            return;
        }
        if ($feature instanceof Tour) {
            $this->writeTour($feature);
            return;
        }

        throw new InvalidArgumentException(sprintf('Unsupported KML feature class "%s".', get_class($feature)));
    }

    private function writeContainer(string $element, AbstractContainer $container): void
    {
        $writer = $this->startObject($element, $container);
        // Style selectors, Region and ExtendedData come from AbstractFeature and
        // must precede Document's Schema children, which precede the features.
        $this->writeCommonFields($container, true);
        if ($container->getStyle() !== null) {
            $this->writeStyleSelector($container->getStyle());
        }
        foreach ($container->getStyles() as $style) {
            $this->writeStyleSelector($style);
        }
        $this->writeRegionAndExtendedData($container);
        foreach ($container->getSchemas() as $schema) {
            $this->writeSchema($schema);
        }
        foreach ($container->getTours() as $tour) {
            $this->writeTour($tour);
        }
        foreach ($container->getFeatures() as $feature) {
            $this->writeFeature($feature);
        }
        $this->writeUnknownChildren($container->getUnknown());
        $writer->endElement();
    }

    private function writePlacemark(Placemark $placemark): void
    {
        $writer = $this->startObject('Placemark', $placemark);
        $this->writeCommonFields($placemark);
        if ($placemark->getGeometry() !== null) {
            $this->writeGeometry($placemark->getGeometry());
        }
        $this->writeUnknownChildren($placemark->getUnknown());
        $writer->endElement();
    }

    private function writeGroundOverlay(GroundOverlay $overlay): void
    {
        $writer = $this->startObject('GroundOverlay', $overlay);
        $this->writeCommonFields($overlay);
        if ($overlay->getColor() !== null) {
            $this->writeColor('color', $overlay->getColor());
        }
        $this->writeInt('drawOrder', $overlay->getDrawOrder());
        if ($overlay->getIcon() !== null) {
            $this->writeResourceLink('Icon', $overlay->getIcon());
        }
        $this->writeNumber('altitude', $overlay->getAltitude());
        $this->writeElementText('altitudeMode', $overlay->getAltitudeMode());
        if ($overlay->getLatLonBox() !== null) {
            $this->writeLatLonBox($overlay->getLatLonBox());
        }
        if ($overlay->getLatLonQuad() !== null) {
            $this->writeGeometry($overlay->getLatLonQuad());
        }
        $this->writeUnknownChildren($overlay->getUnknown());
        $writer->endElement();
    }

    private function writeScreenOverlay(ScreenOverlay $overlay): void
    {
        $writer = $this->startObject('ScreenOverlay', $overlay);
        $this->writeCommonFields($overlay);
        if ($overlay->getColor() !== null) {
            $this->writeColor('color', $overlay->getColor());
        }
        $this->writeInt('drawOrder', $overlay->getDrawOrder());
        if ($overlay->getIcon() !== null) {
            $this->writeResourceLink('Icon', $overlay->getIcon());
        }
        if ($overlay->getOverlayXY() !== null) {
            $this->writeVec2('overlayXY', $overlay->getOverlayXY());
        }
        if ($overlay->getScreenXY() !== null) {
            $this->writeVec2('screenXY', $overlay->getScreenXY());
        }
        if ($overlay->getRotationXY() !== null) {
            $this->writeVec2('rotationXY', $overlay->getRotationXY());
        }
        if ($overlay->getSize() !== null) {
            $this->writeVec2('size', $overlay->getSize());
        }
        $this->writeNumber('rotation', $overlay->getRotation());
        $this->writeUnknownChildren($overlay->getUnknown());
        $writer->endElement();
    }

    private function writePhotoOverlay(PhotoOverlay $overlay): void
    {
        $writer = $this->startObject('PhotoOverlay', $overlay);
        $this->writeCommonFields($overlay);
        if ($overlay->getIcon() !== null) {
            $this->writeResourceLink('Icon', $overlay->getIcon());
        }
        $this->writeNumber('rotation', $overlay->getRotation());
        if ($overlay->getViewVolume() !== null) {
            $this->writeViewVolume($overlay->getViewVolume());
        }
        if ($overlay->getImagePyramid() !== null) {
            $this->writeImagePyramid($overlay->getImagePyramid());
        }
        if ($overlay->getPoint() !== null) {
            $this->writeGeometry($overlay->getPoint());
        }
        $this->writeElementText('shape', $overlay->getShape());
        $this->writeUnknownChildren($overlay->getUnknown());
        $writer->endElement();
    }

    private function writeNetworkLink(NetworkLink $networkLink): void
    {
        $writer = $this->startObject('NetworkLink', $networkLink);
        $this->writeCommonFields($networkLink);
        $this->writeBool('refreshVisibility', $networkLink->getRefreshVisibility());
        $this->writeBool('flyToView', $networkLink->getFlyToView());
        if ($networkLink->getLink() !== null) {
            $this->writeResourceLink('Link', $networkLink->getLink());
        }
        $this->writeUnknownChildren($networkLink->getUnknown());
        $writer->endElement();
    }

    private function startObject(string $element, AbstractObject|StyleOperand $object): \XMLWriter
    {
        $writer = $this->requireWriter();
        $writer->startElement($element);
        if ($object->getId() !== null) {
            $this->assertValidString($object->getId(), 'id');
            $writer->writeAttribute('id', $object->getId());
        }
        if ($object->getTargetId() !== null) {
            $this->assertValidString($object->getTargetId(), 'targetId');
            $writer->writeAttribute('targetId', $object->getTargetId());
        }

        return $writer;
    }

    private function writeCommonFields(AbstractFeature $feature, bool $deferTail = false): void
    {
        $this->writeElementText('name', $feature->getName());
        $this->writeBool('visibility', $feature->getVisibility());
        $this->writeBool('open', $feature->getOpen());
        if ($feature->getAtomAuthor() !== null) {
            $this->writePreservedElement($feature->getAtomAuthor());
        }
        if ($feature->getAtomLink() !== null) {
            $this->writePreservedElement($feature->getAtomLink());
        }
        $this->writeElementText('address', $feature->getAddress());
        if ($feature->getAddressDetails() !== null) {
            $this->writePreservedElement($feature->getAddressDetails());
        }
        $this->writeElementText('phoneNumber', $feature->getPhoneNumber());
        if ($feature->getSnippet() !== null) {
            $writer = $this->requireWriter();
            $writer->startElement('Snippet');
            if ($feature->getSnippetMaxLines() !== null) {
                $writer->writeAttribute('maxLines', (string) $feature->getSnippetMaxLines());
            }
            $this->assertValidString($feature->getSnippet(), 'Snippet');
            $writer->text($feature->getSnippet());
            $writer->endElement();
        }
        if ($feature->getDescription() !== null) {
            $this->writeMixedElement('description', $feature->getDescription());
        }
        if ($feature->getView() !== null) {
            $this->writeView($feature->getView());
        }
        if ($feature->getTimePrimitive() !== null) {
            $this->writeTimePrimitive($feature->getTimePrimitive());
        }
        $this->writeElementText('styleUrl', $feature->getStyleUrl());
        if ($deferTail) {
            return;
        }
        $styles = $feature->getStyles();
        if ($styles === [] && $feature->getStyle() !== null) {
            $styles = [$feature->getStyle()];
        }
        foreach ($styles as $style) {
            $this->writeStyleSelector($style);
        }
        $this->writeRegionAndExtendedData($feature);
    }

    private function writeRegionAndExtendedData(AbstractFeature $feature): void
    {
        if ($feature->getRegion() !== null) {
            $this->writeRegion($feature->getRegion());
        }
        if ($feature->getExtendedData() !== null) {
            $this->writeExtendedData($feature->getExtendedData());
        }
    }

    private function writeGeometry(AbstractGeometry $geometry): void
    {
        if ($geometry instanceof Point) {
            $this->writePoint($geometry);
            return;
        }
        if ($geometry instanceof LineString) {
            $this->writeLineString('LineString', $geometry);
            return;
        }
        if ($geometry instanceof LinearRing) {
            $this->writeLineString('LinearRing', $geometry);
            return;
        }
        if ($geometry instanceof Polygon) {
            $this->writePolygon($geometry);
            return;
        }
        if ($geometry instanceof MultiGeometry) {
            $writer = $this->startObject('MultiGeometry', $geometry);
            foreach ($geometry->getGeometries() as $child) {
                $this->writeGeometry($child);
            }
            $this->writeUnknownChildren($geometry->getUnknown());
            $writer->endElement();
            return;
        }
        if ($geometry instanceof KmlModel) {
            $this->writePlacedModel($geometry);
            return;
        }
        if ($geometry instanceof GxTrack) {
            $this->writeGxTrack($geometry);
            return;
        }
        if ($geometry instanceof GxMultiTrack) {
            $this->writeGxMultiTrack($geometry);
            return;
        }
        if ($geometry instanceof GxLatLonQuad) {
            $this->writeGxLatLonQuad($geometry);
            return;
        }

        throw new InvalidArgumentException(sprintf('Unsupported KML geometry class "%s".', get_class($geometry)));
    }

    private function writePoint(Point $point): void
    {
        $writer = $this->startObject('Point', $point);
        $this->writeBool('extrude', $point->getExtrude());
        $this->writeAltitudeMode($point->getAltitudeMode(), $point->getAltitudeModeNamespace());
        $this->writeCoordinates([$point->getPosition()]);
        $this->writeUnknownChildren($point->getUnknown());
        $writer->endElement();
    }

    private function writeLineString(string $element, LineString|LinearRing $line): void
    {
        $writer = $this->startObject($element, $line);
        $this->writeBool('extrude', $line->getExtrude());
        $this->writeBool('tessellate', $line->getTessellate());
        $this->writeAltitudeMode($line->getAltitudeMode(), $line->getAltitudeModeNamespace());
        $this->writeCoordinates($line->getPositions());
        $this->writeUnknownChildren($line->getUnknown());
        $writer->endElement();
    }

    private function writePolygon(Polygon $polygon): void
    {
        $writer = $this->startObject('Polygon', $polygon);
        $this->writeBool('extrude', $polygon->getExtrude());
        $this->writeBool('tessellate', $polygon->getTessellate());
        $this->writeAltitudeMode($polygon->getAltitudeMode(), $polygon->getAltitudeModeNamespace());
        if ($polygon->getOuterBoundary() !== null) {
            $writer->startElement('outerBoundaryIs');
            $this->writeLineString('LinearRing', $polygon->getOuterBoundary());
            $writer->endElement();
        }
        foreach ($polygon->getInnerBoundaries() as $inner) {
            $writer->startElement('innerBoundaryIs');
            $this->writeLineString('LinearRing', $inner);
            $writer->endElement();
        }
        $this->writeUnknownChildren($polygon->getUnknown());
        $writer->endElement();
    }

    private function writePlacedModel(KmlModel $model): void
    {
        $writer = $this->startObject('Model', $model);
        $placed = $model->getModel();
        if ($placed !== null) {
            $this->writeElementText('altitudeMode', $placed->getAltitudeMode());
            if ($placed->getLocation() !== null) {
                $location = $placed->getLocation();
                $writer->startElement('Location');
                $this->writeNumber('longitude', $location->getLongitude());
                $this->writeNumber('latitude', $location->getLatitude());
                $this->writeNumber('altitude', $location->getAltitude());
                $writer->endElement();
            }
            if ($placed->getOrientation() !== null) {
                $orientation = $placed->getOrientation();
                $writer->startElement('Orientation');
                $this->writeNumber('heading', $orientation->getHeading());
                $this->writeNumber('tilt', $orientation->getTilt());
                $this->writeNumber('roll', $orientation->getRoll());
                $writer->endElement();
            }
            if ($placed->getScale() !== null) {
                $scale = $placed->getScale();
                $writer->startElement('Scale');
                $this->writeNumber('x', $scale->getX());
                $this->writeNumber('y', $scale->getY());
                $this->writeNumber('z', $scale->getZ());
                $writer->endElement();
            }
            if ($placed->getLink() !== null) {
                $this->writeResourceLink('Link', $placed->getLink());
            }
            $this->writeUnknownChildren($placed->getUnknown());
        }
        $this->writeUnknownChildren($model->getUnknown());
        $writer->endElement();
    }

    private function writeGxTrack(GxTrack $track): void
    {
        $writer = $this->startObject('gx:Track', $track);
        $this->writeBool('extrude', $track->getExtrude());
        $this->writeBool('tessellate', $track->getTessellate());
        $this->writeAltitudeMode($track->getAltitudeMode(), $track->getAltitudeModeNamespace());
        foreach ($track->getWhens() as $when) {
            $this->writeElementText('when', $when->getText());
        }
        foreach ($track->getCoords() as $coord) {
            $writer->startElement('gx:coord');
            $writer->text($this->gxCoordText($coord));
            $writer->endElement();
        }
        foreach ($track->getAngles() as $angle) {
            $writer->startElement('gx:angles');
            $writer->text($this->gxAngleText($angle));
            $writer->endElement();
        }
        if ($track->getModel() !== null) {
            $this->writeGeometry($track->getModel());
        }
        if ($track->getExtendedData() !== null) {
            $this->writeExtendedData($track->getExtendedData());
        }
        $this->writeUnknownChildren($track->getUnknown());
        $writer->endElement();
    }

    private function writeGxMultiTrack(GxMultiTrack $multiTrack): void
    {
        $writer = $this->startObject('gx:MultiTrack', $multiTrack);
        $this->writeElementText('altitudeMode', $multiTrack->getAltitudeMode());
        $this->writeBool('gx:interpolate', $multiTrack->getInterpolate());
        foreach ($multiTrack->getTracks() as $track) {
            $this->writeGxTrack($track);
        }
        $this->writeUnknownChildren($multiTrack->getUnknown());
        $writer->endElement();
    }

    private function writeGxLatLonQuad(GxLatLonQuad $quad): void
    {
        $writer = $this->startObject('gx:LatLonQuad', $quad);
        $this->writeCoordinates($quad->getPositions());
        $this->writeUnknownChildren($quad->getUnknown());
        $writer->endElement();
    }

    private function gxCoordText(GxCoord $coord): string
    {
        $parts = [$this->number($coord->getLongitude()), $this->number($coord->getLatitude())];
        if ($coord->getAltitude() !== null) {
            $parts[] = $this->number($coord->getAltitude());
        }

        return implode(' ', $parts);
    }

    private function gxAngleText(GxAngle $angle): string
    {
        return implode(' ', [
            $this->number($angle->getHeading()),
            $this->number($angle->getTilt()),
            $this->number($angle->getRoll()),
        ]);
    }

    private function writeAltitudeMode(?string $mode, string $namespace): void
    {
        if ($mode === null) {
            return;
        }
        if ($namespace === self::NS_GX) {
            $this->writeElementText('gx:altitudeMode', $mode);
            return;
        }
        $this->writeElementText('altitudeMode', $mode);
    }

    /**
     * @param array<int, Position> $positions
     */
    private function writeCoordinates(array $positions): void
    {
        $writer = $this->requireWriter();
        $tuples = [];
        foreach ($positions as $position) {
            $tuple = $this->number($position->getLongitude()) . ',' . $this->number($position->getLatitude());
            if ($position->getAltitude() !== null) {
                $tuple .= ',' . $this->number($position->getAltitude());
                foreach ($position->getAdditional() as $ordinate) {
                    $tuple .= ',' . $this->number($ordinate);
                }
            }
            $tuples[] = $tuple;
        }
        $writer->writeElement('coordinates', implode(' ', $tuples));
    }

    private function writeTimePrimitive(TimePrimitive $time): void
    {
        $writer = $this->requireWriter();
        $isGx = $time->getNamespace() === self::NS_GX;
        $name = ($isGx ? 'gx:' : '') . $time->getElementName();
        $writer->startElement($name);
        if ($time->getId() !== null) {
            $this->assertValidString($time->getId(), 'id');
            $writer->writeAttribute('id', $time->getId());
        }
        if ($time->getTargetId() !== null) {
            $this->assertValidString($time->getTargetId(), 'targetId');
            $writer->writeAttribute('targetId', $time->getTargetId());
        }
        if ($time instanceof TimeStamp) {
            $this->writeElementText('when', $time->getWhen()->getText());
        } elseif ($time instanceof TimeSpan) {
            if ($time->getBegin() !== null) {
                $this->writeElementText('begin', $time->getBegin()->getText());
            }
            if ($time->getEnd() !== null) {
                $this->writeElementText('end', $time->getEnd()->getText());
            }
        }
        $this->writeUnknownChildren($time->getUnknown());
        $writer->endElement();
    }

    private function writeView(AbstractView $view): void
    {
        $writer = $this->requireWriter();
        $writer->startElement($view->getElementName());
        if ($view->getId() !== null) {
            $this->assertValidString($view->getId(), 'id');
            $writer->writeAttribute('id', $view->getId());
        }
        if ($view->getTargetId() !== null) {
            $this->assertValidString($view->getTargetId(), 'targetId');
            $writer->writeAttribute('targetId', $view->getTargetId());
        }
        if ($view->getTimePrimitive() !== null) {
            $this->writeTimePrimitive($view->getTimePrimitive());
        }
        // gx:ViewerOptions substitutes AbstractViewObjectExtensionGroup, so it
        // precedes the Longitude/Latitude/... fields of Camera and LookAt.
        if ($view->getViewerOptions() !== null) {
            $this->writeViewerOptions($view->getViewerOptions());
        }
        if ($view instanceof Camera) {
            $this->writeNumber('longitude', $view->getLongitude());
            $this->writeNumber('latitude', $view->getLatitude());
            $this->writeNumber('altitude', $view->getAltitude());
            $this->writeNumber('heading', $view->getHeading());
            $this->writeNumber('tilt', $view->getTilt());
            $this->writeNumber('roll', $view->getRoll());
            $this->writeAltitudeMode($view->getAltitudeMode(), $view->getAltitudeModeNamespace());
        } elseif ($view instanceof LookAt) {
            $this->writeNumber('longitude', $view->getLongitude());
            $this->writeNumber('latitude', $view->getLatitude());
            $this->writeNumber('altitude', $view->getAltitude());
            $this->writeNumber('heading', $view->getHeading());
            $this->writeNumber('tilt', $view->getTilt());
            $this->writeNumber('range', $view->getRange());
            $this->writeAltitudeMode($view->getAltitudeMode(), $view->getAltitudeModeNamespace());
        }
        $this->writeUnknownChildren($view->getUnknown());
        $writer->endElement();
    }

    private function writeRegion(Region $region): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('Region');
        if ($region->getLatLonAltBox() !== null) {
            $box = $region->getLatLonAltBox();
            $writer->startElement('LatLonAltBox');
            $this->writeNumber('north', $box->getNorth());
            $this->writeNumber('south', $box->getSouth());
            $this->writeNumber('east', $box->getEast());
            $this->writeNumber('west', $box->getWest());
            $this->writeNumber('minAltitude', $box->getMinAltitude());
            $this->writeNumber('maxAltitude', $box->getMaxAltitude());
            $this->writeElementText('altitudeMode', $box->getAltitudeMode());
            $this->writeUnknownChildren($box->getUnknown());
            $writer->endElement();
        }
        if ($region->getLod() !== null) {
            $lod = $region->getLod();
            $writer->startElement('Lod');
            $this->writeNumber('minLodPixels', $lod->getMinLodPixels());
            $this->writeNumber('maxLodPixels', $lod->getMaxLodPixels());
            $this->writeNumber('minFadeExtent', $lod->getMinFadeExtent());
            $this->writeNumber('maxFadeExtent', $lod->getMaxFadeExtent());
            $this->writeUnknownChildren($lod->getUnknown());
            $writer->endElement();
        }
        $this->writeUnknownChildren($region->getUnknown());
        $writer->endElement();
    }

    private function writeLatLonBox(LatLonBox $box): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('LatLonBox');
        $this->writeNumber('north', $box->getNorth());
        $this->writeNumber('south', $box->getSouth());
        $this->writeNumber('east', $box->getEast());
        $this->writeNumber('west', $box->getWest());
        $this->writeNumber('rotation', $box->getRotation());
        $this->writeUnknownChildren($box->getUnknown());
        $writer->endElement();
    }

    private function writeVec2(string $element, Vec2 $vec): void
    {
        $writer = $this->requireWriter();
        $writer->startElement($element);
        $writer->writeAttribute('x', $this->number($vec->getX()));
        $writer->writeAttribute('y', $this->number($vec->getY()));
        $writer->writeAttribute('xunits', $vec->getXUnits());
        $writer->writeAttribute('yunits', $vec->getYUnits());
        $writer->endElement();
    }

    private function writeViewVolume(ViewVolume $volume): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('ViewVolume');
        $this->writeNumber('leftFov', $volume->getLeftFov());
        $this->writeNumber('rightFov', $volume->getRightFov());
        $this->writeNumber('bottomFov', $volume->getBottomFov());
        $this->writeNumber('topFov', $volume->getTopFov());
        $this->writeNumber('near', $volume->getNear());
        $writer->endElement();
    }

    private function writeImagePyramid(ImagePyramid $pyramid): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('ImagePyramid');
        $this->writeInt('tileSize', $pyramid->getTileSize());
        $this->writeInt('maxWidth', $pyramid->getMaxWidth());
        $this->writeInt('maxHeight', $pyramid->getMaxHeight());
        $this->writeElementText('gridOrigin', $pyramid->getGridOrigin());
        $writer->endElement();
    }

    private function writeResourceLink(string $element, ResourceLink $link): void
    {
        $writer = $this->requireWriter();
        $writer->startElement($element);
        if ($link->getId() !== null) {
            $this->assertValidString($link->getId(), 'Link id');
            $writer->writeAttribute('id', $link->getId());
        }
        if ($link->getTargetId() !== null) {
            $this->assertValidString($link->getTargetId(), 'Link targetId');
            $writer->writeAttribute('targetId', $link->getTargetId());
        }
        $this->writeElementText('href', $link->getHref());
        $this->writeElementText('refreshMode', $link->getRefreshMode());
        // The model uses 4.0 as the KML default, so emit the interval when it is
        // explicit (non-default) or its mode is present; never just drop it.
        if ($link->getRefreshMode() !== null || $link->getRefreshInterval() !== 4.0) {
            $this->writeNumber('refreshInterval', $link->getRefreshInterval());
        }
        $this->writeElementText('viewRefreshMode', $link->getViewRefreshMode());
        if ($link->getViewRefreshMode() !== null || $link->getViewRefreshTime() !== 4.0) {
            $this->writeNumber('viewRefreshTime', $link->getViewRefreshTime());
        }
        $this->writeNumber('viewBoundScale', $link->getViewBoundScale());
        $this->writeElementText('viewFormat', $link->getViewFormat());
        $this->writeElementText('httpQuery', $link->getHttpQuery());
        $this->writeInt('gx:x', $link->getGxX());
        $this->writeInt('gx:y', $link->getGxY());
        $this->writeInt('gx:w', $link->getGxW());
        $this->writeInt('gx:h', $link->getGxH());
        $this->writeUnknownChildren($link->getUnknown());
        $writer->endElement();
    }

    private function writeStyleSelector(StyleSelector $selector): void
    {
        if ($selector instanceof StyleMap) {
            $this->writeStyleMap($selector);
            return;
        }
        if ($selector instanceof Style) {
            $this->writeStyle($selector);
            return;
        }

        throw new InvalidArgumentException(sprintf('Unsupported KML style selector "%s".', get_class($selector)));
    }

    private function writeStyle(Style $style): void
    {
        $writer = $this->startObject('Style', $style);
        $this->writeElementText('styleUrl', $style->getStyleUrl());
        foreach ($style->getOperands() as $operand) {
            $this->writeStyleOperand($operand);
        }
        $this->writeUnknownChildren($style->getUnknown());
        $writer->endElement();
    }

    private function writeStyleMap(StyleMap $styleMap): void
    {
        $writer = $this->startObject('StyleMap', $styleMap);
        foreach ($styleMap->getPairs() as $pair) {
            $writer->startElement('Pair');
            $this->writeElementText('key', $pair->getKey());
            if ($pair->getStyleUrl() !== null) {
                $this->writeElementText('styleUrl', $pair->getStyleUrl());
            }
            if ($pair->getStyleSelector() !== null) {
                $this->writeStyleSelector($pair->getStyleSelector());
            }
            $this->writeUnknownChildren($pair->getUnknown());
            $writer->endElement();
        }
        $this->writeUnknownChildren($styleMap->getUnknown());
        $writer->endElement();
    }

    private function writeStyleOperand(StyleOperand $operand): void
    {
        if ($operand instanceof IconStyle) {
            $writer = $this->startObject('IconStyle', $operand);
            if ($operand->getColor() !== null) {
                $this->writeColor('color', $operand->getColor());
            }
            $this->writeColorMode($operand);
            $this->writeNumber('scale', $operand->getScale());
            $this->writeNumber('heading', $operand->getHeading());
            if ($operand->getIcon() !== null) {
                $this->writeResourceLink('Icon', $operand->getIcon()->getLink());
            }
            if ($operand->getHotSpot() !== null) {
                $this->writeHotSpot($operand->getHotSpot());
            }
            $this->writeUnknownChildren($operand->getUnknown());
            $writer->endElement();
            return;
        }

        if ($operand instanceof LabelStyle) {
            $writer = $this->startObject('LabelStyle', $operand);
            if ($operand->getColor() !== null) {
                $this->writeColor('color', $operand->getColor());
            }
            $this->writeColorMode($operand);
            $this->writeNumber('scale', $operand->getScale());
            $this->writeUnknownChildren($operand->getUnknown());
            $writer->endElement();
            return;
        }

        if ($operand instanceof LineStyle) {
            $writer = $this->startObject('LineStyle', $operand);
            if ($operand->getColor() !== null) {
                $this->writeColor('color', $operand->getColor());
            }
            $this->writeColorMode($operand);
            $this->writeNumber('width', $operand->getWidth());
            if ($operand->getOuterColor() !== null) {
                $this->writeColor('gx:outerColor', $operand->getOuterColor());
            }
            $this->writeNumber('gx:outerWidth', $operand->getOuterWidth());
            $this->writeNumber('gx:physicalWidth', $operand->getPhysicalWidth());
            $this->writeBool('gx:labelVisibility', $operand->getLabelVisibility());
            $this->writeUnknownChildren($operand->getUnknown());
            $writer->endElement();
            return;
        }

        if ($operand instanceof PolyStyle) {
            $writer = $this->startObject('PolyStyle', $operand);
            if ($operand->getColor() !== null) {
                $this->writeColor('color', $operand->getColor());
            }
            $this->writeColorMode($operand);
            $this->writeBool('fill', $operand->getFill());
            $this->writeBool('outline', $operand->getOutline());
            $this->writeUnknownChildren($operand->getUnknown());
            $writer->endElement();
            return;
        }

        if ($operand instanceof BalloonStyle) {
            $writer = $this->startObject('BalloonStyle', $operand);
            if ($operand->getBgColor() !== null) {
                $this->writeColor('bgColor', $operand->getBgColor());
            }
            if ($operand->getTextColor() !== null) {
                $this->writeColor('textColor', $operand->getTextColor());
            }
            if ($operand->getText() !== null) {
                $this->writeMixedElement('text', $operand->getText());
            }
            $this->writeElementText('displayMode', $operand->getDisplayMode());
            $this->writeUnknownChildren($operand->getUnknown());
            $writer->endElement();
            return;
        }

        if ($operand instanceof ListStyle) {
            $writer = $this->startObject('ListStyle', $operand);
            $this->writeElementText('listItemType', $operand->getListItemType());
            if ($operand->getBgColor() !== null) {
                $this->writeColor('bgColor', $operand->getBgColor());
            }
            foreach ($operand->getItemIcons() as $itemIcon) {
                $this->writeItemIcon($itemIcon);
            }
            $this->writeInt('maxSnippetLines', $operand->getMaxSnippetLines());
            $this->writeUnknownChildren($operand->getUnknown());
            $writer->endElement();
            return;
        }

        throw new InvalidArgumentException(sprintf('Unsupported KML style operand "%s".', get_class($operand)));
    }

    private function writeColorMode(StyleOperand $operand): void
    {
        if ($operand instanceof IconStyle || $operand instanceof LabelStyle || $operand instanceof LineStyle || $operand instanceof PolyStyle) {
            $this->writeElementText('colorMode', $operand->getColorMode());
        }
    }

    private function writeItemIcon(ItemIcon $itemIcon): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('ItemIcon');
        $this->writeElementText('state', $itemIcon->getStates() === [] ? null : implode(' ', $itemIcon->getStates()));
        // KML ItemIcon carries a direct href, not a nested Icon element.
        $this->writeElementText('href', $itemIcon->getIcon()->getLink()->getHref());
        $writer->endElement();
    }

    private function writeHotSpot(HotSpot $hotSpot): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('hotSpot');
        $writer->writeAttribute('x', $this->number($hotSpot->getX()));
        $writer->writeAttribute('y', $this->number($hotSpot->getY()));
        $writer->writeAttribute('xunits', $hotSpot->getXUnits());
        $writer->writeAttribute('yunits', $hotSpot->getYUnits());
        $writer->endElement();
    }

    private function writeColor(string $element, Color $color): void
    {
        $value = $color->getValue();
        if (!$color->hasAlpha()) {
            // Six-digit web colours are accepted as input but KML requires
            // aabbggrr, so emit an opaque equivalent.
            $value = Color::fromRgba($color->getRed(), $color->getGreen(), $color->getBlue(), 255)->getValue();
        }
        $this->writeElementText($element, $value);
    }

    private function writeExtendedData(ExtendedData $extendedData): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('ExtendedData');
        foreach ($extendedData->getData() as $data) {
            $this->writeData($data);
        }
        foreach ($extendedData->getSchemaData() as $schemaData) {
            $this->writeSchemaData($schemaData);
        }
        $this->writeUnknownChildren($extendedData->getUnknown());
        $writer->endElement();
    }

    private function writeData(Data $data): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('Data');
        $this->assertValidString($data->getName(), 'Data name');
        $writer->writeAttribute('name', $data->getName());
        $this->writeElementText('displayName', $data->getDisplayName());
        $this->writeElementText('value', $data->getValue());
        $this->writeUnknownChildren($data->getUnknown());
        $writer->endElement();
    }

    private function writeSchemaData(SchemaData $schemaData): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('SchemaData');
        if ($schemaData->getSchemaUrl() !== null) {
            $this->assertValidString($schemaData->getSchemaUrl(), 'schemaUrl');
            $writer->writeAttribute('schemaUrl', $schemaData->getSchemaUrl());
        }
        foreach ($schemaData->getSimpleData() as $simpleData) {
            $writer->startElement('SimpleData');
            $this->assertValidString($simpleData->getName(), 'SimpleData name');
            $writer->writeAttribute('name', $simpleData->getName());
            $this->assertValidString($simpleData->getValue(), 'SimpleData value');
            $writer->text($simpleData->getValue());
            $writer->endElement();
        }
        foreach ($schemaData->getArrays() as $array) {
            $this->writeGxSimpleArrayData($array);
        }
        $this->writeUnknownChildren($schemaData->getUnknown());
        $writer->endElement();
    }

    private function writeGxSimpleArrayData(GxSimpleArrayData $array): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('gx:SimpleArrayData');
        $this->assertValidString($array->getName(), 'SimpleArrayData name');
        $writer->writeAttribute('name', $array->getName());
        foreach ($array->getValues() as $value) {
            $this->assertValidString($value, 'gx:value');
            $writer->writeElement('gx:value', $value);
        }
        $this->writeUnknownChildren($array->getUnknown());
        $writer->endElement();
    }

    private function writeSchema(Schema $schema): void
    {
        $writer = $this->startObject('Schema', $schema);
        if ($schema->getName() !== null) {
            $this->assertValidString($schema->getName(), 'Schema name');
            $writer->writeAttribute('name', $schema->getName());
        }
        foreach ($schema->getFields() as $field) {
            $this->writeSimpleField($field);
        }
        foreach ($schema->getArrayFields() as $field) {
            $this->writeGxSimpleArrayField($field);
        }
        $this->writeUnknownChildren($schema->getUnknown());
        $writer->endElement();
    }

    private function writeSimpleField(SimpleField $field): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('SimpleField');
        if ($field->getType() !== null) {
            $this->assertValidString($field->getType(), 'SimpleField type');
            $writer->writeAttribute('type', $field->getType());
        }
        $this->assertValidString($field->getName(), 'SimpleField name');
        $writer->writeAttribute('name', $field->getName());
        $this->writeElementText('displayName', $field->getDisplayName());
        $this->writeUnknownChildren($field->getUnknown());
        $writer->endElement();
    }

    private function writeGxSimpleArrayField(GxSimpleArrayField $field): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('gx:SimpleArrayField');
        if ($field->getType() !== null) {
            $this->assertValidString($field->getType(), 'SimpleArrayField type');
            $writer->writeAttribute('type', $field->getType());
        }
        $this->assertValidString($field->getName(), 'SimpleArrayField name');
        $writer->writeAttribute('name', $field->getName());
        $this->writeElementText('displayName', $field->getDisplayName());
        $this->writeUnknownChildren($field->getUnknown());
        $writer->endElement();
    }

    private function writeNetworkLinkControl(NetworkLinkControl $control): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('NetworkLinkControl');
        $this->writeNumber('minRefreshPeriod', $control->getMinRefreshPeriod());
        $this->writeNumber('maxSessionLength', $control->getMaxSessionLength());
        $this->writeElementText('cookie', $control->getCookie());
        $this->writeElementText('message', $control->getMessage());
        $this->writeElementText('linkName', $control->getLinkName());
        $this->writeElementText('linkDescription', $control->getLinkDescription());
        if ($control->getLinkSnippet() !== null) {
            $this->writeMixedElement('linkSnippet', $control->getLinkSnippet());
        }
        if ($control->getExpires() !== null) {
            $this->writeElementText('expires', $control->getExpires()->getText());
        }
        if ($control->getUpdate() !== null) {
            $this->writeUpdate($control->getUpdate());
        }
        $this->writeUnknownChildren($control->getUnknown());
        $writer->endElement();
    }

    private function writeUpdate(Update $update): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('Update');
        $this->writeElementText('targetHref', $update->getTargetHref());
        foreach ($update->getGroups() as $group) {
            $writer->startElement($group->getKind());
            foreach ($group->getObjects() as $object) {
                $this->writeObject($object);
            }
            $this->writeUnknownChildren($group->getUnknown());
            $writer->endElement();
        }
        $this->writeUnknownChildren($update->getUnknown());
        $writer->endElement();
    }

    private function writeObject(AbstractObject $object): void
    {
        if ($object instanceof AbstractFeature) {
            $this->writeFeature($object);
            return;
        }
        if ($object instanceof StyleSelector) {
            $this->writeStyleSelector($object);
            return;
        }
        if ($object instanceof Schema) {
            $this->writeSchema($object);
            return;
        }

        throw new InvalidArgumentException(sprintf('Unsupported KML update object "%s".', get_class($object)));
    }

    private function writeTour(Tour $tour): void
    {
        $writer = $this->startObject('gx:Tour', $tour);
        $this->writeCommonFields($tour);
        if ($tour->getPlaylist() !== null) {
            $this->writePlaylist($tour->getPlaylist());
        }
        $this->writeUnknownChildren($tour->getUnknown());
        $writer->endElement();
    }

    private function writeViewerOptions(ViewerOptions $options): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('gx:ViewerOptions');
        foreach ($options->getOptions() as $option) {
            $writer->startElement('gx:option');
            if ($option->getType() !== null) {
                $this->assertValidString($option->getType(), 'gx:option type');
                $writer->writeAttribute('type', $option->getType());
            }
            $this->assertValidString($option->getName(), 'gx:option name');
            $writer->writeAttribute('name', $option->getName());
            if ($option->getEnabled() !== null) {
                $writer->writeAttribute('enabled', $option->getEnabled() ? '1' : '0');
            }
            if ($option->getValue() !== null) {
                $this->writeElementText('gx:value', $option->getValue());
            }
            $writer->endElement();
        }
        $this->writeUnknownChildren($options->getUnknown());
        $writer->endElement();
    }

    private function writePlaylist(Playlist $playlist): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('gx:Playlist');
        foreach ($playlist->getPrimitives() as $primitive) {
            $this->writeTourPrimitive($primitive);
        }
        $this->writeUnknownChildren($playlist->getUnknown());
        $writer->endElement();
    }

    private function writeTourPrimitive(TourPrimitive $primitive): void
    {
        $writer = $this->requireWriter();
        $writer->startElement('gx:' . $primitive->getElementName());
        if ($primitive->getId() !== null) {
            $this->assertValidString($primitive->getId(), 'tour primitive id');
            $writer->writeAttribute('id', $primitive->getId());
        }
        if ($primitive->getTargetId() !== null) {
            $this->assertValidString($primitive->getTargetId(), 'tour primitive targetId');
            $writer->writeAttribute('targetId', $primitive->getTargetId());
        }
        if ($primitive instanceof AnimatedUpdate) {
            // gx:AnimatedUpdate order is duration, Update, delayedStart.
            if ($primitive->getDuration() !== null) {
                $this->writeNumber('gx:duration', $primitive->getDuration());
            }
            if ($primitive->getUpdate() !== null) {
                $this->writeUpdate($primitive->getUpdate());
            }
            if ($primitive->getDelayedStart() !== null) {
                $this->writeNumber('gx:delayedStart', $primitive->getDelayedStart());
            }
        } else {
            if ($primitive->getDuration() !== null) {
                $this->writeNumber('gx:duration', $primitive->getDuration());
            }
            if ($primitive instanceof FlyTo) {
                $this->writeElementText('gx:flyToMode', $primitive->getFlyToMode());
                if ($primitive->getView() !== null) {
                    $this->writeView($primitive->getView());
                }
            } elseif ($primitive instanceof TourControl) {
                $this->writeElementText('gx:playMode', $primitive->getPlayMode());
            } elseif ($primitive instanceof SoundCue) {
                if ($primitive->getHref() !== null) {
                    $this->writeElementText('href', $primitive->getHref());
                }
                if ($primitive->getDelayedStart() !== null) {
                    $this->writeNumber('gx:delayedStart', $primitive->getDelayedStart());
                }
            }
        }
        $this->writeUnknownChildren($primitive->getUnknown());
        $writer->endElement();
    }

    private function writeMixedElement(string $element, XmlElement $content): void
    {
        if ($content->getLocalName() !== $element) {
            throw new InvalidArgumentException(sprintf('KML %s content must be a %s element.', $element, $element));
        }

        $writer = $this->requireWriter();
        $writer->setIndent(false);
        $declared = ['' => self::NS_KML];
        $this->requireTree()->writeElement($writer, $content, $declared, 'KML extension');
        $writer->setIndent(true);
    }

    private function writePreservedElement(XmlElement $element): void
    {
        $writer = $this->requireWriter();
        $writer->setIndent(false);
        $declared = ['' => self::NS_KML];
        $this->requireTree()->writeElement($writer, $element, $declared, 'KML extension');
        $writer->setIndent(true);
    }

    private function writeUnknownChildren(ExtensionBag $bag): void
    {
        if ($bag->isEmpty()) {
            return;
        }

        $writer = $this->requireWriter();
        $writer->setIndent(false);
        $declared = ['' => self::NS_KML];
        foreach ($bag->all() as $element) {
            $scope = $declared;
            $this->requireTree()->writeElement($writer, $element, $scope, 'KML extension');
        }
        $writer->setIndent(true);
    }

    private function writeElementText(string $element, ?string $value): void
    {
        if ($value === null) {
            return;
        }
        $this->assertValidString($value, $element);
        $this->requireWriter()->writeElement($element, $value);
    }

    private function writeNumber(string $element, ?float $value): void
    {
        if ($value === null) {
            return;
        }
        $this->requireWriter()->writeElement($element, $this->number($value));
    }

    private function writeInt(string $element, ?int $value): void
    {
        if ($value === null) {
            return;
        }
        $this->requireWriter()->writeElement($element, (string) $value);
    }

    private function writeBool(string $element, ?bool $value): void
    {
        if ($value === null) {
            return;
        }
        $this->requireWriter()->writeElement($element, $value ? '1' : '0');
    }

    private function number(float $value): string
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('KML numeric values must be finite.');
        }
        if ($value === 0.0) {
            return '0';
        }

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

    private function assertValidString(string $value, string $field): void
    {
        if (preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('KML %s must be valid UTF-8.', $field));
        }
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            throw new InvalidArgumentException(sprintf('KML %s contains invalid XML characters.', $field));
        }
    }

    private function requireWriter(): \XMLWriter
    {
        if ($this->writer === null) {
            throw new RuntimeException('The KML writer is not open.');
        }

        return $this->writer;
    }

    private function requireTree(): XmlTreeWriter
    {
        if ($this->tree === null) {
            throw new RuntimeException('The KML writer is not open.');
        }

        return $this->tree;
    }
}
