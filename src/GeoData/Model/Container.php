<?php

namespace GeoData\Model;

/**
 * Generic feature hierarchy node, used by formats that group features such as
 * KML Document and Folder elements.
 */
final class Container
{
    private ?string $id = null;
    private ?string $name = null;
    private ?string $description = null;
    /** @var list<Feature> */
    private array $features = [];
    /** @var list<Container> */
    private array $containers = [];

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): void
    {
        $this->id = $id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function addFeature(Feature $feature): void
    {
        $this->features[] = $feature;
    }

    /**
     * @return list<Feature>
     */
    public function getFeatures(): array
    {
        return $this->features;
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
}
