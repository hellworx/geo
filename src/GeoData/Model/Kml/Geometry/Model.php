<?php

namespace GeoData\Model\Kml\Geometry;

use GeoData\Model\Presentation\PlacedModel;

/**
 * KML Model geometry: a placed 3D model.
 */
final class Model extends AbstractGeometry
{
    private ?PlacedModel $model;

    public function __construct(?PlacedModel $model = null, ?string $id = null, ?string $targetId = null)
    {
        parent::__construct($id, $targetId);
        $this->model = $model;
    }

    public function getModel(): ?PlacedModel
    {
        return $this->model;
    }
}
