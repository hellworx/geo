<?php

namespace GeoData\Model\Data;

use GeoData\Model\Kml\AbstractObject;

/**
 * KML Schema: a named collection of simple fields and gx array fields.
 */
final class Schema extends AbstractObject
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?string $name;
    /** @var list<SimpleField> */
    private array $fields;
    /** @var list<GxSimpleArrayField> */
    private array $arrayFields;

    /**
     * @param array<int, SimpleField> $fields
     * @param array<int, GxSimpleArrayField> $arrayFields
     */
    public function __construct(
        ?string $id = null,
        ?string $name = null,
        array $fields = [],
        array $arrayFields = []
    ) {
        parent::__construct($id);
        $this->name = $name;
        $this->fields = array_values($fields);
        $this->arrayFields = array_values($arrayFields);
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<SimpleField>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * @return list<GxSimpleArrayField>
     */
    public function getArrayFields(): array
    {
        return $this->arrayFields;
    }
}
