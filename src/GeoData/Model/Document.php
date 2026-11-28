<?php

namespace GeoData\Model;

use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Geometry\BoundingBox;
use GeoData\Model\Geometry\Geometry;
use GeoData\Model\GPS\Route;
use GeoData\Model\GPS\Track;
use GeoData\Model\GPS\Waypoint;

/**
 * Format agnostic container for a parsed document.
 *
 * A document carries common metadata plus generic features (GeoJSON/KML) and
 * GPX specific waypoints, routes and tracks. Readers populate only the parts
 * relevant to their format.
 */
final class Document
{
    private ?Metadata $metadata = null;
    /** @var list<Feature> */
    private array $features = [];
    /** @var list<Container> */
    private array $containers = [];
    /** @var list<Waypoint> */
    private array $waypoints = [];
    /** @var list<Route> */
    private array $routes = [];
    /** @var list<Track> */
    private array $tracks = [];
    private ?Geometry $geometry = null;
    private ?BoundingBox $bbox = null;
    /** @var array<string, mixed> */
    private array $foreignMembers = [];
    private ExtensionBag $extensions;
    private ?string $rootType = null;
    private ?string $creator = null;
    private ?string $version = null;
    private ?\GeoData\Model\Kml\KmlRoot $kml = null;

    public function __construct()
    {
        $this->extensions = new ExtensionBag();
    }

    public function getCreator(): ?string
    {
        return $this->creator;
    }

    public function setCreator(?string $creator): void
    {
        $this->creator = $creator;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function setVersion(?string $version): void
    {
        $this->version = $version;
    }

    public function getMetadata(): ?Metadata
    {
        return $this->metadata;
    }

    public function setMetadata(?Metadata $metadata): void
    {
        $this->metadata = $metadata;
    }

    /**
     * @return list<Feature>
     */
    public function getFeatures(): array
    {
        return $this->features;
    }

    public function addFeature(Feature $feature): void
    {
        $this->features[] = $feature;
    }

    public function addContainer(Container $container): void
    {
        $this->containers[] = $container;
    }

    /**
     * @return list<Container>
     */
    public function getContainers(): array
    {
        return $this->containers;
    }

    /**
     * @return list<Waypoint>
     */
    public function getWaypoints(): array
    {
        return $this->waypoints;
    }

    public function addWaypoint(Waypoint $waypoint): void
    {
        $this->waypoints[] = $waypoint;
    }

    /**
     * @return list<Route>
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    public function addRoute(Route $route): void
    {
        $this->routes[] = $route;
    }

    /**
     * @return list<Track>
     */
    public function getTracks(): array
    {
        return $this->tracks;
    }

    public function addTrack(Track $track): void
    {
        $this->tracks[] = $track;
    }

    public function getGeometry(): ?Geometry
    {
        return $this->geometry;
    }

    public function setGeometry(?Geometry $geometry): void
    {
        $this->geometry = $geometry;
    }

    public function getBoundingBox(): ?BoundingBox
    {
        return $this->bbox;
    }

    public function setBoundingBox(?BoundingBox $bbox): void
    {
        $this->bbox = $bbox;
    }

    /**
     * @return array<string, mixed>
     */
    public function getForeignMembers(): array
    {
        return $this->foreignMembers;
    }

    public function setForeignMember(string $name, mixed $value): void
    {
        $this->foreignMembers[$name] = $value;
    }

    /**
     * @param array<string, mixed> $members
     */
    public function setForeignMembers(array $members): void
    {
        $this->foreignMembers = $members;
    }

    public function getExtensions(): ExtensionBag
    {
        return $this->extensions;
    }

    /**
     * Root GeoJSON type used for a lossless Feature/FeatureCollection round-trip.
     */
    public function getRootType(): ?string
    {
        return $this->rootType;
    }

    public function setRootType(?string $rootType): void
    {
        $this->rootType = $rootType;
    }

    /**
     * The KML tree, when this document was read from KML.
     */
    public function getKml(): ?\GeoData\Model\Kml\KmlRoot
    {
        return $this->kml;
    }

    public function setKml(?\GeoData\Model\Kml\KmlRoot $kml): void
    {
        $this->kml = $kml;
    }
}
