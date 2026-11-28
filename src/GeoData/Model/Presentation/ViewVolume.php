<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML ViewVolume: the projection volume of a PhotoOverlay.
 */
final class ViewVolume
{
    private float $leftFov;
    private float $rightFov;
    private float $bottomFov;
    private float $topFov;
    private float $near;

    public function __construct(
        float $leftFov = 0.0,
        float $rightFov = 0.0,
        float $bottomFov = 0.0,
        float $topFov = 0.0,
        float $near = 0.0
    ) {
        foreach ([
            'leftFov' => $leftFov,
            'rightFov' => $rightFov,
            'bottomFov' => $bottomFov,
            'topFov' => $topFov,
            'near' => $near,
        ] as $name => $value) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML ViewVolume %s must be finite.', $name));
            }
        }

        $this->leftFov = $leftFov;
        $this->rightFov = $rightFov;
        $this->bottomFov = $bottomFov;
        $this->topFov = $topFov;
        $this->near = $near;
    }

    public function getLeftFov(): float
    {
        return $this->leftFov;
    }

    public function getRightFov(): float
    {
        return $this->rightFov;
    }

    public function getBottomFov(): float
    {
        return $this->bottomFov;
    }

    public function getTopFov(): float
    {
        return $this->topFov;
    }

    public function getNear(): float
    {
        return $this->near;
    }
}
