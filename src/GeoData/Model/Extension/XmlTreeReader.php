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
    private function __construct()
    {
    }

    /**
     * Reads the child elements of the current, already entered element into a
     * bag and consumes that element's end tag.
     */
    public static function readBag(\XMLReader $reader, ExtensionBag $bag, string $context): void
    {
        if ($reader->isEmptyElement) {
            return;
        }

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                return;
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                $bag->add(self::readElement($reader));
            }
        }

        throw new ParseException('Unexpected end of ' . $context . '.');
    }

    /**
     * Reads the current element including attributes, namespace declarations,
     * descendant elements and mixed text content.
     */
    public static function readElement(\XMLReader $reader): XmlElement
    {
        $element = new XmlElement(
            $reader->namespaceURI,
            $reader->localName,
            $reader->prefix !== '' ? $reader->prefix : null
        );

        $qnamePrefixes = [];
        if ($reader->hasAttributes) {
            $reader->moveToFirstAttribute();
            do {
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

        $depth = $reader->depth;
        while ($reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->depth === $depth) {
                break;
            }
            if ($reader->nodeType === \XMLReader::ELEMENT) {
                $element->addChild(self::readElement($reader));
            } elseif (
                $reader->nodeType === \XMLReader::TEXT
                || $reader->nodeType === \XMLReader::CDATA
                || $reader->nodeType === \XMLReader::WHITESPACE
                || $reader->nodeType === \XMLReader::SIGNIFICANT_WHITESPACE
            ) {
                $element->addChild($reader->value);
            }
        }

        return $element;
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
