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
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?$/i', $value) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Invalid time string "%s": expected an XML dateTime.',
                $value
            ));
        }

        self::parse($value);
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
