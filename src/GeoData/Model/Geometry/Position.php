<?php

namespace GeoData\Model\Geometry;

use GeoData\Exception\InvalidArgumentException;

/**
 * A longitude/latitude position, optionally with altitude and extra ordinates.
 *
 * Ordered as longitude, latitude (GeoJSON order). Additional ordinates are
 * preserved without assigning any semantics to them.
 */
final class Position
{
    private float $longitude;
    private float $latitude;
    private ?float $altitude;
    /** @var list<float> */
    private array $additional;

    /**
     * @param array<int, mixed> $additional
     */
    public function __construct(float $longitude, float $latitude, ?float $altitude = null, array $additional = [])
    {
        if (!is_finite($longitude) || $longitude < -180.0 || $longitude > 180.0) {
            throw new InvalidArgumentException('Longitude must be a finite value between -180 and 180.');
        }
        if (!is_finite($latitude) || $latitude < -90.0 || $latitude > 90.0) {
            throw new InvalidArgumentException('Latitude must be a finite value between -90 and 90.');
        }
        if ($altitude !== null && !is_finite($altitude)) {
            throw new InvalidArgumentException('Altitude must be finite or null.');
        }
        if ($altitude === null && $additional !== []) {
            throw new InvalidArgumentException('Additional ordinates require an altitude.');
        }
        foreach ($additional as $value) {
            if (!is_float($value) && !is_int($value)) {
                throw new InvalidArgumentException('Additional ordinates must be numeric.');
            }
            if (!is_finite((float) $value)) {
                throw new InvalidArgumentException('Additional ordinates must be finite.');
            }
        }

        $this->longitude = $longitude;
        $this->latitude = $latitude;
        $this->altitude = $altitude;
        $this->additional = array_map(static fn ($value): float => (float) $value, array_values($additional));
    }

    /**
     * @param array<int, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        if (count($values) < 2) {
            throw new InvalidArgumentException('A position needs at least longitude and latitude.');
        }
        $values = array_values($values);
        foreach ($values as $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException('Position ordinates must be JSON numbers.');
            }
            if (!is_finite((float) $value)) {
                throw new InvalidArgumentException('Position ordinates must be finite.');
            }
        }

        $altitude = array_key_exists(2, $values) ? (float) $values[2] : null;
        $additional = array_slice($values, 3);

        return new self((float) $values[0], (float) $values[1], $altitude, $additional);
    }

    public function getLongitude(): float
    {
        return $this->longitude;
    }

    public function getLatitude(): float
    {
        return $this->latitude;
    }

    public function getAltitude(): ?float
    {
        return $this->altitude;
    }

    /**
     * @return list<float>
     */
    public function getAdditional(): array
    {
        return $this->additional;
    }

    public function hasAltitude(): bool
    {
        return $this->altitude !== null;
    }

    /**
     * @return list<float>
     */
    public function toArray(): array
    {
        $values = [$this->longitude, $this->latitude];
        if ($this->altitude !== null) {
            $values[] = $this->altitude;
        }
        foreach ($this->additional as $value) {
            $values[] = $value;
        }
        return $values;
    }

    public function equals(Position $other, float $epsilon = 1e-9): bool
    {
        if (abs($this->longitude - $other->longitude) > $epsilon) {
            return false;
        }
        if (abs($this->latitude - $other->latitude) > $epsilon) {
            return false;
        }
        $a = $this->altitude;
        $b = $other->altitude;
        if ($a === null || $b === null) {
            if ($a !== $b) {
                return false;
            }
        } elseif (abs($a - $b) > $epsilon) {
            return false;
        }
        return $this->additional === $other->additional;
    }
}
