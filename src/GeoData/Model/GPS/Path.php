<?php

namespace GeoData\Model\GPS;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Link;

/**
 * Fields shared by GPX routes and tracks.
 */
abstract class Path
{
    private ?string $name = null;
    private ?string $comment = null;
    private ?string $description = null;
    private ?string $source = null;
    /** @var list<Link> */
    private array $links = [];
    private ?int $number = null;
    private ?string $type = null;
    private ExtensionBag $extensions;

    public function __construct()
    {
        $this->extensions = new ExtensionBag();
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): void
    {
        $this->comment = $comment;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): void
    {
        $this->source = $source;
    }

    /**
     * @return list<Link>
     */
    public function getLinks(): array
    {
        return $this->links;
    }

    public function addLink(Link $link): void
    {
        $this->links[] = $link;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function setNumber(?int $number): void
    {
        if ($number !== null && $number < 0) {
            throw new InvalidArgumentException('Route and track numbers must not be negative.');
        }
        $this->number = $number;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): void
    {
        $this->type = $type;
    }

    public function getExtensions(): ExtensionBag
    {
        return $this->extensions;
    }
}
