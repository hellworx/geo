<?php

namespace Geo\Model\Extension;

use Geo\Exception\InvalidArgumentException;

final class ExtensionBag
{
    /** @var list<XmlElement> */
    private array $elements = [];

    /**
     * @param array<int, XmlElement> $elements
     */
    public function __construct(array $elements = [])
    {
        $elements = array_values($elements);
        /** @var array<int, mixed> $input */
        $input = $elements;
        foreach ($input as $index => $element) {
            if (!$element instanceof XmlElement) {
                throw new InvalidArgumentException(sprintf(
                    'ExtensionBag element at index %d must be an instance of %s.',
                    $index,
                    XmlElement::class
                ));
            }
        }
        $this->elements = $elements;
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
