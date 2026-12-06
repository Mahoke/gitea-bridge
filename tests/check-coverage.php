<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$coverage = require __DIR__.'/../.phpunit.cache/coverage.php';
$report = $coverage->getReport();
$counts = [
    'Lines' => [$report->numberOfExecutedLines(), $report->numberOfExecutableLines()],
    'Branches' => [$report->numberOfExecutedBranches(), $report->numberOfExecutableBranches()],
    'Paths' => [$report->numberOfExecutedPaths(), $report->numberOfExecutablePaths()],
];

$complete = true;
foreach ($counts as $metric => [$covered, $total]) {
    printf("%s: %d/%d covered\n", $metric, $covered, $total);
    if ($total === 0 || $covered !== $total) {
        $complete = false;
    }
}

if (! $complete) {
    fwrite(STDERR, "Bridge coverage requires 100% of lines, branches and paths.\n");
    exit(1);
}
