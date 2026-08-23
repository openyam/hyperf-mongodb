<?php

declare(strict_types=1);

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php bin/check-coverage.php <clover.xml> <minimum-percent>\n");
    exit(2);
}

[, $report, $minimum] = $argv;
if (! is_file($report)) {
    fwrite(STDERR, sprintf("Coverage report [%s] does not exist.\n", $report));
    exit(2);
}

$xml = simplexml_load_file($report);
if ($xml === false) {
    fwrite(STDERR, sprintf("Coverage report [%s] is invalid.\n", $report));
    exit(2);
}

$metrics = $xml->project->metrics;
$statements = (int)$metrics['statements'];
$covered = (int)$metrics['coveredstatements'];
$percentage = $statements === 0 ? 100.0 : $covered / $statements * 100;
$minimumPercentage = (float)$minimum;

printf("Line coverage: %.2f%% (%d/%d), required: %.2f%%\n", $percentage, $covered, $statements, $minimumPercentage);
exit($percentage + 0.00001 >= $minimumPercentage ? 0 : 1);
