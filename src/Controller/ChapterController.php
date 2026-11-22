<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\ChapterMarkdownParser;
use App\Content\ParsedChapter;
use App\I18n\Locale;
use App\I18n\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class ChapterController extends AbstractController
{
    public function __construct(
        private readonly ChapterMarkdownParser $parser,
        private readonly CacheInterface $cache,
        private readonly LocalizedRoutes $routes,
    ) {}

    public function show(Request $request, string $_file): Response
    {
        $locale = Locale::normalize($request->getLocale());
        $path   = $this->getParameter('kernel.project_dir') . '/' . Locale::chapterDir($locale) . '/' . $_file;

        // Parsování + server-side highlight není zadarmo; výsledek se cachuje.
        // Klíč obsahuje mtime — editace .md souboru cache obchází sama od sebe.
        // U překladů i otisk jazykových verzí: když přibude anglická kapitola,
        // odkazy na ni se v ostatních překladech přepíšou z české cesty.
        $mtime = is_file($path) ? (int) filemtime($path) : 0;
        $key   = 'chapter_' . $locale . '_' . md5($_file) . '_' . $mtime;
        if ($locale !== Locale::DEFAULT) {
            $key .= '_' . $this->routes->fingerprint() . '_' . $this->diagramFingerprint($locale);
        }

        $chapter = $this->cache->get($key, function (ItemInterface $item) use ($path, $locale): ParsedChapter {
            $item->expiresAfter(7 * 86400);

            $parsed = $this->parser->parse($path, $locale);

            return new ParsedChapter($parsed->frontmatter, $this->routes->rewriteLinks($parsed->html, $locale));
        });

        return $this->render('chapter.html.twig', [
            'chapter' => $chapter,
        ]);
    }

    /** Otisk jazykových variant diagramů – nové `-en.svg` obnoví cache kapitol. */
    private function diagramFingerprint(string $locale): string
    {
        $dir   = $this->getParameter('kernel.project_dir') . '/public/images/diagrams';
        $files = glob($dir . '/*/*-' . $locale . '.svg') ?: [];
        $files = [...$files, ...(glob($dir . '/*/*/*-' . $locale . '.svg') ?: [])];

        return md5(implode('|', array_map(static fn(string $f): string => $f . ':' . filemtime($f), $files)));
    }
}
