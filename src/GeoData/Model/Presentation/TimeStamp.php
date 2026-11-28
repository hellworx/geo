<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML TimeStamp (or gx:TimeStamp).
 */
final class TimeStamp extends TimePrimitive
{
    public const NS_KML = 'http://www.opengis.net/kml/2.2';
    public const NS_GX = 'http://www.google.com/kml/ext/2.2';

    private KmlTime $when;

    public function __construct(KmlTime $when, string $namespace = self::NS_KML)
    {
        parent::__construct($namespace);
        if (!in_array($namespace, [self::NS_KML, self::NS_GX], true)) {
            throw new InvalidArgumentException('A KML TimeStamp namespace must be the KML or gx namespace.');
        }

        $this->when = $when;
    }

    public function getWhen(): KmlTime
    {
        return $this->when;
    }

    public function getElementName(): string
    {
        return self::ELEMENT_TIMESTAMP;
    }
}
