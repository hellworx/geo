<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Presentation\AbstractView;

/**
 * gx:FlyTo: fly the camera to a view.
 */
final class FlyTo extends TourPrimitive
{
    use \GeoData\Model\Extension\UnknownChildren;

    public const MODE_SMOOTH = 'smooth';
    public const MODE_BOUNCE = 'bounce';

    private ?string $flyToMode;
    private ?AbstractView $view;

    public function __construct(?float $duration = null, ?string $flyToMode = null, ?AbstractView $view = null)
    {
        parent::__construct($duration);
        if ($flyToMode !== null && !in_array($flyToMode, [self::MODE_SMOOTH, self::MODE_BOUNCE], true)) {
            throw new InvalidArgumentException('Invalid gx:FlyTo flyToMode.');
        }

        $this->flyToMode = $flyToMode;
        $this->view = $view;
    }

    public function getFlyToMode(): ?string
    {
        return $this->flyToMode;
    }

    public function getView(): ?AbstractView
    {
        return $this->view;
    }

    public function getElementName(): string
    {
        return 'FlyTo';
    }
}
