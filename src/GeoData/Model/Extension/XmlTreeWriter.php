<?php

namespace GeoData\Model\Extension;

/**
 * Writes preserved XML subtrees with XMLWriter, allocating prefixes for
 * namespaces that are not already known and declaring them only when needed.
 *
 * @internal
 */
final class XmlTreeWriter
{
    /** @var array<string, string> namespace URI to prefix */
    private array $prefixes;

    private int $counter = 0;

    /**
     * @param array<string, string> $knownPrefixes namespace URI to preferred prefix
     */
    public function __construct(array $knownPrefixes = [])
    {
        $this->prefixes = $knownPrefixes;
    }

    /**
     * Writes a whole bag as a single wrapper element, or nothing when it is empty.
     *
     * @param array<string, string> $inScope prefix to namespace URI already declared
     */
    public function writeBag(
        \XMLWriter $writer,
        ExtensionBag $bag,
        string $wrapper,
        array $inScope,
        string $fieldPrefix = 'extension'
    ): void {
        if ($bag->isEmpty()) {
            return;
        }

        // Indentation would inject whitespace into mixed-content subtrees and
        // corrupt their semantic round-trip.
        $writer->setIndent(false);
        $writer->startElement($wrapper);
        foreach ($bag->all() as $element) {
            $declared = $inScope;
            $this->writeElement($writer, $element, $declared, $fieldPrefix);
        }
        $writer->endElement();
        $writer->setIndent(true);
    }

    /**
     * @param array<string, string> $declared prefix to namespace URI already declared
     */
    public function writeElement(\XMLWriter $writer, XmlElement $element, array &$declared, string $fieldPrefix): void
    {
        $namespace = $element->getNamespace();
        $prefix = $element->getPrefix();

        if ($namespace === '') {
            $prefix = '';
        } else {
            $prefix = $prefix ?? $this->prefixFor($namespace);
        }

        $writer->startElement($prefix === '' ? $element->getLocalName() : $prefix . ':' . $element->getLocalName());

        if (($declared[$prefix] ?? null) !== $namespace) {
            $writer->writeAttribute($prefix === '' ? 'xmlns' : 'xmlns:' . $prefix, $namespace);
            $declared[$prefix] = $namespace;
        }

        foreach ($element->getNamespaces() as $declaredPrefix => $declaredNamespace) {
            if (($declared[$declaredPrefix] ?? null) === $declaredNamespace) {
                continue;
            }
            $writer->writeAttribute(
                $declaredPrefix === '' ? 'xmlns' : 'xmlns:' . $declaredPrefix,
                $declaredNamespace
            );
            $declared[$declaredPrefix] = $declaredNamespace;
        }

        foreach ($element->getAttributes() as $attribute) {
            $this->assertValidString($attribute->getValue(), $fieldPrefix . ' attribute');
            $attributeNamespace = $attribute->getNamespace();
            if ($attributeNamespace === null) {
                $writer->writeAttribute($attribute->getLocalName(), $attribute->getValue());
                continue;
            }

            $attributePrefix = $attribute->getPrefix();
            if ($attributePrefix === null || $attributePrefix === '') {
                $attributePrefix = $this->prefixFor($attributeNamespace);
            }
            if (($declared[$attributePrefix] ?? null) !== $attributeNamespace) {
                $writer->writeAttribute('xmlns:' . $attributePrefix, $attributeNamespace);
                $declared[$attributePrefix] = $attributeNamespace;
            }
            $writer->writeAttribute($attributePrefix . ':' . $attribute->getLocalName(), $attribute->getValue());
        }

        foreach ($element->getChildren() as $child) {
            if ($child instanceof XmlElement) {
                $childScope = $declared;
                $this->writeElement($writer, $child, $childScope, $fieldPrefix);
            } else {
                $this->assertValidString($child, $fieldPrefix . ' text');
                $writer->text($child);
            }
        }

        $writer->endElement();
    }

    public function writeText(\XMLWriter $writer, string $element, ?string $value, string $field): void
    {
        if ($value === null) {
            return;
        }
        $this->assertValidString($value, $field);
        $writer->writeElement($element, $value);
    }

    /**
     * Validates a string against XML 1.0 and writes it as an attribute value.
     */
    public function writeAttribute(\XMLWriter $writer, string $name, ?string $value, string $field): void
    {
        if ($value === null) {
            return;
        }
        $this->assertValidString($value, $field);
        $writer->writeAttribute($name, $value);
    }

    private function prefixFor(string $namespace): string
    {
        if (!isset($this->prefixes[$namespace])) {
            $this->counter++;
            $this->prefixes[$namespace] = 'ns' . $this->counter;
        }

        return $this->prefixes[$namespace];
    }

    private function assertValidString(string $value, string $field): void
    {
        if (preg_match('//u', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('%s must be valid UTF-8.', $field));
        }
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            throw new \InvalidArgumentException(sprintf('%s contains invalid XML characters.', $field));
        }
    }
}
