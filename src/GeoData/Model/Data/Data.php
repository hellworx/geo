<?php

namespace GeoData\Model\Data;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;

/**
 * A KML ExtendedData Data element: a named value with an optional display name.
 */
final class Data
{
    private string $name;
    private ?string $displayName;
    private ?string $value;
    private ExtensionBag $unknown;

    public function __construct(string $name, ?string $value = null, ?string $displayName = null, ?ExtensionBag $unknown = null)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A KML Data element requires a name.');
        }

        $this->name = $name;
        $this->value = $value;
        $this->displayName = $displayName;
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
