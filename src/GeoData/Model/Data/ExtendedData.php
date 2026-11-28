<?php

namespace GeoData\Model\Data;

use GeoData\Model\Extension\ExtensionBag;

/**
 * KML ExtendedData: typed Data values, schema-backed values, and any other
 * child markup preserved verbatim.
 */
final class ExtendedData
{
    /** @var list<Data> */
    private array $data;
    /** @var list<SchemaData> */
    private array $schemaData;
    private ExtensionBag $unknown;

    /**
     * @param array<int, Data> $data
     * @param array<int, SchemaData> $schemaData
     */
    public function __construct(array $data = [], array $schemaData = [], ?ExtensionBag $unknown = null)
    {
        $this->data = array_values($data);
        $this->schemaData = array_values($schemaData);
        $this->unknown = $unknown ?? new ExtensionBag();
    }

    /**
     * @return list<Data>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * @return list<SchemaData>
     */
    public function getSchemaData(): array
    {
        return $this->schemaData;
    }

    public function getUnknown(): ExtensionBag
    {
        return $this->unknown;
    }
}
