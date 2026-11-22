<?php

declare(strict_types=1);

namespace App\Content\Block;

use App\I18n\Locale;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

final readonly class DiagramRenderer
{
    public function __construct(
        private Environment $twig,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        private ?RequestStack $requestStack = null,
    ) {}

    public function render(string $attrs): string
    {
        $parsed = $this->parseAttrs($attrs);

        if (isset($parsed['src'])) {
            $parsed['src'] = $this->localizedSrc($parsed['src']);
        }

        return $this->twig->render('_partials/diagram.html.twig', $parsed);
    }

    /**
     * Na stránce v jiném jazyce než češtině použije jazykovou variantu SVG
     * (`<název>-en.svg`, viz scripts/build-diagrams.sh), pokud existuje.
     * Kapitoly tak odkazují v obou jazycích stejný `src`.
     */
    private function localizedSrc(string $src): string
    {
        $locale = Locale::normalize($this->requestStack?->getCurrentRequest()?->getLocale());
        if ($locale === Locale::DEFAULT || !str_ends_with($src, '.svg')) {
            return $src;
        }

        $variant = substr($src, 0, -4) . '-' . $locale . '.svg';

        return is_file($this->projectDir . '/public/' . $variant) ? $variant : $src;
    }

    private function parseAttrs(string $attrs): array
    {
        preg_match_all('/(\w+)="([^"]*)"/', $attrs, $m, PREG_SET_ORDER);
        $result = [];
        foreach ($m as $match) {
            $result[$match[1]] = $match[2];
        }
        return $result;
    }
}
