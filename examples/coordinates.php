<?php

use GeoData\Algorithm\CoordinateFormatter;
use GeoData\Algorithm\CoordinateParser;

require dirname(__DIR__) . '/vendor/autoload.php';

$value = $argv[1] ?? '50°3\'52.74"N 19°56\'41.93"E';

$position = CoordinateParser::parse($value);

echo 'Input:      ', $value, "\n";
echo 'DD:         ', CoordinateFormatter::format($position, CoordinateFormatter::DD, 6), "\n";
echo 'DDM:        ', CoordinateFormatter::format($position, CoordinateFormatter::DDM, 4), "\n";
echo 'DMS:        ', CoordinateFormatter::format($position, CoordinateFormatter::DMS, 2), "\n";
echo 'Signed DD:  ', CoordinateFormatter::format($position, CoordinateFormatter::DD, 6, false), "\n";
echo 'Altitude:   ', $position->getAltitude() === null ? 'none' : $position->getAltitude() . ' m', "\n";
