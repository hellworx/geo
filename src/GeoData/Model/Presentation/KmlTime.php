<?php

namespace GeoData\Model\Presentation;

use GeoData\Exception\InvalidArgumentException;

/**
 * A KML time value. KML allows a full dateTime and the partial forms yyyy,
 * yyyy-mm and yyyy-mm-dd, so the original text is kept verbatim and a parsed
 * value is only offered when the text is a complete timestamp.
 */
final class KmlTime
{
    private string $text;
    private ?\DateTimeImmutable $dateTime;

    public function __construct(string $text)
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            throw new InvalidArgumentException('A KML time value must not be empty.');
        }
        if (preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/', $trimmed, $matches) === 1) {
            $month = isset($matches[2]) ? (int) $matches[2] : 1;
            $day = isset($matches[3]) ? (int) $matches[3] : 1;
            if ($month < 1 || $month > 12 || !checkdate($month, $day, (int) $matches[1])) {
                throw new InvalidArgumentException(sprintf('Invalid KML date "%s".', $trimmed));
            }
            $this->text = $trimmed;
            $this->dateTime = null;

            return;
        }

        if (preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?$/',
            $trimmed,
            $matches
        ) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid KML timestamp "%s".', $trimmed));
        }
        if (!checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            || (int) $matches[4] > 23
            || (int) $matches[5] > 59
            || (int) $matches[6] > 60
        ) {
            throw new InvalidArgumentException(sprintf('Invalid KML timestamp "%s".', $trimmed));
        }

        try {
            $dateTime = new \DateTimeImmutable($trimmed, new \DateTimeZone('UTC'));
        } catch (\Exception $exception) {
            throw new InvalidArgumentException(sprintf('Invalid KML timestamp "%s".', $trimmed), 0, $exception);
        }
        $errors = \DateTimeImmutable::getLastErrors();
        if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            throw new InvalidArgumentException(sprintf('Invalid KML timestamp "%s".', $trimmed));
        }

        $this->text = $trimmed;
        $this->dateTime = $dateTime;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getDateTime(): ?\DateTimeImmutable
    {
        return $this->dateTime;
    }

    public function isPartialDate(): bool
    {
        return $this->dateTime === null;
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
