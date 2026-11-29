<?php

namespace Geo\Model;

use Geo\Exception\InvalidArgumentException;

/**
 * Validates GPX time text. The original string is kept so fractional seconds
 * survive a round-trip, while programmatic values expose a DateTimeImmutable.
 *
 * An `xsd:dateTime` timezone is optional; a value without one is interpreted
 * as UTC.
 *
 * @internal
 */
final class TimeString
{
    private function __construct()
    {
    }

    public static function assert(?string $value): void
    {
        if ($value === null) {
            return;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(Z|[+-]\d{2}:\d{2})?$/', $value, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Invalid time string "%s": expected an XML dateTime.',
                $value
            ));
        }
        if (isset($matches[1]) && !self::isValidTimezone($matches[1])) {
            throw new InvalidArgumentException(sprintf(
                'Invalid time string "%s": the timezone must be Z or between -14:00 and +14:00.',
                $value
            ));
        }

        self::parse($value);
    }

    /**
     * An XML Schema timezone is `Z` or `+hh:mm`/`-hh:mm` with a magnitude up
     * to exactly 14:00.
     */
    public static function isValidTimezone(string $timezone): bool
    {
        if ($timezone === 'Z') {
            return true;
        }
        if (preg_match('/^[+-](\d{2}):(\d{2})$/', $timezone, $matches) !== 1) {
            return false;
        }
        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];

        return $minutes <= 59 && ($hours < 14 || ($hours === 14 && $minutes === 0));
    }

    public static function parse(string $value): \DateTimeImmutable
    {
        $normalized = (string) preg_replace('/(\.\d{6})\d+/', '$1', $value);
        try {
            $dateTime = new \DateTimeImmutable($normalized, new \DateTimeZone('UTC'));
        } catch (\Exception $exception) {
            throw new InvalidArgumentException(sprintf('Invalid time string "%s".', $value), 0, $exception);
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new InvalidArgumentException(sprintf('Invalid time string "%s".', $value));
        }

        return $dateTime;
    }
}
