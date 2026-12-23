<?php

declare(strict_types=1);

/**
 * Add empty language keys to every locale except English.
 *
 * Usage: php tools/add-lang-keys.php <File> <key> [<key>...]
 */
if ($argc < 3) {
    fwrite(STDERR, "Usage: php tools/add-lang-keys.php <File> <key> [<key>...]\n");

    exit(1);
}

$fileArg  = $argv[1];
$keys     = array_values(array_unique(array_slice($argv, 2)));
$fileName = str_ends_with($fileArg, '.php') ? $fileArg : $fileArg . '.php';

if (!preg_match('/^[A-Za-z0-9_]+\.php$/', $fileName)) {
    fwrite(STDERR, "Invalid language file name: {$fileArg}\n");

    exit(1);
}

foreach ($keys as $key) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $key)) {
        fwrite(STDERR, "Invalid language key: {$key}\n");

        exit(1);
    }
}

$languageRoot = dirname(__DIR__) . '/app/Language';
$englishFile  = $languageRoot . '/en/' . $fileName;
if (!is_file($englishFile)) {
    fwrite(STDERR, "English source file not found: app/Language/en/{$fileName}\n");

    exit(1);
}

$localeDirs = glob($languageRoot . '/*', GLOB_ONLYDIR) ?: [];
sort($localeDirs, SORT_STRING);

foreach ($localeDirs as $localeDir) {
    $locale = basename($localeDir);
    if ($locale === 'en') {
        continue;
    }

    $path = $localeDir . '/' . $fileName;
    if (!is_file($path)) {
        file_put_contents($path, buildLanguageFile($keys, 33));

        continue;
    }

    $original = file_get_contents($path);
    if ($original === false) {
        fwrite(STDERR, "Unable to read {$path}\n");

        exit(1);
    }

    $updated = addKeysToLanguageFile($original, $keys, $fileName === 'Calendar.php');
    if ($updated !== $original) {
        file_put_contents($path, $updated);
    }
}

function buildLanguageFile(array $keys, int $arrowColumn): string
{
    sort($keys, SORT_STRING);
    $lines = ['<?php', '', 'return ['];

    foreach ($keys as $key) {
        $lines[] = formatKeyLine($key, $arrowColumn);
    }
    $lines[] = '];';
    $lines[] = '';

    return implode("\n", $lines);
}

function addKeysToLanguageFile(string $content, array $keys, bool $preserveOrder): string
{
    $existing = extractKeys($content);
    $missing  = [];

    foreach ($keys as $key) {
        if (!in_array($key, $existing, true)) {
            $missing[] = $key;
        }
    }

    if ($missing === []) {
        return $content;
    }

    $arrowColumn = detectArrowColumn($content);
    $newline     = str_contains($content, "\r\n") ? "\r\n" : "\n";
    $lines       = preg_split("/\r\n|\n|\r/", $content);
    if ($lines === false) {
        return $content;
    }

    if (!$preserveOrder) {
        sort($missing, SORT_STRING);
    }

    foreach ($missing as $key) {
        $insertAt = findInsertIndex($lines, $key, $preserveOrder);
        array_splice($lines, $insertAt, 0, [formatKeyLine($key, $arrowColumn)]);
    }

    $updated = implode($newline, $lines);
    if (!str_ends_with($updated, $newline) && str_ends_with($content, "\n")) {
        $updated .= $newline;
    }

    return $updated;
}

function extractKeys(string $content): array
{
    preg_match_all("/^\\s*'([^']+)'\\s*=>/m", $content, $matches);

    return $matches[1];
}

function detectArrowColumn(string $content): int
{
    if (preg_match("/^(\\s*'[^']+'\\s*)=>/m", $content, $matches)) {
        return strlen($matches[1]);
    }

    return 33;
}

function formatKeyLine(string $key, int $arrowColumn): string
{
    $prefix = "    '" . $key . "'";
    $pad    = max(1, $arrowColumn - strlen($prefix));

    return $prefix . str_repeat(' ', $pad) . "=> '',";
}

function findInsertIndex(array $lines, string $key, bool $preserveOrder): int
{
    $closingIndex = null;
    $lastKeyIndex = null;

    foreach ($lines as $index => $line) {
        if (preg_match("/^\\s*'([^']+)'\\s*=>/", $line, $matches) === 1) {
            $lastKeyIndex = $index;
            if (!$preserveOrder && strcmp($matches[1], $key) > 0) {
                return $index;
            }
        }

        if (preg_match('/^\s*\];\s*$/', $line) === 1) {
            $closingIndex = $index;
        }
    }

    if ($preserveOrder && $lastKeyIndex !== null) {
        return $lastKeyIndex + 1;
    }

    return $closingIndex ?? count($lines);
}
