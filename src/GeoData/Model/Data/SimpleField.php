<?php

namespace GeoData\Model\Data;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML SimpleField: one field declared by a Schema.
 */
final class SimpleField
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?string $type;
    private string $name;
    private ?string $displayName;

    public function __construct(string $name, ?string $type = null, ?string $displayName = null)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A KML SimpleField requires a name.');
        }

        $this->name = $name;
        $this->type = $type;
        $this->displayName = $displayName;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }
}
