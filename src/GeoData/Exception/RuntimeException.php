<?php

namespace GeoData\Exception;

/**
 * Generic runtime failure, for example unreadable input or unavailable
 * extensions. Extends the SPL class so existing catch blocks keep working.
 */
class RuntimeException extends \RuntimeException implements GeoDataException
{
}
