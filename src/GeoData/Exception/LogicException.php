<?php

namespace GeoData\Exception;

/**
 * Thrown when caller code misuses the library, for example writing a track
 * point outside a track or in the wrong GPX schema order.
 */
class LogicException extends \LogicException implements GeoDataException
{
}
