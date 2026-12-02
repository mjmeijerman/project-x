#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Coverage gate for `make ci`.
 *
 * Two numbers, both insisted on by the PR that introduced the enrollment context:
 * every line of the two domain paths is covered (they hold the rules, and a rule
 * nobody executes is a rule nobody checked), and the project as a whole stays
 * above 80%. The report is Clover, produced by `php artisan test --coverage
 * --coverage-clover=...`; a missing report is a failure, not a pass.
 */

$reportPath = $argv[1] ?? null;

if ($reportPath === null || ! is_file($reportPath)) {
    fwrite(STDERR, "usage: scripts/coverage-gate.php <clover.xml>\n");
    exit(2);
}

$report = simplexml_load_file($reportPath);

if ($report === false) {
    fwrite(STDERR, sprintf("coverage-gate: %s is not readable XML\n", $reportPath));
    exit(2);
}

/** Paths that must be covered line by line. */
$mustBeComplete = ['src/Shared/Domain/', 'src/Enrollment/Domain/', 'src/Catalog/Domain/', 'src/Certification/Domain/'];

$failures = [];
$totalLines = 0;
$totalCovered = 0;

foreach ($report->xpath('//file') ?: [] as $file) {
    $name = (string) $file['name'];
    $relative = ltrim(str_replace(getcwd(), '', $name), '/');

    $lines = 0;
    $covered = 0;
    $uncovered = [];

    foreach ($file->line as $line) {
        if ((string) $line['type'] !== 'stmt') {
            continue;
        }

        $lines++;
        $count = (int) $line['count'];

        if ($count > 0) {
            $covered++;
        } else {
            $uncovered[] = (int) $line['num'];
        }
    }

    $totalLines += $lines;
    $totalCovered += $covered;

    foreach ($mustBeComplete as $prefix) {
        if (str_starts_with($relative, $prefix) && $uncovered !== []) {
            $failures[] = sprintf('%s: %d uncovered line(s): %s', $relative, count($uncovered), implode(', ', $uncovered));
        }
    }
}

$total = $totalLines === 0 ? 0.0 : ($totalCovered / $totalLines) * 100;

printf("coverage-gate: %d/%d executable lines covered (%.1f%%)\n", $totalCovered, $totalLines, $total);
printf("coverage-gate: 100%% required in %s\n", implode(', ', $mustBeComplete));

foreach ($failures as $failure) {
    fwrite(STDERR, 'coverage-gate: '.$failure."\n");
}

if ($failures !== []) {
    fwrite(STDERR, "coverage-gate: FAILED (domain paths not fully covered)\n");
    exit(1);
}

if ($total < 80.0) {
    fwrite(STDERR, sprintf("coverage-gate: FAILED (total %.1f%% is below 80%%)\n", $total));
    exit(1);
}

echo "coverage-gate: OK\n";
