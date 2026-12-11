<?php

/*
 * Writes the SDK snippets of resources/data/sdk-snippets.json into README.md,
 * between the sdk-snippets markers. Run it after you change the data file:
 *
 *   php scripts/sync-readme-snippets.php
 */

use App\Support\SdkSnippets;

require dirname(__DIR__).'/vendor/autoload.php';

$path = dirname(__DIR__).'/README.md';
$readme = (string) file_get_contents($path);

$start = strpos($readme, SdkSnippets::README_START);
$end = strpos($readme, SdkSnippets::README_END);

if ($start === false || $end === false || $end < $start) {
    fwrite(STDERR, 'README.md has no sdk-snippets markers. Add the two marker lines, then run the script again.'.PHP_EOL);
    exit(1);
}

$updated = substr($readme, 0, $start).SdkSnippets::readmeBlock().substr($readme, $end + strlen(SdkSnippets::README_END));

if ($updated === $readme) {
    echo 'README.md has the current snippets.'.PHP_EOL;
    exit(0);
}

file_put_contents($path, $updated);
echo 'README.md has the new snippets.'.PHP_EOL;
