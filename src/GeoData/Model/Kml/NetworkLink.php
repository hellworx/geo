<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Presentation\ResourceLink;

/**
 * KML NetworkLink: a reference to a remote or local KML file.
 */
final class NetworkLink extends AbstractFeature
{
    private ?bool $refreshVisibility;
    private ?bool $flyToView;
    private ?ResourceLink $link;

    public function __construct(
        ?bool $refreshVisibility = null,
        ?bool $flyToView = null,
        ?ResourceLink $link = null,
        ?string $id = null,
        ?string $targetId = null
    ) {
        parent::__construct($id, $targetId);
        $this->refreshVisibility = $refreshVisibility;
        $this->flyToView = $flyToView;
        $this->link = $link;
    }

    public function getRefreshVisibility(): ?bool
    {
        return $this->refreshVisibility;
    }

    public function getFlyToView(): ?bool
    {
        return $this->flyToView;
    }

    public function getLink(): ?ResourceLink
    {
        return $this->link;
    }

    public function setRefreshVisibility(?bool $refreshVisibility): void
    {
        $this->refreshVisibility = $refreshVisibility;
    }

    public function setFlyToView(?bool $flyToView): void
    {
        $this->flyToView = $flyToView;
    }

    public function setLink(?ResourceLink $link): void
    {
        $this->link = $link;
    }
}
