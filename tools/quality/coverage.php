<?php

declare(strict_types=1);

// SPEC §19.5. Require every source file in the Clover report, including
// files with no executable statements. Measure Core and ValueObject together.
$root = realpath(__DIR__ . '/../../src');
$report = simplexml_load_file(__DIR__ . '/../../build/coverage.xml');
$files = [];

foreach ($report->xpath('//file') as $file) {
    $files[(string) $file['name']] = $file->metrics;
}

$totals = ['overall' => [0, 0], 'domain' => [0, 0]];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $path) {
    if (!$path->isFile() || $path->getExtension() !== 'php') {
        continue;
    }

    $metrics = $files[$path->getPathname()] ?? throw new RuntimeException('Missing coverage for ' . $path);
    $groups = ['overall'];

    if (in_array($path->getPath(), [$root . '/Core', $root . '/ValueObject'], true)) {
        $groups[] = 'domain';
    }

    foreach ($groups as $group) {
        $totals[$group][0] += (int) $metrics['coveredstatements'];
        $totals[$group][1] += (int) $metrics['statements'];
    }
}

foreach (['overall' => 80, 'domain' => 90] as $group => $floor) {
    [$hit, $total] = $totals[$group];
    printf("%s %d/%d lines, minimum %d%%\n", $group, $hit, $total, $floor);

    if ($total < 1 || $hit > $total || $hit * 100 < $floor * $total) {
        exit(1);
    }
}
