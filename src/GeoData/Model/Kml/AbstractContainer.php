<?php

namespace GeoData\Model\Kml;

use GeoData\Model\Data\Schema;
use GeoData\Model\Presentation\StyleSelector;

/**
 * Base for the KML Container group: Document and Folder.
 *
 * Containers nest arbitrarily and may also hold shared styles, schemas and gx
 * tours, which are not Features but are valid Container children.
 */
abstract class AbstractContainer extends AbstractFeature
{
    /** @var list<AbstractFeature> */
    private array $features = [];
    /** @var list<StyleSelector> */
    private array $styles = [];
    /** @var list<Tour> */
    private array $tours = [];
    /** @var list<Schema> */
    private array $schemas = [];

    public function addFeature(AbstractFeature $feature): void
    {
        $this->features[] = $feature;
    }

    /**
     * @return list<AbstractFeature>
     */
    public function getFeatures(): array
    {
        return $this->features;
    }

    public function addStyle(StyleSelector $style): void
    {
        $this->styles[] = $style;
    }

    /**
     * @return list<StyleSelector>
     */
    public function getStyles(): array
    {
        return $this->styles;
    }

    public function addTour(Tour $tour): void
    {
        $this->tours[] = $tour;
    }

    /**
     * @return list<Tour>
     */
    public function getTours(): array
    {
        return $this->tours;
    }

    public function addSchema(Schema $schema): void
    {
        $this->schemas[] = $schema;
    }

    /**
     * @return list<Schema>
     */
    public function getSchemas(): array
    {
        return $this->schemas;
    }
}
