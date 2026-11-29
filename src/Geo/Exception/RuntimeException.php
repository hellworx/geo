<?php

namespace Geo\Exception;

/**
 * Generic runtime failure, for example unreadable input or an unavailable
 * extension. Extends the SPL class so existing catch blocks keep working.
 */
class RuntimeException extends \RuntimeException implements GeoException
{
}
