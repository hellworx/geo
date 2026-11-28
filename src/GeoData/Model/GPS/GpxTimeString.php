<?php

namespace GeoData\Model\GPS;

use GeoData\Exception\InvalidArgumentException;

/**
 * Validates GPX `time` text. The original string is kept so fractional
 * seconds survive a round-trip, but only strings that are a real `xsd:dateTime`
 * with a timezone may reach a writer.
 *
 * @internal
 */
final class GpxTimeString
{
    private function __construct()
    {
    }

    public static function assert(?string $value): void
    {
        if ($value === null) {
            return;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/i', $value) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Invalid GPX time string "%s": expected an XML dateTime with a timezone.',
                $value
            ));
        }

        $normalized = (string) preg_replace('/(\.\d{6})\d+/', '$1', $value);
        try {
            new \DateTimeImmutable($normalized, new \DateTimeZone('UTC'));
        } catch (\Exception $exception) {
            throw new InvalidArgumentException(sprintf('Invalid GPX time string "%s".', $value), 0, $exception);
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new InvalidArgumentException(sprintf('Invalid GPX time string "%s".', $value));
        }
    }
}
