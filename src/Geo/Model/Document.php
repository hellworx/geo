<?php

namespace Geo\Model;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\Geometry;

/**
 * Format neutral document root.
 *
 * A document carries metadata and one feature list. Readers populate the
 * features relevant to their format; writers consume the same list. A bare
 * GeoJSON geometry root is kept separately in {@see getGeometry()}.
 */
final class Document
{
    private ?Metadata $metadata = null;
    /** @var list<FeatureInterface> */
    private array $features = [];
    private ?Geometry $geometry = null;
    private ?string $rootType = null;
    private ?BoundingBox $bbox = null;
    /** @var array<string, mixed> */
    private array $foreignMembers = [];
    private ExtensionBag $extensions;
    private ?string $creator = null;
    private ?string $version = null;

    public function __construct()
    {
        $this->extensions = new ExtensionBag();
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
     * @return list<FeatureInterface>
     */
    public function getFeatures(): array
    {
        return $this->features;
    }

    public function addFeature(FeatureInterface $feature): void
    {
        $this->geometry = null;
        $this->features[] = $feature;
    }

    /**
     * @param array<int, FeatureInterface> $features
     */
    public function setFeatures(array $features): void
    {
        $features = array_values($features);
        /** @var array<int, mixed> $input */
        $input = $features;
        foreach ($input as $index => $feature) {
            if (!$feature instanceof FeatureInterface) {
                throw new InvalidArgumentException(sprintf(
                    'Document feature at index %d must be an instance of %s.',
                    $index,
                    FeatureInterface::class
                ));
            }
        }
        $this->features = $features;
        if ($features !== []) {
            $this->geometry = null;
        }
    }

    public function getGeometry(): ?Geometry
    {
        return $this->geometry;
    }

    public function setGeometry(?Geometry $geometry): void
    {
        $this->geometry = $geometry;
        if ($geometry !== null) {
            $this->features = [];
        }
    }

    public function getRootType(): ?string
    {
        return $this->rootType;
    }

    public function setRootType(?string $rootType): void
    {
        $this->rootType = $rootType;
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
}
