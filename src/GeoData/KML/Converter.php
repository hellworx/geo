<?php

namespace GeoData\KML;

use GeoData\Model\Document;
use GeoData\Model\Extension\XmlElement;
use GeoData\Model\Kml\AbstractContainer;
use GeoData\Model\Kml\AbstractFeature;
use GeoData\Model\Kml\Document as KmlDocument;
use GeoData\Model\Kml\Geometry\AbstractGeometry;
use GeoData\Model\Kml\Geometry\GxMultiTrack;
use GeoData\Model\Kml\Geometry\GxTrack;
use GeoData\Model\Kml\Geometry\LinearRing;
use GeoData\Model\Kml\Geometry\LineString;
use GeoData\Model\Kml\Geometry\MultiGeometry;
use GeoData\Model\Kml\Geometry\Point;
use GeoData\Model\Kml\Geometry\Polygon;
use GeoData\Model\Kml\KmlRoot;
use GeoData\Model\Kml\Placemark;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\TrackPoint;
use GeoData\Model\GPS\TrackSegment;
use GeoData\Model\GPS\Waypoint;

/**
 * Best-effort mapping between the KML typed tree and the common GPS model.
 *
 * Both directions are intentionally lossy: KML styles, views, tours and
 * overlays have no GPX counterpart, while GPX point metadata and extensions
 * have no KML counterpart. Callers should report those losses.
 */
final class Converter
{
    /**
     * Builds a KML document from GPX waypoints, routes and tracks.
     */
    public static function fromGps(Document $gps): Document
    {
        $container = new KmlDocument();
        $metadata = $gps->getMetadata();
        if ($metadata !== null) {
            $container->setName($metadata->getName());
            if ($metadata->getDescription() !== null) {
                $description = new XmlElement(Reader::NS_KML, 'description');
                $description->addChild($metadata->getDescription());
                $container->setDescription($description);
            }
        }

        foreach ($gps->getWaypoints() as $waypoint) {
            $placemark = new Placemark();
            $placemark->setName($waypoint->getName());
            if ($waypoint->getDescription() !== null) {
                $description = new XmlElement(Reader::NS_KML, 'description');
                $description->addChild($waypoint->getDescription());
                $placemark->setDescription($description);
            }
            $placemark->setGeometry(new Point($waypoint->getPosition()));
            $container->addFeature($placemark);
        }

        foreach ($gps->getRoutes() as $route) {
            $positions = [];
            foreach ($route->getPoints() as $point) {
                $positions[] = $point->getPosition();
            }
            $placemark = new Placemark();
            $placemark->setName($route->getName());
            if ($route->getDescription() !== null) {
                $description = new XmlElement(Reader::NS_KML, 'description');
                $description->addChild($route->getDescription());
                $placemark->setDescription($description);
            }
            $placemark->setGeometry(new LineString($positions));
            $container->addFeature($placemark);
        }

        foreach ($gps->getTracks() as $track) {
            $placemark = new Placemark();
            $placemark->setName($track->getName());
            if ($track->getDescription() !== null) {
                $description = new XmlElement(Reader::NS_KML, 'description');
                $description->addChild($track->getDescription());
                $placemark->setDescription($description);
            }
            $placemark->setGeometry(self::trackGeometry($track));
            $container->addFeature($placemark);
        }

        $document = new Document();
        $document->setRootType('KML');
        $document->setKml(new KmlRoot([$container]));

        return $document;
    }

    /**
     * Maps KML points and paths to GPX waypoints and tracks.
     */
    public static function toGps(Document $kml): Document
    {
        $gps = new Document();
        $root = $kml->getKml();
        if ($root === null) {
            return $gps;
        }

        foreach ($root->getFeatures() as $feature) {
            self::collectFeature($feature, $gps);
            if ($gps->getMetadata() === null && $feature instanceof AbstractContainer
                && ($feature->getName() !== null || $feature->getDescription() !== null)
            ) {
                $metadata = new \GeoData\Model\Metadata();
                $metadata->setName($feature->getName());
                $metadata->setDescription(self::descriptionText($feature));
                $gps->setMetadata($metadata);
            }
        }

        return $gps;
    }

    private static function collectFeature(AbstractFeature $feature, Document $gps): void
    {
        if ($feature instanceof AbstractContainer) {
            foreach ($feature->getFeatures() as $child) {
                self::collectFeature($child, $gps);
            }

            return;
        }

        if (!$feature instanceof Placemark || $feature->getGeometry() === null) {
            return;
        }

        self::collectGeometry($feature, $feature->getGeometry(), $gps);
    }

    private static function collectGeometry(Placemark $placemark, AbstractGeometry $geometry, Document $gps): void
    {
        if ($geometry instanceof Point) {
            $waypoint = new Waypoint($geometry->getPosition());
            $waypoint->setName($placemark->getName());
            $waypoint->setDescription(self::descriptionText($placemark));
            $gps->addWaypoint($waypoint);

            return;
        }

        if ($geometry instanceof LineString || $geometry instanceof LinearRing) {
            $gps->addTrack(self::positionsTrack($placemark, $geometry->getPositions()));

            return;
        }

        if ($geometry instanceof Polygon) {
            if ($geometry->getOuterBoundary() !== null) {
                $gps->addTrack(self::positionsTrack($placemark, $geometry->getOuterBoundary()->getPositions()));
            }

            return;
        }

        if ($geometry instanceof MultiGeometry) {
            foreach ($geometry->getGeometries() as $child) {
                self::collectGeometry($placemark, $child, $gps);
            }

            return;
        }

        if ($geometry instanceof GxTrack) {
            $track = $geometry->toTrack();
            $track->setName($placemark->getName());
            $track->setDescription(self::descriptionText($placemark));
            $gps->addTrack($track);

            return;
        }

        if ($geometry instanceof GxMultiTrack) {
            foreach ($geometry->getTracks() as $gxTrack) {
                $track = $gxTrack->toTrack();
                $track->setName($placemark->getName());
                $track->setDescription(self::descriptionText($placemark));
                $gps->addTrack($track);
            }
        }
    }

    private static function trackGeometry(Track $track): AbstractGeometry
    {
        // Never merge segments: each one becomes its own geometry so a GPS gap
        // cannot turn into a connecting edge.
        $geometries = [];
        foreach ($track->getSegments() as $segment) {
            $geometries[] = self::segmentGeometry($segment);
        }

        if ($geometries === []) {
            return new LineString([]);
        }
        if (count($geometries) === 1) {
            return $geometries[0];
        }

        return new MultiGeometry($geometries);
    }

    private static function segmentGeometry(TrackSegment $segment): AbstractGeometry
    {
        $hasTime = false;
        $positions = [];
        foreach ($segment->getPoints() as $point) {
            $positions[] = $point->getPosition();
            if ($point->getTime() !== null || $point->getTimeString() !== null) {
                $hasTime = true;
            }
        }

        if (!$hasTime) {
            return new LineString($positions);
        }

        $single = new Track();
        $single->addSegment($segment);

        try {
            return GxTrack::fromTrack($single);
        } catch (\InvalidArgumentException) {
            // Some points lack timestamps, so a gx:Track cannot be built
            // without inventing them. Fall back to a plain path.
            return new LineString($positions);
        }
    }

    /**
     * @param array<int, \GeoData\Model\Geometry\Position> $positions
     */
    private static function positionsTrack(Placemark $placemark, array $positions): Track
    {
        $points = [];
        foreach ($positions as $position) {
            $points[] = new TrackPoint($position);
        }

        $track = new Track();
        $track->setName($placemark->getName());
        $track->setDescription(self::descriptionText($placemark));
        $track->addSegment(new TrackSegment($points));

        return $track;
    }

    private static function descriptionText(AbstractFeature $feature): ?string
    {
        $text = trim((string) $feature->getDescription()?->getText());

        return $text === '' ? null : $text;
    }
}
