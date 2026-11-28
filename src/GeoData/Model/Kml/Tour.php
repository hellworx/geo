<?php

namespace GeoData\Model\Kml;

/**
 * gx:Tour: a scripted camera tour with a playlist.
 *
 * A Tour is a KML Feature, so it carries the common feature fields (name,
 * visibility, description, styles, Region, ExtendedData, ...) before its
 * Playlist, matching the schema.
 */
final class Tour extends AbstractFeature
{
    private ?Playlist $playlist;

    public function __construct(?Playlist $playlist = null, ?string $id = null, ?string $targetId = null)
    {
        parent::__construct($id, $targetId);
        $this->playlist = $playlist;
    }

    public function getPlaylist(): ?Playlist
    {
        return $this->playlist;
    }

    public function setPlaylist(?Playlist $playlist): void
    {
        $this->playlist = $playlist;
    }
}
