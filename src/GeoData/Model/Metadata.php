<?php

namespace GeoData\Model;

use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\GPS\GpxTimeString;

final class Metadata
{
    private ?string $name = null;
    private ?string $description = null;
    private ?Person $author = null;
    private ?Copyright $copyright = null;
    /** @var list<Link> */
    private array $links = [];
    private ?\DateTimeImmutable $time = null;
    private ?string $timeString = null;
    private ?string $keywords = null;
    private ?Bounds $bounds = null;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getAuthor(): ?Person
    {
        return $this->author;
    }

    public function setAuthor(?Person $author): void
    {
        $this->author = $author;
    }

    public function getCopyright(): ?Copyright
    {
        return $this->copyright;
    }

    public function setCopyright(?Copyright $copyright): void
    {
        $this->copyright = $copyright;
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

    public function getTime(): ?\DateTimeImmutable
    {
        return $this->time;
    }

    public function setTime(?\DateTimeImmutable $time): void
    {
        $this->time = $time;
        $this->timeString = null;
    }

    public function getTimeString(): ?string
    {
        return $this->timeString;
    }

    public function setTimeString(?string $timeString): void
    {
        GpxTimeString::assert($timeString);
        $this->timeString = $timeString;
    }

    public function getKeywords(): ?string
    {
        return $this->keywords;
    }

    public function setKeywords(?string $keywords): void
    {
        $this->keywords = $keywords;
    }

    public function getBounds(): ?Bounds
    {
        return $this->bounds;
    }

    public function setBounds(?Bounds $bounds): void
    {
        $this->bounds = $bounds;
    }

    public function getExtensions(): ExtensionBag
    {
        return $this->extensions;
    }
}
