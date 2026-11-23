<?php

declare(strict_types=1);

namespace App\Twig;

use App\Catalog\Chapters;
use App\Catalog\VideoCourse;
use App\I18n\Locale;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ChaptersExtension extends AbstractExtension
{
    /** Český nominativ názvů měsíců, index 1–12. */
    private const MONTHS_CS = [
        1 => 'leden', 'únor', 'březen', 'duben', 'květen', 'červen',
        'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec',
    ];

    private const MONTHS_EN = [
        1 => 'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    /** @var array<string, string> Memoizace v rámci requestu (podle jazyka) – skenuje se jen jednou. */
    private array $lastModified = [];

    public function __construct(
        private readonly string $projectDir,
        private readonly VideoCourse $videoCourse,
        private readonly ?RequestStack $requestStack = null,
    ) {}

    private function locale(): string
    {
        return Locale::normalize($this->requestStack?->getCurrentRequest()?->getLocale());
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ddd_chapters',          fn(): array => Chapters::all($this->locale())),
            new TwigFunction('ddd_extras',            fn(): array => Chapters::extras($this->locale())),
            new TwigFunction('ddd_chapters_by_group', fn(string $group): array => Chapters::byGroup($group, $this->locale())),
            new TwigFunction('ddd_chapter_neighbors', fn(string $route): array => Chapters::neighbors($route, $this->locale())),
            new TwigFunction('ddd_last_modified',     fn(): string => $this->lastModified()),
            new TwigFunction('ddd_og_image',          fn(string $path): ?string => $this->ogImage($path)),
        ];
    }

    /**
     * Relativní cesta k vygenerovanému OG obrázku kapitoly (scripts/
     * generate-og-images.mjs), nebo null když obrázek neexistuje – šablona
     * pak spadne na sdílený images/social.png.
     */
    private function ogImage(string $path): ?string
    {
        $slug = trim($path, '/');
        if ($slug === '' || !is_file($this->projectDir . '/public/images/og/' . $slug . '.png')) {
            return null;
        }

        return 'images/og/' . $slug . '.png';
    }

    /**
     * Nejnovější `modified` napříč kapitolami, formátováno jako „měsíc rok"
     * (např. „červen 2026"). Zdrojem je frontmatter .md souborů a datum
     * zveřejnění nejnovějšího už zveřejněného dílu videokurzu. Díly se
     * zveřejňují samy časem, proto se počítá za běhu (ne při kompilaci).
     */
    private function lastModified(): string
    {
        $locale = $this->locale();
        if (isset($this->lastModified[$locale])) {
            return $this->lastModified[$locale];
        }

        $latest = null;
        foreach (glob($this->projectDir . '/' . Locale::chapterDir($locale) . '/*.md') ?: [] as $file) {
            $raw = file_get_contents($file);
            if ($raw === false) {
                continue;
            }
            if (preg_match('/^modified:\s*"?(\d{4})-(\d{2})-(\d{2})"?/m', $raw, $m)) {
                $date = $m[1] . $m[2] . $m[3]; // YYYYMMDD pro lexikografické porovnání
                if ($latest === null || $date > $latest) {
                    $latest = $date;
                }
            }
        }

        // Videokurz je český – do data anglické verze se nepočítá.
        foreach ($locale === Locale::DEFAULT ? $this->videoCourse->released() : [] as $episode) {
            $iso = $episode['publishedIso'] ?? null;
            if ($iso === null) {
                continue;
            }
            $date = (new \DateTimeImmutable($iso))
                ->setTimezone(new \DateTimeZone('Europe/Prague'))
                ->format('Ymd');
            if ($latest === null || $date > $latest) {
                $latest = $date;
            }
        }

        if ($latest === null) {
            return $this->lastModified[$locale] = '';
        }

        $month  = (int) substr($latest, 4, 2);
        $year   = substr($latest, 0, 4);
        $months = $locale === Locale::EN ? self::MONTHS_EN : self::MONTHS_CS;

        return $this->lastModified[$locale] = $months[$month] . ' ' . $year;
    }
}
