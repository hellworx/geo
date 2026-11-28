<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Extension\ExtensionBag;
use GeoData\Model\Extension\XmlElement;

/**
 * gx:Tour: a scripted camera tour with a playlist.
 */
final class Tour extends AbstractObject
{
    private ?string $name;
    private ?XmlElement $description;
    private ?Playlist $playlist;
    private ?ViewerOptions $viewerOptions;
    private ExtensionBag $unknown;

    public function __construct(
        ?string $name = null,
        ?XmlElement $description = null,
        ?Playlist $playlist = null,
        ?ViewerOptions $viewerOptions = null,
        ?string $id = null,
        ?string $targetId = null,
        ?ExtensionBag $unknown = null
    ) {
        parent::__construct($id, $targetId);
        $this->name = $name;
        $this->description = $description;
        $this->playlist = $playlist;
        $this->viewerOptions = $viewerOptions;
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getDescription(): ?XmlElement
    {
        return $this->description;
    }

    public function getPlaylist(): ?Playlist
    {
        return $this->playlist;
    }

    public function getViewerOptions(): ?ViewerOptions
    {
        return $this->viewerOptions;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
