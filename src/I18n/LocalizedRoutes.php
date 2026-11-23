<?php

declare(strict_types=1);

namespace App\I18n;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;

/**
 * Párování jazykových verzí stránek přes routy.
 *
 * Česká routa se jmenuje „X“, anglická „X.en“ s `_canonical_route: X`
 * (konvence lokalizovaných rout v Symfony). `path('X')` proto v anglickém
 * kontextu sám vybere anglickou variantu, a když žádná není, spadne
 * na českou. Tahle služba z rout skládá mapu „kanonická routa → jazyk → cesta“
 * pro hreflang, přepínač jazyka, sitemapu a přepis odkazů v kapitolách.
 * Bere jen routy bez parametrů – jiné stránky jazykové verze nemají.
 */
final class LocalizedRoutes
{
    /** @var array<string, array<string, string>>|null kanonická routa → jazyk → cesta */
    private ?array $map = null;

    /** @var array<string, string>|null česká cesta → kanonická routa */
    private ?array $byCsPath = null;

    public function __construct(private readonly RouterInterface $router) {}

    /** @return array<string, array<string, string>> */
    public function all(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $map = [];
        foreach ($this->router->getRouteCollection()->all() as $name => $route) {
            if (str_starts_with($name, '_') || str_contains($route->getPath(), '{')) {
                continue;
            }
            $methods = $route->getMethods();
            if ($methods !== [] && !\in_array('GET', $methods, true)) {
                continue;
            }
            $canonical = (string) ($route->getDefault('_canonical_route') ?? $name);
            $locale    = Locale::normalize($route->getDefault('_locale'));
            $map[$canonical][$locale] ??= $route->getPath();
        }

        return $this->map = $map;
    }

    /** @return array<string, string> jazyk → cesta */
    public function pathsFor(string $canonical): array
    {
        return $this->all()[$canonical] ?? [];
    }

    public function has(string $canonical, string $locale): bool
    {
        return isset($this->all()[$canonical][$locale]);
    }

    public static function canonicalOf(Request $request): ?string
    {
        $route = $request->attributes->get('_canonical_route') ?? $request->attributes->get('_route');

        return \is_string($route) ? $route : null;
    }

    /**
     * Jazykové verze aktuální stránky (jazyk → cesta). Prázdné pole, když
     * stránka existuje jen v jednom jazyce.
     *
     * @return array<string, string>
     */
    public function alternatesFor(Request $request): array
    {
        $canonical = self::canonicalOf($request);
        $paths = $canonical !== null ? $this->pathsFor($canonical) : [];

        return \count($paths) > 1 ? $paths : [];
    }

    /** Kanonická routa české stránky s danou cestou, nebo null. */
    public function canonicalForCsPath(string $path): ?string
    {
        if ($this->byCsPath === null) {
            $this->byCsPath = [];
            foreach ($this->all() as $canonical => $paths) {
                if (isset($paths[Locale::DEFAULT])) {
                    $this->byCsPath[$paths[Locale::DEFAULT]] = $canonical;
                }
            }
        }

        return $this->byCsPath[$path] ?? null;
    }

    /** Otisk mapy – mění se, když přibude nebo zmizí jazyková verze stránky. */
    public function fingerprint(): string
    {
        return md5(serialize($this->all()));
    }

    /**
     * Přepíše interní odkazy v HTML kapitoly na cílový jazyk.
     *
     * Překlady kapitol odkazují na české cesty (`/zakladni-koncepty#kotva`),
     * protože kotvy jsou v obou jazycích stejné. Má-li cíl verzi v daném
     * jazyce, odkaz se přesměruje na ni. Jinak zůstane český a dostane
     * hreflang="cs" a třídu .xl-cs (vizuální značka „CZ“).
     */
    public function rewriteLinks(string $html, string $locale): string
    {
        if (Locale::normalize($locale) === Locale::DEFAULT) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/<a\s([^>]*?)href="(\/[^"#?]*)([#?][^"]*)?"([^>]*)>/u',
            function (array $m) use ($locale): string {
                [$all, $before, $path, $suffix, $after] = $m + [3 => '', 4 => ''];
                $canonical = $this->canonicalForCsPath($path);
                if ($canonical === null) {
                    return $all;
                }
                $target = $this->pathsFor($canonical)[$locale] ?? null;
                if ($target !== null) {
                    return '<a ' . $before . 'href="' . $target . $suffix . '"' . $after . '>';
                }

                $attrs = $before . 'href="' . $path . $suffix . '" hreflang="cs"' . $after;
                $attrs = str_contains($attrs, 'class="')
                    ? preg_replace('/class="/', 'class="xl-cs ', $attrs, 1)
                    : $attrs . ' class="xl-cs"';

                return '<a ' . $attrs . '>';
            },
            $html,
        );
    }
}
