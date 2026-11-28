<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;

/**
 * One gx:option in gx:ViewerOptions. The gx schema requires only a name and
 * allows an optional enabled flag; type/value are kept for compatibility with
 * older nonstandard documents.
 */
final class ViewerOption
{
    private ?string $type;
    private string $name;
    private ?string $value;
    private ?bool $enabled;

    public function __construct(?string $type, string $name, ?string $value = null, ?bool $enabled = null)
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A gx:option requires a name.');
        }
        if ($type !== null && trim($type) === '') {
            throw new InvalidArgumentException('A gx:option type must not be empty.');
        }

        $this->type = $type;
        $this->name = $name;
        $this->value = $value;
        $this->enabled = $enabled;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function getEnabled(): ?bool
    {
        return $this->enabled;
    }
}
