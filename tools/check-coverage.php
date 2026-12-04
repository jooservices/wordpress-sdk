<?php

declare(strict_types=1);

$path = $argv[1] ?? '';
$threshold = isset($argv[2]) ? (float) $argv[2] : 100.0;
if (! is_file($path) || $threshold < 0 || $threshold > 100) {
    fwrite(STDERR, "Usage: php tools/check-coverage.php <clover.xml> <percentage>\n");
    exit(2);
}

$report = simplexml_load_file($path);
if ($report === false) {
    fwrite(STDERR, "Could not read Clover report.\n");
    exit(2);
}

$files = $report->xpath('//file');
if ($files === false || $files === []) {
    fwrite(STDERR, "Clover report has no source files.\n");
    exit(2);
}

$failures = [];
foreach ($files as $file) {
    $name = (string) $file['name'];
    $metrics = $file->metrics;
    $total = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];
    if ($total === 0) {
        continue;
    }

    $percentage = 100 * $covered / $total;
    if ($percentage + 0.0001 < $threshold) {
        $failures[] = sprintf('%s: %.2f%% (%d/%d)', $name, $percentage, $covered, $total);
    }
}

if ($failures !== []) {
    fwrite(STDERR, "Per-file coverage below {$threshold}%:\n" . implode("\n", $failures) . "\n");
    exit(1);
}

echo sprintf("Per-file line coverage >= %.2f%% across %d source files: OK\n", $threshold, count($files));
