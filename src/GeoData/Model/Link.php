<?php

namespace GeoData\Model;

final class Link
{
    private string $href;
    private ?string $text;
    private ?string $type;

    public function __construct(string $href, ?string $text = null, ?string $type = null)
    {
        $this->href = $href;
        $this->text = $text;
        $this->type = $type;
    }

    public function getHref(): string
    {
        return $this->href;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function getType(): ?string
    {
        return $this->type;
    }
}
