<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * KML Camera: a virtual camera above the Earth surface.
 */
final class Camera extends AbstractView
{
    use \GeoData\Model\Extension\UnknownChildren;

    private ?float $longitude;
    private ?float $latitude;
    private ?float $altitude;
    private ?float $heading;
    private ?float $tilt;
    private ?float $roll;
    private ?string $altitudeMode;
    private string $altitudeModeNamespace;

    public function __construct(
        ?float $longitude = null,
        ?float $latitude = null,
        ?float $altitude = null,
        ?float $heading = null,
        ?float $tilt = null,
        ?float $roll = null,
        ?string $altitudeMode = null,
        ?TimePrimitive $timePrimitive = null,
        string $altitudeModeNamespace = TimeStamp::NS_KML
    ) {
        parent::__construct($timePrimitive);
        self::validateCoordinates($longitude, $latitude);
        foreach (['altitude' => $altitude, 'heading' => $heading, 'tilt' => $tilt, 'roll' => $roll] as $name => $value) {
            if ($value !== null && !is_finite($value)) {
                throw new InvalidArgumentException(sprintf('KML Camera %s must be finite.', $name));
            }
        }
        if ($altitudeMode !== null && !KmlValues::isAltitudeMode($altitudeMode)) {
            throw new InvalidArgumentException('Invalid KML Camera altitudeMode.');
        }
        if (!in_array($altitudeModeNamespace, [TimeStamp::NS_KML, TimeStamp::NS_GX], true)) {
            throw new InvalidArgumentException('A KML altitudeMode namespace must be the KML or gx namespace.');
        }

        $this->longitude = $longitude;
        $this->latitude = $latitude;
        $this->altitude = $altitude;
        $this->heading = $heading;
        $this->tilt = $tilt;
        $this->roll = $roll;
        $this->altitudeMode = $altitudeMode;
        $this->altitudeModeNamespace = $altitudeModeNamespace;
    }

    public function getLongitude(): ?float
    {
        return $this->longitude;
    }

    public function getLatitude(): ?float
    {
        return $this->latitude;
    }

    public function getAltitude(): ?float
    {
        return $this->altitude;
    }

    public function getHeading(): ?float
    {
        return $this->heading;
    }

    public function getTilt(): ?float
    {
        return $this->tilt;
    }

    public function getRoll(): ?float
    {
        return $this->roll;
    }

    public function getAltitudeMode(): ?string
    {
        return $this->altitudeMode;
    }

    public function getAltitudeModeNamespace(): string
    {
        return $this->altitudeModeNamespace;
    }

    public function getElementName(): string
    {
        return self::ELEMENT_CAMERA;
    }

    private static function validateCoordinates(?float $longitude, ?float $latitude): void
    {
        if ($longitude !== null && (!is_finite($longitude) || $longitude < -180.0 || $longitude > 180.0)) {
            throw new InvalidArgumentException('KML Camera longitude must be between -180 and 180.');
        }
        if ($latitude !== null && (!is_finite($latitude) || $latitude < -90.0 || $latitude > 90.0)) {
            throw new InvalidArgumentException('KML Camera latitude must be between -90 and 90.');
        }
    }
}
