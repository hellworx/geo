<?php

namespace GeoData\Model\Data;

use GeoData\Exception\InvalidArgumentException;

/**
 * gx:SimpleArrayData: one sensor array value in a SchemaData.
 */
final class GxSimpleArrayData
{
    use \GeoData\Model\Extension\UnknownChildren;

    private string $name;
    /** @var list<string> */
    private array $values;

    /**
     * @param array<int, string> $values
     */
    public function __construct(string $name, array $values = [])
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A gx:SimpleArrayData requires a name.');
        }

        $this->name = $name;
        $this->values = array_map(static fn ($value): string => (string) $value, array_values($values));
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return list<string>
     */
    public function getValues(): array
    {
        return $this->values;
    }
}
