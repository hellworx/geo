<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Extension\ExtensionBag;

/**
 * gx:ViewerOptions: viewer state options for a tour.
 */
final class ViewerOptions
{
    /** @var list<ViewerOption> */
    private array $options;
    private ExtensionBag $unknown;

    /**
     * @param array<int, ViewerOption> $options
     */
    public function __construct(array $options = [], ?ExtensionBag $unknown = null)
    {
        $this->options = array_values($options);
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    /**
     * @return list<ViewerOption>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
