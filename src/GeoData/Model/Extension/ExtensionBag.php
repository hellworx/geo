<?php

namespace GeoData\Model\Extension;

final class ExtensionBag
{
    /** @var list<XmlElement> */
    private array $elements = [];

    /**
     * @param array<int, XmlElement> $elements
     */
    public function __construct(array $elements = [])
    {
        $this->elements = array_values($elements);
    }

    public function add(XmlElement $element): void
    {
        $this->elements[] = $element;
    }

    public function isEmpty(): bool
    {
        return $this->elements === [];
    }

    public function count(): int
    {
        return count($this->elements);
    }

    /**
     * @return list<XmlElement>
     */
    public function all(): array
    {
        return $this->elements;
    }

    /**
     * @return list<XmlElement>
     */
    public function findByNamespace(string $namespace): array
    {
        $matches = [];
        foreach ($this->elements as $element) {
            if ($element->getNamespace() === $namespace) {
                $matches[] = $element;
            }
        }
        return $matches;
    }

    public function first(): ?XmlElement
    {
        return $this->elements[0] ?? null;
    }
}
