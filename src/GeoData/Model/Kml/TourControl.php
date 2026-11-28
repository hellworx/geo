<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;

/**
 * gx:TourControl: pause or resume playback.
 */
final class TourControl extends TourPrimitive
{
    use \GeoData\Model\Extension\UnknownChildren;

    public const PLAY_PAUSE = 'pause';

    private string $playMode;

    public function __construct(string $playMode = self::PLAY_PAUSE)
    {
        parent::__construct();
        if ($playMode !== self::PLAY_PAUSE) {
            throw new InvalidArgumentException('The only valid gx:TourControl playMode is "pause".');
        }

        $this->playMode = $playMode;
    }

    public function getPlayMode(): string
    {
        return $this->playMode;
    }

    public function getElementName(): string
    {
        return 'TourControl';
    }
}
