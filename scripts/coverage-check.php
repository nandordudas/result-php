<?php

declare(strict_types=1);

// Fails unless the Clover report covers every line and method of src/ (PHPUnit has no threshold option).
// Usage: php scripts/coverage-check.php build/clover.xml

$file = $argv[1] ?? 'build/clover.xml';
$metrics = is_file($file) ? coverage_metrics($file) : null;
if ($metrics === null) {
    fwrite(STDERR, "coverage-check: no project metrics in {$file}\n");
    exit(1);
}

$statements = (int) $metrics->getAttribute('statements');
$covered = (int) $metrics->getAttribute('coveredstatements');
$methods = (int) $metrics->getAttribute('methods');
$coveredMethods = (int) $metrics->getAttribute('coveredmethods');

echo "coverage: {$covered}/{$statements} lines, {$coveredMethods}/{$methods} methods\n";
if ($statements === 0 || $covered !== $statements || $coveredMethods !== $methods) {
    fwrite(STDERR, data: "coverage-check: src/ must be 100% covered\n");
    exit(1);
}

function coverage_metrics(string $file): ?DOMElement
{
    $document = new DOMDocument();
    if (!$document->load($file)) {
        return null;
    }

    $nodes = new DOMXPath($document)->query('/coverage/project/metrics');
    $metrics = $nodes === false ? null : $nodes->item(0);

    return $metrics instanceof DOMElement ? $metrics : null;
}
