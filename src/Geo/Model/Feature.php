<?php

namespace Geo\Model;

use Geo\Model\Geometry\BoundingBox;
use Geo\Model\Geometry\Geometry;

/**
 * A concrete GeoJSON feature.
 */
final class Feature implements FeatureInterface
{
    private mixed $id = null;
    private ?Geometry $geometry;
    private ?\stdClass $properties;
    private ?BoundingBox $bbox = null;
    /** @var array<string, mixed> */
    private array $foreignMembers = [];

    public function __construct(
        ?Geometry $geometry = null,
        ?\stdClass $properties = null,
        mixed $id = null
    ) {
        $this->geometry = $geometry;
        $this->properties = $properties;
        $this->id = $id;
    }

    public function getId(): mixed
    {
        return $this->id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function setId(mixed $id): void
    {
        $this->id = $id;
    }

    public function getGeometry(): ?Geometry
    {
        return $this->geometry;
    }

    public function setGeometry(?Geometry $geometry): void
    {
        $this->geometry = $geometry;
    }

    public function getProperties(): ?\stdClass
    {
        return $this->properties;
    }

    public function setProperties(?\stdClass $properties): void
    {
        $this->properties = $properties;
    }

    public function getProperty(string $name): mixed
    {
        if ($this->properties === null || !property_exists($this->properties, $name)) {
            return null;
        }

        return $this->properties->{$name};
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
}
