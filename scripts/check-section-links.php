<?php
/**
 * Odkazy na sekce (`[text](/cesta#kotva)`) v překladech, jejichž text se liší
 * od nadpisu cílové sekce v témže jazyce. Volné odkazy („the chapter on testing“)
 * jsou v pořádku; výpis slouží ke kontrole odkazů, které vypadají jako název sekce.
 *
 *   php scripts/check-section-links.php [en]
 */
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
$locale = $argv[1] ?? 'en';
$fm = static function (string $f): array {
    $s = (string) file_get_contents($f);
    $e = strpos($s, "\n---", 3);
    return [Yaml::parse(substr($s, 4, $e - 4)), substr($s, $e + 4)];
};
// česká cesta → soubor
$byCsPath = [];
foreach (glob("$root/content/chapters/*.md") as $f) { [$d] = $fm($f); $byCsPath[$d['path']] = basename($f); }
// soubor → kotva → nadpis (v cílovém jazyce)
$headings = [];
foreach (glob("$root/content/$locale/chapters/*.md") as $f) {
    [, $body] = $fm($f);
    preg_match_all('/^#{2,4}\s+(?:[A-Za-z\d]+\.\d+(?:\.\d+)?\s+)?(.+?)\s*\{#([\w-]+)\}\s*$/m', $body, $m, PREG_SET_ORDER);
    foreach ($m as $h) { $headings[basename($f)][$h[2]] = trim($h[1]); }
}
$norm = static fn(string $s): string => strtolower(trim(preg_replace('/[`*“”"\s]+/u', ' ', $s)));
$n = 0;
foreach (glob("$root/content/$locale/chapters/*.md") as $f) {
    [, $body] = $fm($f);
    preg_match_all('/\[([^\]]+)\]\((\/[a-z0-9-]*)#([\w-]+)\)/', $body, $m, PREG_SET_ORDER);
    foreach ($m as [$all, $text, $path, $anchor]) {
        $target = $path === '' ? basename($f) : ($byCsPath[$path] ?? null);
        $heading = $target !== null ? ($headings[$target][$anchor] ?? null) : null;
        if ($heading === null || $norm($text) === $norm($heading)) { continue; }
        printf("%s: [%s] → %s#%s „%s“\n", basename($f), $text, $path, $anchor, $heading);
        $n++;
    }
}
fwrite(STDERR, "Neshod: $n\n");
