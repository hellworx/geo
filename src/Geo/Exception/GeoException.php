<?php

namespace Geo\Exception;

/**
 * Common interface implemented by every exception thrown by this library.
 *
 * Catch this to handle any Geo error, or catch the concrete classes (or their
 * SPL counterparts) to handle specific failure kinds.
 */
interface GeoException extends \Throwable
{
}
