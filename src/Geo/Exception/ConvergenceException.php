<?php

namespace Geo\Exception;

/**
 * Thrown when an iterative algorithm, for example Vincenty distance, fails to
 * converge.
 */
class ConvergenceException extends RuntimeException
{
}
