<?php

namespace Geo\Model\Extension;

use Geo\Exception\InvalidArgumentException;

/**
 * Writes preserved XML subtrees with XMLWriter, allocating prefixes for
 * namespaces that are not already known and declaring them only when needed.
 *
 * @internal
 */
final class XmlTreeWriter
{
    /** Deepest accepted extension nesting. */
    public const DEFAULT_MAX_DEPTH = 128;

    /** Largest accepted extension bag, in characters of markup and content. */
    public const DEFAULT_MAX_BYTES = 8388608;

    /** @var array<string, string> namespace URI to prefix */
    private array $prefixes;

    private int $counter = 0;

    private int $maxDepth;

    private int $maxBytes;

    private int $bytes = 0;

    /**
     * @param array<string, string> $knownPrefixes namespace URI to preferred prefix
     */
    public function __construct(
        array $knownPrefixes = [],
        int $maxDepth = self::DEFAULT_MAX_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ) {
        $this->prefixes = $knownPrefixes;
        $this->maxDepth = $maxDepth;
        $this->maxBytes = $maxBytes;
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

        $this->assertValidQName($wrapper, $fieldPrefix . ' wrapper name');
        $this->bytes = 0;

        // Indentation would inject whitespace into mixed-content subtrees and
        // corrupt their semantic round-trip.
        $writer->setIndent(false);
        $writer->startElement($wrapper);
        foreach ($bag->all() as $element) {
            $declared = $inScope;
            $this->writeElementAt($writer, $element, $declared, $fieldPrefix, 0);
        }
        $writer->endElement();
        $writer->setIndent(true);
    }

    /**
     * @internal Kept as a narrow low-level entry point; library writers emit
     *     extensions through {@see write()}.
     *
     * @param array<string, string> $declared prefix to namespace URI already declared
     */
    public function writeElement(\XMLWriter $writer, XmlElement $element, array &$declared, string $fieldPrefix): void
    {
        $this->bytes = 0;
        $this->writeElementAt($writer, $element, $declared, $fieldPrefix, 0);
    }

    /**
     * @param array<string, string> $declared prefix to namespace URI already declared
     */
    private function writeElementAt(
        \XMLWriter $writer,
        XmlElement $element,
        array &$declared,
        string $fieldPrefix,
        int $depth
    ): void {
        if ($depth > $this->maxDepth) {
            throw new InvalidArgumentException(
                sprintf('Extension XML nesting exceeds the maximum depth of %d.', $this->maxDepth)
            );
        }

        $namespace = $element->getNamespace();
        $this->assertValidElement($element, $fieldPrefix);
        $this->count(strlen($namespace) + strlen($element->getLocalName()));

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
            $this->count(strlen($prefix) + strlen($boundNamespace) + 6);
            $writer->writeAttribute($prefix === '' ? 'xmlns' : 'xmlns:' . $prefix, $boundNamespace);
        }

        foreach ($element->getAttributes() as $index => $attribute) {
            $value = $attribute->getValue();
            $this->assertValidString($value, $fieldPrefix . ' attribute');
            $value = $this->rewriteAttributeValue($attribute, $value, $remaps);
            $this->count(strlen($attribute->getLocalName()) + strlen($value) + 4);
            if ($attribute->getNamespace() === null) {
                $writer->writeAttribute($attribute->getLocalName(), $value);
                continue;
            }
            $writer->writeAttribute(
                $attributePrefixes[$index] . ':' . $attribute->getLocalName(),
                $value
            );
        }

        foreach ($element->getChildren() as $child) {
            if ($child instanceof XmlElement) {
                $childScope = $scope;
                $this->writeElementAt($writer, $child, $childScope, $fieldPrefix, $depth + 1);
            } else {
                $this->assertValidString($child, $fieldPrefix . ' text');
                $this->count(strlen($child));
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
        $this->assertValidQName($element, $field . ' element name');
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
        $this->assertValidQName($name, $field . ' attribute name');
        $this->assertValidString($value, $field);
        $writer->writeAttribute($name, $value);
    }

    /**
     * Rewrites the value of the one attribute type whose content is defined as
     * a QName, `xsi:type`. Every other attribute value is opaque data: a colon
     * in a URL or in a plain note must not be treated as a prefix.
     *
     * @param array<string, string> $remaps old prefix to replacement prefix
     */
    private function rewriteAttributeValue(XmlAttribute $attribute, string $value, array $remaps): string
    {
        if (
            $attribute->getNamespace() !== 'http://www.w3.org/2001/XMLSchema-instance'
            || $attribute->getLocalName() !== 'type'
        ) {
            return $value;
        }

        return $this->rewriteQNames($value, $remaps);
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

    private function count(int $characters): void
    {
        $this->bytes += $characters;
        if ($this->bytes > $this->maxBytes) {
            throw new InvalidArgumentException(
                sprintf('Extension XML exceeds the maximum size of %d bytes.', $this->maxBytes)
            );
        }
    }

    private function assertValidElement(XmlElement $element, string $fieldPrefix): void
    {
        $prefix = $element->getPrefix();
        if ($prefix !== null) {
            $this->assertValidName($prefix, $fieldPrefix . ' prefix');
        }
        $this->assertValidName($element->getLocalName(), $fieldPrefix . ' element name');
        if ($element->getNamespace() !== '') {
            $this->assertValidNamespace($element->getNamespace(), $fieldPrefix . ' namespace');
        }

        foreach ($element->getNamespaces() as $recordedPrefix => $recordedNamespace) {
            if ($recordedPrefix !== '') {
                $this->assertValidName($recordedPrefix, $fieldPrefix . ' namespace prefix');
            }
            if ($recordedNamespace !== '') {
                $this->assertValidNamespace($recordedNamespace, $fieldPrefix . ' namespace');
            }
        }

        foreach ($element->getAttributes() as $attribute) {
            $attributePrefix = $attribute->getPrefix();
            if ($attributePrefix !== null) {
                $this->assertValidName($attributePrefix, $fieldPrefix . ' attribute prefix');
            }
            $this->assertValidName($attribute->getLocalName(), $fieldPrefix . ' attribute name');
            if ($attribute->getNamespace() !== null) {
                $this->assertValidNamespace($attribute->getNamespace(), $fieldPrefix . ' attribute namespace');
            }
        }
    }

    /**
     * A QName is one optional NCName prefix followed by an NCName, separated by
     * a single colon.
     */
    private function assertValidQName(string $name, string $field): void
    {
        $parts = explode(':', $name);
        if (count($parts) > 2) {
            throw new InvalidArgumentException(sprintf('%s "%s" is not a valid XML QName.', $field, $name));
        }
        foreach ($parts as $part) {
            $this->assertValidName($part, $field);
        }
    }

    private function assertValidName(string $name, string $field): void
    {
        if (preg_match('/^[_\p{L}][-.\p{L}\p{N}\p{M}\x{B7}]*$/u', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('%s "%s" is not a valid XML name.', $field, $name));
        }
    }

    private function assertValidNamespace(string $uri, string $field): void
    {
        if ($uri === '') {
            throw new InvalidArgumentException(sprintf('%s must not be empty.', $field));
        }
        $this->assertValidString($uri, $field);
        if (preg_match('/\s/u', $uri) === 1) {
            throw new InvalidArgumentException(sprintf('%s "%s" must not contain whitespace.', $field, $uri));
        }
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
