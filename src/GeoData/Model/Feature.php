<?php

namespace GeoData\Model;

use GeoData\Model\Geometry\BoundingBox;
use GeoData\Model\Geometry\Geometry;

final class Feature
{
    private mixed $id = null;
    private ?Geometry $geometry;
    private mixed $properties;
    private ?BoundingBox $bbox = null;
    /** @var array<string, mixed> */
    private array $foreignMembers = [];

    public function __construct(?Geometry $geometry = null, mixed $properties = null)
    {
        $this->geometry = $geometry;
        $this->properties = $properties;
    }

    public function getId(): mixed
    {
        return $this->id;
    }

    public function setId(mixed $id): void
    {
        $this->id = $id;
    }

    public function hasId(): bool
    {
        return $this->id !== null;
    }

    public function getGeometry(): ?Geometry
    {
        return $this->geometry;
    }

    public function setGeometry(?Geometry $geometry): void
    {
        $this->geometry = $geometry;
    }

    public function getProperties(): mixed
    {
        return $this->properties;
    }

    public function setProperties(mixed $properties): void
    {
        $this->properties = $properties;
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

    /**
     * Convenience accessor for a GeoJSON property. Objects are decoded to
     * stdClass, arrays stay arrays, and null is returned when absent.
     */
    public function getProperty(string $name): mixed
    {
        $properties = $this->properties;
        if (is_object($properties) && property_exists($properties, $name)) {
            return $properties->{$name};
        }
        if (is_array($properties) && array_key_exists($name, $properties)) {
            return $properties[$name];
        }
        return null;
    }
}
