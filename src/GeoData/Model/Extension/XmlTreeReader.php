<?php

namespace GeoData\Model\Extension;

use GeoData\Exception\ParseException;

/**
 * Reads preserved XML subtrees from an XMLReader without materialising the
 * whole document. Shared by every XML based format.
 *
 * @internal
 */
final class XmlTreeReader
{
    /** Deepest accepted extension nesting. */
    public const DEFAULT_MAX_DEPTH = 128;

    /** Largest accepted extension bag, in characters of markup and content. */
    public const DEFAULT_MAX_BYTES = 8388608;

    private function __construct()
    {
    }

    /**
     * Reads the child elements of the current, already entered element into a
     * bag and consumes that element's end tag.
     */
    public static function readBag(
        \XMLReader $reader,
        ExtensionBag $bag,
        string $context,
        int $maxDepth = self::DEFAULT_MAX_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): void {
        if ($reader->isEmptyElement) {
            return;
        }

        $bytes = 0;
        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                $bag->add(self::readElementAt($reader, 0, $maxDepth, $bytes, $maxBytes));
            }
        }

        throw new ParseException('Unexpected end of ' . $context . '.');
    }

    /**
     * Reads the current element including attributes, namespace declarations,
     * descendant elements and mixed text content.
     */
    public static function readElement(
        \XMLReader $reader,
        int $maxDepth = self::DEFAULT_MAX_DEPTH,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): XmlElement {
        $bytes = 0;

        return self::readElementAt($reader, 0, $maxDepth, $bytes, $maxBytes);
    }

    /**
     * @param int $bytes characters consumed by the enclosing bag, by reference
     */
    private static function readElementAt(
        \XMLReader $reader,
        int $depth,
        int $maxDepth,
        int &$bytes,
        int $maxBytes
    ): XmlElement {
        if ($depth > $maxDepth) {
            throw new ParseException(sprintf('Extension XML nesting exceeds the maximum depth of %d.', $maxDepth));
        }

        $element = new XmlElement(
            $reader->namespaceURI,
            $reader->localName,
            $reader->prefix !== '' ? $reader->prefix : null
        );
        $bytes += strlen($reader->namespaceURI) + strlen($reader->localName) + strlen($reader->prefix);
        self::assertWithinSize($bytes, $maxBytes);

        $qnamePrefixes = [];
        if ($reader->hasAttributes) {
            $reader->moveToFirstAttribute();
            do {
                $bytes += strlen($reader->namespaceURI) + strlen($reader->localName)
                    + strlen($reader->prefix) + strlen($reader->value);
                self::assertWithinSize($bytes, $maxBytes);
                if ($reader->namespaceURI === 'http://www.w3.org/2000/xmlns/') {
                    $prefix = $reader->prefix === 'xmlns' ? $reader->localName : '';
                    $element->addNamespace($prefix, $reader->value);
                    continue;
                }
                if (preg_match('/^([A-Za-z_][\w.-]*):/', $reader->value, $matches) === 1) {
                    $qnamePrefixes[$matches[1]] = true;
                }
                $element->addAttribute(new XmlAttribute(
                    $reader->namespaceURI !== '' ? $reader->namespaceURI : null,
                    $reader->localName,
                    $reader->value,
                    $reader->prefix !== '' ? $reader->prefix : null
                ));
            } while ($reader->moveToNextAttribute());
            $reader->moveToElement();

            // Namespace declarations inherited from ancestors are not reported
            // as attributes here; resolve QName value prefixes explicitly.
            foreach (array_keys($qnamePrefixes) as $qnamePrefix) {
                $namespace = $reader->lookupNamespace($qnamePrefix);
                if ($namespace !== null && $namespace !== '') {
                    $element->addNamespace($qnamePrefix, $namespace);
                }
            }
        }

        if ($reader->isEmptyElement) {
            return $element;
        }

        $depth += 1;
        $elementDepth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $elementDepth) {
                break;
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                $element->addChild(self::readElementAt($reader, $depth, $maxDepth, $bytes, $maxBytes));
            } elseif (
                $reader->nodeType === \XMLReader::TEXT
                || $reader->nodeType === \XMLReader::CDATA
                || $reader->nodeType === \XMLReader::WHITESPACE
                || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE
            ) {
                $bytes += strlen($reader->value);
                self::assertWithinSize($bytes, $maxBytes);
                $element->addChild($reader->value);
            }
        }

        return $element;
    }

    private static function assertWithinSize(int $bytes, int $maxBytes): void
    {
        if ($bytes > $maxBytes) {
            throw new ParseException(sprintf('Extension XML exceeds the maximum size of %d bytes.', $maxBytes));
        }
    }

    /**
     * Returns the concatenated text of the current element and consumes it,
     * skipping descendant elements.
     */
    public static function text(\XMLReader $reader): string
    {
        if ($reader->isEmptyElement) {
            return '';
        }

        $text = '';
        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if (
                $reader->nodeType === \XMLReader::TEXT
                || $reader->nodeType === \XMLReader::CDATA
                || $reader->nodeType === \XMLReader::WHITESPACE
                || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE
            ) {
                $text .= $reader->value;
            } elseif ($reader->nodeType === \XMLReader::ELEMENT) {
                self::skip($reader);
            }
        }

        return $text;
    }

    /**
     * Consumes the remainder of the current element.
     */
    public static function skip(\XMLReader $reader): void
    {
        if ($reader->isEmptyElement) {
            return;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
        }
    }
}
