<?php

namespace GeoData\Model\Geometry;

abstract class Geometry
{
    private ?BoundingBox $bbox = null;
    /** @var array<string, mixed> */
    private array $foreignMembers = [];

    abstract public function getType(): string;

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
