<?php

namespace Geo\Model\Extension;

/**
 * Small codec/factory for the common Garmin TrackPointExtension v1 sensor
 * fields. The generic extension tree remains the source of truth.
 */
final class TrackPointExtension
{
    public const NAMESPACE = 'http://www.garmin.com/xmlschemas/TrackPointExtension/v1';
    public const PREFIX = 'gpxtpx';

    public static function create(?int $heartRate = null, ?int $cadence = null, ?float $temperature = null): XmlElement
    {
        $extension = new XmlElement(self::NAMESPACE, 'TrackPointExtension', self::PREFIX);
        foreach (['hr' => $heartRate, 'cad' => $cadence, 'atemp' => $temperature] as $name => $value) {
            if ($value === null) {
                continue;
            }
            $child = new XmlElement(self::NAMESPACE, $name, self::PREFIX);
            $child->addChild((string) $value);
            $extension->addChild($child);
        }
        return $extension;
    }

    public static function findIn(ExtensionBag $extensions): ?XmlElement
    {
        foreach ($extensions->findByNamespace(self::NAMESPACE) as $element) {
            if ($element->getLocalName() === 'TrackPointExtension') {
                return $element;
            }
        }

        return null;
    }

    public static function heartRate(XmlElement $extension): ?int
    {
        return self::integer($extension, 'hr');
    }

    public static function cadence(XmlElement $extension): ?int
    {
        return self::integer($extension, 'cad');
    }

    public static function temperature(XmlElement $extension): ?float
    {
        $value = $extension->findChild('atemp', self::NAMESPACE)?->getText();
        return $value === null || !is_numeric(trim($value)) ? null : (float) $value;
    }

    private static function integer(XmlElement $extension, string $name): ?int
    {
        $value = $extension->findChild($name, self::NAMESPACE)?->getText();
        return $value === null || !is_numeric(trim($value)) ? null : (int) $value;
    }
}
