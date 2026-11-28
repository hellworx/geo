<?php

namespace GeoData\Model\Kml;

/**
 * Base for every KML Object: the optional id and targetId attributes.
 */
abstract class AbstractObject
{
    private ?string $id;
    private ?string $targetId;

    public function __construct(?string $id = null, ?string $targetId = null)
    {
        $this->id = $id;
        $this->targetId = $targetId;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(?string $id): void
    {
        $this->id = $id;
    }

    public function getTargetId(): ?string
    {
        return $this->targetId;
    }

    public function setTargetId(?string $targetId): void
    {
        $this->targetId = $targetId;
    }
}
