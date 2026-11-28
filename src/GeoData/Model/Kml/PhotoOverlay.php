<?php

namespace GeoData\Model\Kml;

use GeoData\Exception\InvalidArgumentException;
use GeoData\Model\Kml\Geometry\Point;
use GeoData\Model\Presentation\ImagePyramid;
use GeoData\Model\Presentation\ResourceLink;
use GeoData\Model\Presentation\ViewVolume;

/**
 * KML PhotoOverlay: a photograph placed in 3D space.
 */
final class PhotoOverlay extends AbstractFeature
{
    public const SHAPE_RECTANGLE = 'rectangle';
    public const SHAPE_CYLINDER = 'cylinder';
    public const SHAPE_SPHERE = 'sphere';

    private ?float $rotation;
    private ?ViewVolume $viewVolume;
    private ?ImagePyramid $imagePyramid;
    private ?Point $point;
    private ?string $shape;
    private ?ResourceLink $icon;

    public function __construct(
        ?float $rotation = null,
        ?ViewVolume $viewVolume = null,
        ?ImagePyramid $imagePyramid = null,
        ?Point $point = null,
        ?string $shape = null,
        ?ResourceLink $icon = null,
        ?string $id = null,
        ?string $targetId = null
    ) {
        parent::__construct($id, $targetId);
        if ($rotation !== null && !is_finite($rotation)) {
            throw new InvalidArgumentException('KML PhotoOverlay rotation must be finite.');
        }
        if ($shape !== null && !in_array($shape, [self::SHAPE_RECTANGLE, self::SHAPE_CYLINDER, self::SHAPE_SPHERE], true)) {
            throw new InvalidArgumentException('Invalid KML PhotoOverlay shape.');
        }

        $this->rotation = $rotation;
        $this->viewVolume = $viewVolume;
        $this->imagePyramid = $imagePyramid;
        $this->point = $point;
        $this->shape = $shape;
        $this->icon = $icon;
    }

    public function getRotation(): ?float
    {
        return $this->rotation;
    }

    public function getViewVolume(): ?ViewVolume
    {
        return $this->viewVolume;
    }

    public function getImagePyramid(): ?ImagePyramid
    {
        return $this->imagePyramid;
    }

    public function getPoint(): ?Point
    {
        return $this->point;
    }

    public function getShape(): ?string
    {
        return $this->shape;
    }

    public function getIcon(): ?ResourceLink
    {
        return $this->icon;
    }

    public function setRotation(?float $rotation): void
    {
        if ($rotation !== null && !is_finite($rotation)) {
            throw new InvalidArgumentException('KML PhotoOverlay rotation must be finite.');
        }
        $this->rotation = $rotation;
    }

    public function setViewVolume(?ViewVolume $viewVolume): void
    {
        $this->viewVolume = $viewVolume;
    }

    public function setImagePyramid(?ImagePyramid $imagePyramid): void
    {
        $this->imagePyramid = $imagePyramid;
    }

    public function setPoint(?Point $point): void
    {
        $this->point = $point;
    }

    public function setShape(?string $shape): void
    {
        if ($shape !== null && !in_array($shape, [self::SHAPE_RECTANGLE, self::SHAPE_CYLINDER, self::SHAPE_SPHERE], true)) {
            throw new InvalidArgumentException('Invalid KML PhotoOverlay shape.');
        }
        $this->shape = $shape;
    }

    public function setIcon(?ResourceLink $icon): void
    {
        $this->icon = $icon;
    }
}
