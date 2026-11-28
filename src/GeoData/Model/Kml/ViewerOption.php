<?php

namespace GeoData\Model\Kml;

/**
 * One gx:option in gx:ViewerOptions.
 */
final class ViewerOption
{
    private string $type;
    private string $name;
    private ?string $value;
    private ?bool $enabled;

    public function __construct(string $type, string $name, ?string $value = null, ?bool $enabled = null)
    {
        if (trim($type) === '' || trim($name) === '') {
            throw new \InvalidArgumentException('A gx:option requires a type and a name.');
        }

        $this->type = $type;
        $this->name = $name;
        $this->value = $value;
        $this->enabled = $enabled;
    }

    public function getType(): string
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
