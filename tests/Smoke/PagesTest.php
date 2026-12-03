<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Smoke testy: každá veřejná stránka vrací 200 a vypadá jako HTML stránka.
 * Kapitoly se berou z content/chapters/*.md, takže nová kapitola je pokrytá
 * automaticky.
 */
final class PagesTest extends WebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function staticPaths(): iterable
    {
        $paths = [
            '/',
            '/zaklady', '/takticke-vzory', '/architektura', '/vzory', '/praxe', '/synteza', '/reference',
            '/glosar', '/cheat-sheet', '/zdroje', '/o-autorovi', '/security-policy',
            '/videokurz', '/videokurz/00', '/videokurz/01', '/videokurz/02a',
            '/en', '/en/foundations', '/en/tactical-design', '/en/architecture', '/en/patterns',
            '/en/practice', '/en/synthesis', '/en/reference', '/en/about',
            '/en/glossary', '/en/cheat-sheet', '/en/resources', '/en/security-policy',
        ];
        foreach ($paths as $path) {
            yield $path => [$path];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function chapterPaths(): iterable
    {
        foreach (self::chapterPathsFromContent() as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('staticPaths')]
    #[DataProvider('chapterPaths')]
    public function testPageRenders(string $path): void
    {
        $client = self::createClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main#content');
    }

    public function testUnknownPathReturns404(): void
    {
        $client = self::createClient();
        $client->request('GET', '/tahle-stranka-neexistuje');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnreleasedEpisodeReturns404(): void
    {
        $client = self::createClient();
        $client->request('GET', '/videokurz/99');
        self::assertResponseStatusCodeSame(404, '/videokurz/99');

        // Nezveřejněný díl se bere z katalogu (napevno zvolený díl časem vyjde).
        $course = self::getContainer()->get(\App\Catalog\VideoCourse::class);
        $unreleased = array_values(array_filter($course->all(), static fn(array $e): bool => !$e['released']));
        if ([] === $unreleased) {
            self::markTestSkipped('Všechny díly jsou zveřejněné, případ nezveřejněného dílu není co ověřit.');
        }
        $path = '/videokurz/' . $unreleased[0]['ep'];
        $client->request('GET', $path);
        self::assertResponseStatusCodeSame(404, $path);
    }

    public function testChapterWithReleasedEpisodeEmbedsFacadeOnly(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/co-je-ddd');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-vchap] [data-vplayer][data-yt]');
        // Bez kliknutí žádný iframe YouTube (fasáda kvůli soukromí a CSP).
        self::assertCount(0, $crawler->filter('iframe'));
        self::assertStringContainsString('"@type": "VideoObject"', (string) $client->getResponse()->getContent());
    }

    public function testEpisodePageIsNoindex(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/videokurz/01');

        self::assertResponseIsSuccessful();
        self::assertSame('noindex, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testEnglishChapterUsesEnglishDiagrams(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/en/what-is-ddd');

        $srcs = $crawler->filter('.art-body figure.diagram img')->each(static fn($img): string => (string) $img->attr('src'));
        self::assertNotEmpty($srcs);
        foreach ($srcs as $src) {
            self::assertMatchesRegularExpression('#-en\.svg(\?|$)#', $src, "diagram {$src} není anglická varianta");
        }
    }

    public function testEnglishChapterLinksHreflangAndRewritesLinks(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/en/what-is-ddd');

        self::assertResponseIsSuccessful();
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
        self::assertSame('/co-je-ddd', parse_url((string) $crawler->filter('link[hreflang="cs"]')->attr('href'), PHP_URL_PATH));
        self::assertSame('/en/what-is-ddd', parse_url((string) $crawler->filter('link[hreflang="en"]')->attr('href'), PHP_URL_PATH));
        self::assertSame('/co-je-ddd', $crawler->filter('a.nav-lang')->attr('href'));
        // Český videokurz se do anglické kapitoly nevkládá.
        self::assertCount(0, $crawler->filter('[data-vchap]'));

        // Interní odkazy míří na anglické verze; česky vedou jen stránky bez
        // překladu (videokurz) a ty nesou značku .xl-cs.
        foreach ($crawler->filter('.art-body a[href^="/"]') as $a) {
            $href = (string) $a->getAttribute('href');
            if (str_starts_with($href, '/en/') || str_starts_with($href, '/images/')) {
                continue;
            }
            self::assertStringContainsString('xl-cs', (string) $a->getAttribute('class'), "odkaz {$href} měl být přepsán na anglickou verzi");
        }
    }

    public function testEnglishPagesHaveNoUnmarkedCzechLinks(): void
    {
        $client = self::createClient();
        foreach (['/en', '/en/glossary', '/en/cheat-sheet', '/en/case-study'] as $path) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
            foreach ($crawler->filter('main a[href^="/"]') as $a) {
                $href = (string) $a->getAttribute('href');
                if (str_starts_with($href, '/en') || str_starts_with($href, '/images/') || str_starts_with($href, '/videokurz')) {
                    continue;
                }
                self::fail("{$path}: odkaz {$href} vede na českou stránku");
            }
        }
    }

    public function testCzechChapterOffersEnglishVersion(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/co-je-ddd');

        self::assertSame('cs', $crawler->filter('html')->attr('lang'));
        self::assertSame('/en/what-is-ddd', $crawler->filter('a.nav-lang')->attr('href'));
        self::assertCount(0, $crawler->filter('.art-body a.xl-cs'));
    }

    public function testCzechOnlyPageSwitchesToEnglishHome(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/videokurz');

        self::assertCount(0, $crawler->filter('link[rel="alternate"][hreflang]'));
        self::assertSame('/en', $crawler->filter('a.nav-lang')->attr('href'));
    }

    public function testUnknownEnglishPathRendersEnglish404(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/en/does-not-exist');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
    }

    public function testEnglishSearchIndexHasOnlyEnglishOrMarkedEntries(): void
    {
        $client = self::createClient();
        $client->request('GET', '/en/search-index.json');

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($data);
        foreach ($data as $entry) {
            self::assertTrue(
                str_starts_with($entry['u'], '/en/') || str_ends_with($entry['t'], '(CZ)'),
                "položka {$entry['u']} není anglická ani označená CZ",
            );
        }
    }

    public function testLegacyUrlsRedirectPermanently(): void
    {
        $client = self::createClient();
        foreach (['/strategie', '/vertikalni-slice', '/horizontalni-vs-vertikalni'] as $legacy) {
            $client->request('GET', $legacy);
            self::assertResponseStatusCodeSame(301, $legacy);
        }
    }

    public function testSearchIndexIsValidJson(): void
    {
        $client = self::createClient();
        $client->request('GET', '/search-index.json');

        self::assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        self::assertIsArray($data);
        self::assertNotEmpty($data);
    }

    public function testSitemapContainsEveryChapterAndNoRedirects(): void
    {
        $client = self::createClient();
        $client->request('GET', '/sitemap.xml');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');

        $xml = $client->getResponse()->getContent();
        $doc = simplexml_load_string($xml);
        self::assertNotFalse($doc, 'sitemap.xml není validní XML');

        $locs = [];
        foreach ($doc->url as $url) {
            $locs[] = parse_url((string) $url->loc, PHP_URL_PATH) ?? '/';
        }

        self::assertSame(count($locs), count(array_unique($locs)), 'sitemapa obsahuje duplicitní URL');

        foreach (self::chapterPathsFromContent() as $path) {
            self::assertContains($path, $locs, "kapitola {$path} chybí v sitemapě");
        }

        // Anglická verze nese hreflang protějšek.
        $doc->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $doc->registerXPathNamespace('xhtml', 'http://www.w3.org/1999/xhtml');
        $links = $doc->xpath('//s:url[contains(s:loc, "/en/what-is-ddd")]/xhtml:link[@hreflang="cs"]/@href');
        self::assertNotEmpty($links);
        self::assertStringEndsWith('/co-je-ddd', (string) $links[0]);

        // 301 redirecty do sitemapy nepatří.
        foreach (['/strategie', '/vertikalni-slice', '/horizontalni-vs-vertikalni'] as $legacy) {
            self::assertNotContains($legacy, $locs);
        }
    }

    /** @return list<string> */
    private static function chapterPathsFromContent(): array
    {
        $paths = [];
        $root = dirname(__DIR__, 2);
        foreach ([...glob($root . '/content/chapters/*.md') ?: [], ...glob($root . '/content/en/chapters/*.md') ?: []] as $file) {
            $raw = (string) file_get_contents($file);
            if (preg_match('/^path:\s*"?(\/[^"\s]*)"?/m', $raw, $m)) {
                $paths[] = $m[1];
            }
        }

        return $paths;
    }
}
