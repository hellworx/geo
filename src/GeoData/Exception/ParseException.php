<?php

namespace GeoData\Exception;

/**
 * Thrown when input data cannot be parsed, for example malformed GPX, KML,
 * KMZ or GeoJSON documents and invalid coordinate strings.
 */
class ParseException extends RuntimeException
{
}
