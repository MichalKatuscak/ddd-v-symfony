<?php

/**
 * Kontrola překladů kapitol (content/<jazyk>/chapters/*.md) proti české verzi.
 *
 *   php scripts/check-translations.php        # chyby → exit 1, zastaralé jen vypíše
 *   php scripts/check-translations.php --strict  # i zastaralý překlad je chyba
 *
 * Chyba:
 *   - k překladu neexistuje česká kapitola stejného názvu,
 *   - `route` se liší od české verze,
 *   - `path` nezačíná prefixem jazyka (/en/…),
 *   - kotvy nadpisů {#…} se liší (přepínač jazyka i odkazy na sekce na nich stojí),
 *   - chybí `source_modified`.
 *
 * Zastaralý překlad: `source_modified` je starší než `modified` české kapitoly –
 * česká verze se od překladu změnila a změnu je potřeba do překladu promítnout.
 * Na konci vypíše přehled, kolik kapitol je v daném jazyce přeložených.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

$root   = dirname(__DIR__);
$strict = in_array('--strict', $argv, true);

/** @return array{0: array<string, mixed>, 1: string} */
function readChapter(string $file): array
{
    $raw = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($file));
    if (!str_starts_with($raw, '---') || ($end = strpos($raw, "\n---", 3)) === false) {
        return [[], $raw];
    }

    return [(array) Yaml::parse(substr($raw, 4, $end - 4)), substr($raw, $end + 4)];
}

/** @return list<string> */
function anchors(string $markdown): array
{
    preg_match_all('/^#{2,6}\s.*\{#([A-Za-z0-9_-]+)\}\s*$/m', $markdown, $m);

    return $m[1];
}

function date10(mixed $value): ?string
{
    if ($value === null) {
        return null;
    }

    return is_int($value) ? date('Y-m-d', $value) : substr((string) $value, 0, 10);
}

$errors = 0;
$stale  = 0;
$csCount = count(glob($root . '/content/chapters/*.md') ?: []);

foreach (glob($root . '/content/*/chapters', GLOB_ONLYDIR) ?: [] as $dir) {
    $locale = basename(dirname($dir));
    $files  = glob($dir . '/*.md') ?: [];

    foreach ($files as $file) {
        $name   = basename($file);
        $label  = "{$locale}/{$name}";
        $csFile = $root . '/content/chapters/' . $name;
        $problems = [];

        if (!is_file($csFile)) {
            echo "✗ {$label}: česká kapitola content/chapters/{$name} neexistuje\n";
            $errors++;
            continue;
        }

        [$fm, $body]     = readChapter($file);
        [$csFm, $csBody] = readChapter($csFile);

        if (($fm['route'] ?? null) !== ($csFm['route'] ?? null)) {
            $problems[] = sprintf('route „%s“ ≠ české „%s“', $fm['route'] ?? '–', $csFm['route'] ?? '–');
        }
        if (!str_starts_with((string) ($fm['path'] ?? ''), '/' . $locale . '/')) {
            $problems[] = sprintf('path „%s“ nezačíná /%s/', $fm['path'] ?? '–', $locale);
        }

        $a = anchors($body);
        $b = anchors($csBody);
        if ($a !== $b) {
            $missing = array_diff($b, $a);
            $extra   = array_diff($a, $b);
            $problems[] = 'kotvy se liší'
                . ($missing ? ' – chybí: ' . implode(', ', $missing) : '')
                . ($extra ? ' – navíc: ' . implode(', ', $extra) : '')
                . (!$missing && !$extra ? ' – jiné pořadí' : '');
        }

        $source = date10($fm['source_modified'] ?? null);
        if ($source === null) {
            $problems[] = 'chybí source_modified';
        }

        foreach ($problems as $p) {
            echo "✗ {$label}: {$p}\n";
        }
        $errors += count($problems);

        $csModified = date10($csFm['modified'] ?? null);
        if ($source !== null && $csModified !== null && $source < $csModified) {
            echo "⚠ {$label}: zastaralý – překlad vychází z {$source}, česká verze je z {$csModified}\n";
            echo "    git log --since={$source} -p -- content/chapters/{$name}\n";
            $stale++;
        }
    }

    printf("%s: přeloženo %d z %d kapitol\n", $locale, count($files), $csCount);
}

if ($errors > 0) {
    echo "Chyb: {$errors}\n";
    exit(1);
}
if ($stale > 0) {
    echo "Zastaralých překladů: {$stale}\n";
    exit($strict ? 1 : 0);
}
echo "OK\n";
