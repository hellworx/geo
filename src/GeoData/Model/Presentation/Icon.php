<?php

namespace GeoData\Model\Presentation;

/**
 * A KML Icon reference. gx:TimeSpan style icons and IconStyle icons both use
 * it; the href may be relative to a KMZ archive.
 */
final class Icon
{
    private ResourceLink $link;

    public function __construct(ResourceLink $link)
    {
        $this->link = $link;
    }

    public function getLink(): ResourceLink
    {
        return $this->link;
    }

    public function getHref(): string
    {
        return $this->link->getHref();
    }
}
