<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Extension\ExtensionBag;

/**
 * One KML StyleMap Pair. A pair references a style by URL, embeds a style, or
 * does neither, which is a valid "no style" mapping.
 */
final class Pair
{
    public const KEY_NORMAL = 'normal';
    public const KEY_HIGHLIGHT = 'highlight';

    private string $key;
    private ?string $styleUrl;
    private ?StyleSelector $styleSelector;
    private ExtensionBag $unknown;

    public function __construct(string $key, ?string $styleUrl = null, ?StyleSelector $styleSelector = null)
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('A KML StyleMap Pair requires a key.');
        }
        if ($styleUrl !== null && $styleSelector !== null) {
            throw new InvalidArgumentException('A KML StyleMap Pair must not both reference and embed a style.');
        }

        $this->key = $key;
        $this->styleUrl = $styleUrl;
        $this->styleSelector = $styleSelector;
        $this->unknown = new ExtensionBag();
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getStyleUrl(): ?string
    {
        return $this->styleUrl;
    }

    public function getStyleSelector(): ?StyleSelector
    {
        return $this->styleSelector;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
