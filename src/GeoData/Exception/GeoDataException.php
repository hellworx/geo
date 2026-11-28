<?php

namespace GeoData\Exception;

/**
 * Common interface implemented by every exception thrown by this library.
 *
 * Catch this to handle any GeoData error, or catch the concrete classes
 * (or their SPL counterparts) to handle specific failure kinds.
 */
interface GeoDataException extends \Throwable
{
}
