<?php

namespace Geo\Exception;

/**
 * Thrown when input data cannot be parsed, for example malformed GPX, GeoJSON,
 * KML or KMZ documents and invalid coordinate strings.
 */
class ParseException extends RuntimeException
{
}
