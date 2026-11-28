<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Data\ResourceRepository;
use GeoData\Model\Extension\ExtensionBag;

/**
 * The root of a KML document: the optional NetworkLinkControl plus the single
 * Feature (usually a Document) below the kml element.
 *
 * The root namespace declarations are kept so prefixes used by QName valued
 * attributes survive even when no preserved markup refers to them.
 */
final class KmlRoot
{
    /** @var list<AbstractFeature> */
    private array $features;
    private ?NetworkLinkControl $networkLinkControl;
    private ?string $hint;
    /** @var array<string, string> */
    private array $namespaces;
    /** @var array<string, string> extra attributes on the kml element */
    private array $attributes;
    private ExtensionBag $unknown;
    private ?ResourceRepository $resources;

    /**
     * @param array<int, AbstractFeature> $features
     * @param array<string, string> $namespaces prefix to namespace URI
     * @param array<string, string> $attributes
     */
    public function __construct(
        array $features = [],
        ?NetworkLinkControl $networkLinkControl = null,
        ?string $hint = null,
        array $namespaces = [],
        array $attributes = [],
        ?ExtensionBag $unknown = null,
        ?ResourceRepository $resources = null
    ) {
        $this->features = array_values($features);
        $this->networkLinkControl = $networkLinkControl;
        $this->hint = $hint;
        $this->namespaces = $namespaces;
        $this->attributes = $attributes;
        $this->unknown = $unknown ?? new ExtensionBag();
        $this->resources = $resources;
    }

    /**
     * @return list<AbstractFeature>
     */
    public function getFeatures(): array
    {
        return $this->features;
    }

    public function getNetworkLinkControl(): ?NetworkLinkControl
    {
        return $this->networkLinkControl;
    }

    public function getHint(): ?string
    {
        return $this->hint;
    }

    /**
     * @return array<string, string> prefix to namespace URI
     */
    public function getNamespaces(): array
    {
        return $this->namespaces;
    }

    /**
     * @return array<string, string>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }

    /**
     * Archive resources when the document came from a KMZ file.
     */
    public function getResources(): ?ResourceRepository
    {
        return $this->resources;
    }

    public function setResources(?ResourceRepository $resources): void
    {
        $this->resources = $resources;
    }
}
