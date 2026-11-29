<?php

namespace Geo\Model\GPS;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Metadata\Link;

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

    /**
     * GeoJSON properties for the common GPX path fields.
     */
    protected function buildProperties(): ?\stdClass
    {
        $properties = new \stdClass();
        $hasProperties = false;
        $values = [
            'name' => $this->name,
            'cmt' => $this->comment,
            'desc' => $this->description,
            'src' => $this->source,
            'number' => $this->number,
            'type' => $this->type,
        ];
        foreach ($values as $name => $value) {
            if ($value !== null) {
                $properties->{$name} = $value;
                $hasProperties = true;
            }
        }
        if ($this->links !== []) {
            $properties->links = array_map(
                static fn (Link $link): array => $link->toArray(),
                $this->links
            );
            $hasProperties = true;
        }

        return $hasProperties ? $properties : null;
    }
}
