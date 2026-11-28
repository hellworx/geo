<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * A KML color value. KML orders the bytes as aabbggrr, which is the reverse of
 * the usual web rrggbb order; the original string is preserved verbatim so a
 * round-trip never reorders or reinterprets the digits.
 */
final class Color
{
    private string $value;

    public function __construct(string $value)
    {
        $trimmed = trim($value);
        if (preg_match('/^(?:[0-9A-Fa-f]{8}|[0-9A-Fa-f]{6})$/', $trimmed) !== 1) {
            throw new InvalidArgumentException('KML colors must be aabbggrr or rrggbb hexadecimal triplets.');
        }

        $this->value = $trimmed;
    }

    /**
     * The hexadecimal string exactly as written in the source document.
     */
    public function getValue(): string
    {
        return $this->value;
    }

    public function hasAlpha(): bool
    {
        return strlen($this->value) === 8;
    }

    public function getAlpha(): int
    {
        return $this->hasAlpha() ? (int) hexdec(substr($this->value, 0, 2)) : 255;
    }

    public function getBlue(): int
    {
        return (int) hexdec(substr($this->value, $this->hasAlpha() ? 2 : 4, 2));
    }

    public function getGreen(): int
    {
        return (int) hexdec(substr($this->value, $this->hasAlpha() ? 4 : 2, 2));
    }

    public function getRed(): int
    {
        return (int) hexdec(substr($this->value, $this->hasAlpha() ? 6 : 0, 2));
    }

    /**
     * Builds the KML aabbggrr ordering from RGBA channels.
     */
    public static function fromRgba(int $red, int $green, int $blue, int $alpha = 255): self
    {
        foreach (['red' => $red, 'green' => $green, 'blue' => $blue, 'alpha' => $alpha] as $name => $channel) {
            if ($channel < 0 || $channel > 255) {
                throw new InvalidArgumentException(sprintf('KML color channel "%s" must be between 0 and 255.', $name));
            }
        }

        return new self(sprintf('%02x%02x%02x%02x', $alpha, $blue, $green, $red));
    }

    public static function isValid(string $value): bool
    {
        return preg_match('/^(?:[0-9A-Fa-f]{8}|[0-9A-Fa-f]{6})$/', trim($value)) === 1;
    }
}
