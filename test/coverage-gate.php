<?php

/**
 * Fails when line coverage drops below the floor recorded in the Makefile.
 *
 * Usage: php test/coverage-gate.php <floor-percent> <clover.xml>
 */

$floor = isset($argv[1]) ? (float) $argv[1] : -1.0;
$path = $argv[2] ?? '';
if ($floor < 0 || $path === '' || !is_file($path)) {
    fwrite(STDERR, "usage: php test/coverage-gate.php <floor-percent> <clover.xml>\n");
    exit(2);
}

$clover = @simplexml_load_file($path);
if ($clover === false) {
    fwrite(STDERR, sprintf("Unable to read Clover report \"%s\".\n", $path));
    exit(2);
}

$covered = 0;
$total = 0;
$files = [];
foreach ($clover->project->file as $file) {
    $statements = (int) $file->metrics['statements'];
    $coveredStatements = (int) $file->metrics['coveredstatements'];
    if ($statements === 0) {
        continue;
    }
    $total += $statements;
    $covered += $coveredStatements;
    $files[(string) $file['name']] = [$coveredStatements, $statements];
}

if ($total === 0) {
    fwrite(STDERR, "Clover report contains no statements.\n");
    exit(2);
}

$percent = 100 * $covered / $total;
printf("Line coverage: %.2f%% (%d/%d statements), floor %.2f%%\n", $percent, $covered, $total, $floor);

if ($percent >= $floor) {
    exit(0);
}

uasort($files, static function (array $a, array $b): int {
    return ($a[0] / $a[1]) <=> ($b[0] / $b[1]);
});

fwrite(STDERR, "Coverage is below the floor. Least covered files:\n");
foreach (array_slice($files, 0, 10, true) as $name => $counts) {
    fwrite(STDERR, sprintf(
        "  %5.1f%% %s\n",
        100 * $counts[0] / $counts[1],
        str_replace(dirname(__DIR__) . '/', '', $name)
    ));
}

exit(1);
