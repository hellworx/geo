<?php

namespace Geo\Model\GPS;

use Geo\Exception\InvalidArgumentException;
use Geo\Model\Extension\ExtensionBag;
use Geo\Model\Geometry\Position;
use Geo\Model\Metadata\Link;
use Geo\Model\TimeString;

/**
 * Shared GPX wptType fields used by waypoints, route points and track points.
 */
abstract class Point
{
    private Position $position;
    private ?\DateTimeImmutable $time = null;
    private ?string $timeString = null;
    private ?float $magneticVariation = null;
    private ?float $geoidHeight = null;
    private ?string $name = null;
    private ?string $comment = null;
    private ?string $description = null;
    private ?string $source = null;
    /** @var list<Link> */
    private array $links = [];
    private ?string $symbol = null;
    private ?string $type = null;
    private ?string $fix = null;
    private ?int $satellites = null;
    private ?float $hdop = null;
    private ?float $vdop = null;
    private ?float $pdop = null;
    private ?float $ageOfDgpsData = null;
    private ?int $dgpsStationId = null;
    private ExtensionBag $extensions;

    public function __construct(Position $position)
    {
        $this->position = $position;
        $this->extensions = new ExtensionBag();
    }

    public function getPosition(): Position
    {
        return $this->position;
    }

    public function setPosition(Position $position): void
    {
        $this->position = $position;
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

    public function getMagneticVariation(): ?float
    {
        return $this->magneticVariation;
    }

    public function setMagneticVariation(?float $value): void
    {
        if ($value !== null && (!is_finite($value) || $value < 0.0 || $value >= 360.0)) {
            throw new InvalidArgumentException('Magnetic variation must be in the range [0, 360).');
        }
        $this->magneticVariation = $value;
    }

    public function getGeoidHeight(): ?float
    {
        return $this->geoidHeight;
    }

    public function setGeoidHeight(?float $value): void
    {
        $this->geoidHeight = $this->finiteOrNull($value, 'Geoid height');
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

    public function getSymbol(): ?string
    {
        return $this->symbol;
    }

    public function setSymbol(?string $symbol): void
    {
        $this->symbol = $symbol;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): void
    {
        $this->type = $type;
    }

    public function getFix(): ?string
    {
        return $this->fix;
    }

    public function setFix(?string $fix): void
    {
        if ($fix !== null && !in_array($fix, ['none', '2d', '3d', 'dgps', 'pps'], true)) {
            throw new InvalidArgumentException('GPX fix must be none, 2d, 3d, dgps or pps.');
        }
        $this->fix = $fix;
    }

    public function getSatellites(): ?int
    {
        return $this->satellites;
    }

    public function setSatellites(?int $satellites): void
    {
        if ($satellites !== null && $satellites < 0) {
            throw new InvalidArgumentException('Satellite count must not be negative.');
        }
        $this->satellites = $satellites;
    }

    public function getHdop(): ?float
    {
        return $this->hdop;
    }

    public function setHdop(?float $hdop): void
    {
        $this->hdop = $this->finiteOrNull($hdop, 'HDOP');
    }

    public function getVdop(): ?float
    {
        return $this->vdop;
    }

    public function setVdop(?float $vdop): void
    {
        $this->vdop = $this->finiteOrNull($vdop, 'VDOP');
    }

    public function getPdop(): ?float
    {
        return $this->pdop;
    }

    public function setPdop(?float $pdop): void
    {
        $this->pdop = $this->finiteOrNull($pdop, 'PDOP');
    }

    public function getAgeOfDgpsData(): ?float
    {
        return $this->ageOfDgpsData;
    }

    public function setAgeOfDgpsData(?float $value): void
    {
        $this->ageOfDgpsData = $this->finiteOrNull($value, 'DGPS age');
    }

    public function getDgpsStationId(): ?int
    {
        return $this->dgpsStationId;
    }

    public function setDgpsStationId(?int $value): void
    {
        if ($value !== null && ($value < 0 || $value > 1023)) {
            throw new InvalidArgumentException('DGPS station id must be between 0 and 1023.');
        }
        $this->dgpsStationId = $value;
    }

    public function getExtensions(): ExtensionBag
    {
        return $this->extensions;
    }

    /**
     * GeoJSON properties for the common GPX point fields. Time keeps the raw
     * text when the reader preserved it.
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
            'sym' => $this->symbol,
            'type' => $this->type,
        ];
        foreach ($values as $name => $value) {
            if ($value !== null) {
                $properties->{$name} = $value;
                $hasProperties = true;
            }
        }
        $time = $this->timeString
            ?? $this->time?->format(\DateTimeInterface::RFC3339_EXTENDED);
        if ($time !== null) {
            $properties->time = $time;
            $hasProperties = true;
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

    private function finiteOrNull(?float $value, string $field): ?float
    {
        if ($value !== null && !is_finite($value)) {
            throw new InvalidArgumentException($field . ' must be finite.');
        }
        return $value;
    }

}
