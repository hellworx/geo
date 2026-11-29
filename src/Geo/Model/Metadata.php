<?php

namespace Geo\Model;

use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Metadata\Bounds;
use Geo\Model\Metadata\Copyright;
use Geo\Model\Metadata\Link;
use Geo\Model\Metadata\Person;

/**
 * Document metadata: the GPX metadata block plus a generic property bag for
 * formats that carry additional document level values.
 */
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
    /** @var array<string, mixed> */
    private array $properties = [];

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
        TimeString::assert($timeString);
        $this->timeString = $timeString;
        if ($timeString !== null && $this->time === null) {
            $this->time = TimeString::parse($timeString);
        }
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

    /**
     * @return array<string, mixed>
     */
    public function getProperties(): array
    {
        return $this->properties;
    }

    public function getProperty(string $name): mixed
    {
        return $this->properties[$name] ?? null;
    }

    public function setProperty(string $name, mixed $value): void
    {
        $this->properties[$name] = $value;
    }

    /**
     * @param array<string, mixed> $properties
     */
    public function setProperties(array $properties): void
    {
        $this->properties = $properties;
    }
}
