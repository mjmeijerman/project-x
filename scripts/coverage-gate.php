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

/*
 * One report or several. `make coverage` runs the four suites at once
 * (scripts/coverage-parallel.sh), each with its own Clover file, because pcov cannot
 * write one report from several processes; the gate then asks the same two questions of
 * the union: a line counts as covered when any run covered it, and exists when any run
 * saw it. That is the number one serial run produced, and the checks below are unchanged.
 */
$reportPaths = array_slice($argv, 1);

if ($reportPaths === []) {
    fwrite(STDERR, "usage: scripts/coverage-gate.php <clover.xml> [<clover.xml> ...]\n");
    exit(2);
}

foreach ($reportPaths as $reportPath) {
    if (! is_file($reportPath)) {
        fwrite(STDERR, sprintf("coverage-gate: %s does not exist\n", $reportPath));
        exit(2);
    }
}

/** @var array<string, array<int, bool>> $statements file name => line number => covered */
$statements = [];

foreach ($reportPaths as $reportPath) {
    $report = simplexml_load_file($reportPath);

    if ($report === false) {
        fwrite(STDERR, sprintf("coverage-gate: %s is not readable XML\n", $reportPath));
        exit(2);
    }

    foreach ($report->xpath('//file') ?: [] as $file) {
        $name = (string) $file['name'];

        foreach ($file->line as $line) {
            if ((string) $line['type'] !== 'stmt') {
                continue;
            }

            $number = (int) $line['num'];
            $covered = (int) $line['count'] > 0;

            $statements[$name][$number] = ($statements[$name][$number] ?? false) || $covered;
        }
    }
}

/** Paths that must be covered line by line. */
$mustBeComplete = ['src/Shared/Domain/', 'src/Enrollment/Domain/', 'src/Catalog/Domain/', 'src/Certification/Domain/'];

$failures = [];
$totalLines = 0;
$totalCovered = 0;

foreach ($statements as $name => $lines) {
    $relative = ltrim(str_replace(getcwd(), '', $name), '/');

    $total = count($lines);
    $covered = count(array_filter($lines));
    $uncovered = array_keys(array_filter($lines, static fn (bool $hit): bool => $hit === false));
    sort($uncovered);

    $totalLines += $total;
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
