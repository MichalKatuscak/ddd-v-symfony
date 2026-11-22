<?php

declare(strict_types=1);

namespace App\I18n;

/**
 * Jazykové verze webu. Čeština je primární a nemá prefix, angličtina běží
 * pod /en. Obsah anglických kapitol leží v content/en/chapters/ pod stejným
 * názvem souboru jako česká kapitola – podle názvu se verze párují.
 */
final class Locale
{
    public const DEFAULT = 'cs';
    public const EN = 'en';

    /** @var list<string> */
    public const ALL = [self::DEFAULT, self::EN];

    /** Hodnoty pro <html lang>, og:locale a schema.org inLanguage. */
    private const META = [
        'cs' => ['lang' => 'cs', 'og' => 'cs_CZ', 'schema' => 'cs-CZ', 'prefix' => ''],
        'en' => ['lang' => 'en', 'og' => 'en_US', 'schema' => 'en', 'prefix' => '/en'],
    ];

    public static function normalize(?string $locale): string
    {
        return \in_array($locale, self::ALL, true) ? $locale : self::DEFAULT;
    }

    /** Adresář s Markdownem kapitol daného jazyka, relativně ke kořeni projektu. */
    public static function chapterDir(string $locale): string
    {
        return self::normalize($locale) === self::DEFAULT ? 'content/chapters' : 'content/' . $locale . '/chapters';
    }

    public static function prefix(string $locale): string
    {
        return self::META[self::normalize($locale)]['prefix'];
    }

    public static function ogLocale(string $locale): string
    {
        return self::META[self::normalize($locale)]['og'];
    }

    public static function schemaLanguage(string $locale): string
    {
        return self::META[self::normalize($locale)]['schema'];
    }

    /** Jazyk podle cesty požadavku – pro stránky, které nemají routu (404). */
    public static function fromPath(string $pathInfo): string
    {
        return $pathInfo === '/en' || str_starts_with($pathInfo, '/en/') ? self::EN : self::DEFAULT;
    }
}
