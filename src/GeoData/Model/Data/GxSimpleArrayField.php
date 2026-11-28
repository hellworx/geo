<?php

namespace GeoData\Model\Data;

use GeoData\Exception\InvalidArgumentException;

/**
 * gx:SimpleArrayField: a schema field whose value is a list, such as a sensor
 * reading per gx:Track point.
 */
final class GxSimpleArrayField
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?string $type;
    private string $name;
    private ?string $displayName;

    public function __construct(string $name, ?string $type = null, ?string $displayName = null)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A gx:SimpleArrayField requires a name.');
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
