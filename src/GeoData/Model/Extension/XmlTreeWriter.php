<?php

namespace GeoData\Model\Extension;

use GeoData\Exception\InvalidArgumentException;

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

        /*
         * Resolve every prefix binding before writing: the declarations
         * recorded on the element, the element namespace and each attribute
         * namespace. A prefix may be declared at most once on an element, so
         * a recorded prefix that collides with an inherited binding of a
         * different namespace is remapped to a fresh prefix.
         */
        $scope = $declared;
        $bindings = [];
        /** @var array<string, string> $remaps old prefix to replacement prefix */
        $remaps = [];

        $claim = function (string $ns, ?string $preferred) use (&$scope, &$bindings): string {
            $existing = array_search($ns, $scope, true);
            if (is_string($existing)) {
                return $existing;
            }
            if ($preferred !== null && $preferred !== '' && !array_key_exists($preferred, $scope)) {
                $scope[$preferred] = $ns;
                $bindings[$preferred] = $ns;

                return $preferred;
            }
            $prefix = $this->prefixFor($ns, $scope);
            $scope[$prefix] = $ns;
            $bindings[$prefix] = $ns;

            return $prefix;
        };

        // A namespaced attribute can never use the default namespace prefix.
        $claimAttribute = function (string $ns, ?string $preferred) use (&$scope, &$bindings, $claim): string {
            $prefix = $claim($ns, $preferred);
            if ($prefix !== '') {
                return $prefix;
            }
            $prefix = $this->prefixFor($ns, $scope);
            $scope[$prefix] = $ns;
            $bindings[$prefix] = $ns;

            return $prefix;
        };

        foreach ($element->getNamespaces() as $recordedPrefix => $recordedNamespace) {
            if ($recordedNamespace === '') {
                // An empty binding is an undeclaration, handled below.
                continue;
            }
            if (($scope[$recordedPrefix] ?? null) === $recordedNamespace) {
                continue;
            }
            if (array_key_exists($recordedPrefix, $scope)) {
                // The prefix already carries another namespace here; remap.
                $remaps[$recordedPrefix] = $claim($recordedNamespace, null);
                continue;
            }
            $scope[$recordedPrefix] = $recordedNamespace;
            $bindings[$recordedPrefix] = $recordedNamespace;
        }

        if ($namespace === '') {
            // Keep the element in no namespace even when an ancestor declared
            // a default namespace, unless it already is the empty namespace.
            if (($scope[''] ?? '') !== '') {
                $scope[''] = '';
                $bindings[''] = '';
            }
            $elementPrefix = '';
        } else {
            $elementPrefix = $claim($namespace, $element->getPrefix());
        }

        $attributePrefixes = [];
        foreach ($element->getAttributes() as $index => $attribute) {
            $attributeNamespace = $attribute->getNamespace();
            if ($attributeNamespace === null) {
                continue;
            }
            $attributePrefix = $attribute->getPrefix();
            if ($attributePrefix !== null && $attributePrefix !== '' && isset($remaps[$attributePrefix])) {
                $attributePrefixes[$index] = $remaps[$attributePrefix];
                continue;
            }
            $attributePrefixes[$index] = $claimAttribute($attributeNamespace, $attributePrefix);
        }

        $writer->startElement(
            $elementPrefix === '' ? $element->getLocalName() : $elementPrefix . ':' . $element->getLocalName()
        );

        foreach ($bindings as $prefix => $boundNamespace) {
            $writer->writeAttribute($prefix === '' ? 'xmlns' : 'xmlns:' . $prefix, $boundNamespace);
        }

        foreach ($element->getAttributes() as $index => $attribute) {
            $value = $attribute->getValue();
            $this->assertValidString($value, $fieldPrefix . ' attribute');
            if ($attribute->getNamespace() === null) {
                $writer->writeAttribute($attribute->getLocalName(), $this->rewriteQNames($value, $remaps));
                continue;
            }
            $writer->writeAttribute(
                $attributePrefixes[$index] . ':' . $attribute->getLocalName(),
                $this->rewriteQNames($value, $remaps)
            );
        }

        foreach ($element->getChildren() as $child) {
            if ($child instanceof XmlElement) {
                $childScope = $scope;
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

    /**
     * Rewrites QName prefixes in an attribute value when a recorded prefix had
     * to be remapped to a different one.
     *
     * @param array<string, string> $remaps old prefix to replacement prefix
     */
    private function rewriteQNames(string $value, array $remaps): string
    {
        if ($remaps === []) {
            return $value;
        }
        foreach ($remaps as $old => $replacement) {
            if ($old === $replacement) {
                continue;
            }
            $value = (string) preg_replace('/(?<![\w.-])' . preg_quote($old, '/') . ':/', $replacement . ':', $value);
        }

        return $value;
    }

    /**
     * @param array<string, string> $scope prefix to namespace URI visible on the element
     */
    private function prefixFor(string $namespace, array $scope): string
    {
        $prefix = $this->prefixes[$namespace] ?? null;
        if ($prefix !== null && !array_key_exists($prefix, $scope)) {
            return $prefix;
        }

        do {
            $this->counter++;
            $prefix = 'ns' . $this->counter;
        } while (array_key_exists($prefix, $scope));
        $this->prefixes[$namespace] = $prefix;

        return $prefix;
    }

    private function assertValidString(string $value, string $field): void
    {
        if (preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('%s must be valid UTF-8.', $field));
        }
        if (preg_match('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', $value) === 1) {
            throw new InvalidArgumentException(sprintf('%s contains invalid XML characters.', $field));
        }
    }
}
