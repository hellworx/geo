<?php

namespace GeoData\Model\Data;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML SimpleData: one schema field value.
 */
final class SimpleData
{
    private string $name;
    private string $value;

    public function __construct(string $name, string $value)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A KML SimpleData element requires a name.');
        }

        $this->name = $name;
        $this->value = $value;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getValue(): string
    {
        return $this->value;
    }
}
