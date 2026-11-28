<?php

namespace GeoData\Model\Data;

use GeoData\Model\Extension\ExtensionBag;

/**
 * KML SchemaData: values for one schema, including gx sensor arrays.
 */
final class SchemaData
{
    private ?string $schemaUrl;
    /** @var list<SimpleData> */
    private array $simpleData;
    /** @var list<GxSimpleArrayData> */
    private array $arrays;
    private ExtensionBag $unknown;

    /**
     * @param array<int, SimpleData> $simpleData
     * @param array<int, GxSimpleArrayData> $arrays
     */
    public function __construct(
        ?string $schemaUrl = null,
        array $simpleData = [],
        array $arrays = [],
        ?ExtensionBag $unknown = null
    ) {
        $this->schemaUrl = $schemaUrl;
        $this->simpleData = array_values($simpleData);
        $this->arrays = array_values($arrays);
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    public function getSchemaUrl(): ?string
    {
        return $this->schemaUrl;
    }

    /**
     * @return list<SimpleData>
     */
    public function getSimpleData(): array
    {
        return $this->simpleData;
    }

    /**
     * @return list<GxSimpleArrayData>
     */
    public function getArrays(): array
    {
        return $this->arrays;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
