<?php

namespace GeoData\Exception;

/**
 * Thrown when an argument value is invalid, for example an out-of-range
 * coordinate or a malformed name.
 */
class InvalidArgumentException extends \InvalidArgumentException implements GeoDataException
{
}
