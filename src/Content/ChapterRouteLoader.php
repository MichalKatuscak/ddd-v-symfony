<?php

declare(strict_types=1);

namespace App\Content;

use App\I18n\Locale;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;

/**
 * Routy kapitol z frontmatteru (`route`, `path`).
 *
 * Česká kapitola dostane routu pod svým jménem, anglická (content/en/chapters/)
 * routu „jméno.en“ s `_canonical_route` – `path('jméno')` pak v anglickém
 * kontextu míří na anglickou verzi, pokud existuje.
 */
final class ChapterRouteLoader implements LoaderInterface
{
    private bool $loaded = false;

    public function __construct(private readonly string $projectDir) {}

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        if ($this->loaded) {
            throw new \RuntimeException('ChapterRouteLoader can only be loaded once.');
        }
        $this->loaded = true;

        $collection = new RouteCollection();

        foreach (Locale::ALL as $locale) {
            $dir = $this->projectDir . '/' . Locale::chapterDir($locale);
            if (!is_dir($dir)) {
                continue;
            }
            // Nová nebo smazaná kapitola v dev prostředí obnoví routy sama.
            $collection->addResource(new DirectoryResource($dir, '/\.md$/'));

            foreach (glob($dir . '/*.md') ?: [] as $file) {
                [$yaml] = $this->splitFrontmatter((string) file_get_contents($file));
                $data = Yaml::parse($yaml);
                $isDefault = $locale === Locale::DEFAULT;

                $route = new Route(
                    path: $data['path'],
                    defaults: [
                        '_controller'      => 'App\Controller\ChapterController::show',
                        '_file'            => basename($file),
                        '_locale'          => $locale,
                        '_canonical_route' => $data['route'],
                    ],
                );
                $collection->add($isDefault ? $data['route'] : $data['route'] . '.' . $locale, $route);
            }
        }

        return $collection;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === 'chapter_content';
    }

    public function getResolver(): LoaderResolverInterface
    {
        throw new \LogicException('Not used.');
    }

    public function setResolver(LoaderResolverInterface $resolver): void {}

    private function splitFrontmatter(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if (!str_starts_with($content, '---')) {
            return ['', $content];
        }
        $end = strpos($content, "\n---", 3);
        if ($end === false) {
            return ['', $content];
        }
        return [
            substr($content, 4, $end - 4),
            ltrim(substr($content, $end + 4)),
        ];
    }
}
