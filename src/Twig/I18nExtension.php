<?php

declare(strict_types=1);

namespace App\Twig;

use App\I18n\Locale;
use App\I18n\LocalizedRoutes;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Jazykové verze v šablonách:
 *   ddd_locale()            – aktuální jazyk (cs|en)
 *   ddd_route()             – kanonická routa stránky (bez přípony .en/.cs)
 *   ddd_alternates()        – jazyk → cesta, jen když stránka má víc verzí (hreflang)
 *   ddd_has_locale(route)   – má stránka verzi v aktuálním jazyce?
 *   ddd_switch()            – {locale, path, exact} odkaz přepínače jazyka
 *   ddd_og_locale(), ddd_schema_lang()
 */
final class I18nExtension extends AbstractExtension
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly LocalizedRoutes $routes,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ddd_locale',      fn(): string => $this->locale()),
            new TwigFunction('ddd_route',       fn(): ?string => $this->route()),
            new TwigFunction('ddd_alternates',  fn(): array => $this->alternates()),
            new TwigFunction('ddd_has_locale',  fn(string $route, ?string $locale = null): bool => $this->routes->has($route, $locale ?? $this->locale())),
            new TwigFunction('ddd_switch',      fn(): array => $this->switch()),
            new TwigFunction('ddd_og_locale',   fn(): string => Locale::ogLocale($this->locale())),
            new TwigFunction('ddd_schema_lang', fn(): string => Locale::schemaLanguage($this->locale())),
        ];
    }

    private function locale(): string
    {
        return Locale::normalize($this->requestStack->getCurrentRequest()?->getLocale());
    }

    private function route(): ?string
    {
        $request = $this->requestStack->getMainRequest();

        return $request !== null ? LocalizedRoutes::canonicalOf($request) : null;
    }

    /** @return array<string, string> */
    private function alternates(): array
    {
        $request = $this->requestStack->getMainRequest();

        return $request !== null ? $this->routes->alternatesFor($request) : [];
    }

    /**
     * Cíl přepínače jazyka: protějšek aktuální stránky, a když neexistuje,
     * úvodní stránka druhého jazyka (`exact: false`).
     *
     * @return array{locale:string, path:string, exact:bool}
     */
    private function switch(): array
    {
        $target = $this->locale() === Locale::EN ? Locale::DEFAULT : Locale::EN;
        $path   = $this->alternates()[$target] ?? null;

        return [
            'locale' => $target,
            'path'   => $path ?? ($this->routes->pathsFor('homepage')[$target] ?? '/'),
            'exact'  => $path !== null,
        ];
    }
}
