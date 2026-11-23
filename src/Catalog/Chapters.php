<?php

declare(strict_types=1);

namespace App\Catalog;

final class Chapters
{
    /** Anglické názvy štítků (tag) – klíč je český štítek. */
    private const TAGS_EN = [
        'Úvod' => 'Preface', 'Základy' => 'Foundations', 'Taktika' => 'Tactics',
        'Architektura' => 'Architecture', 'Vzory' => 'Patterns', 'Praxe' => 'Practice',
        'Syntéza' => 'Synthesis', 'Reference' => 'Reference',
    ];

    /**
     * Anglické názvy a popisy kapitol (route → [t, d]). Katalog je přeložený
     * celý, i když text kapitoly anglicky ještě není – navigace tak zůstává
     * anglická a nepřeložená kapitola se jen označí „CZ“.
     */
    private const EN = [
        'preface'                   => ['Preface', 'Who the book is for, what it covers, how to read it by role'],
        'what_is_ddd'               => ['What Is Domain-Driven Design', 'Philosophy, Ubiquitous Language, and Bounded Context'],
        'subdomains'                => ['Subdomains: Core, Supporting, Generic', 'Where to invest modeling effort, what to buy, and what to outsource'],
        'context_mapping'           => ['Bounded Context and Context Mapping', 'Partnership · Customer/Supplier · Conformist · ACL · OHS · PL · SK'],
        'event_storming'            => ['Event Storming and Domain Storytelling', 'Workshops for discovering the domain before the first line of code'],
        'team_topologies'           => ["Conway's Law and Team Topologies", 'Inverse Conway Maneuver – team structure as a design decision'],
        'basic_concepts'            => ['DDD Building Blocks', 'Entities · Value Objects · Aggregates · Repositories · Events'],
        'aggregate_design'          => ['Aggregate Design', 'Aggregate boundaries, transactional consistency, invariants, and eventual consistency'],
        'lesser_known_patterns'     => ['Supporting Tactical Patterns', 'Specification · Domain Service · Factory · Module'],
        'architectural_styles'      => ['Architectural Styles', 'Hexagonal · Onion · Clean Architecture · Vertical Slice'],
        'implementation_in_symfony' => ['Implementation in Symfony 8', 'Project structure, Messenger, DI, and Doctrine'],
        'authorization_in_ddd'      => ['Authorization in DDD', 'Voters · aggregate-level ACL · policy-based · ABAC in Symfony 8'],
        'cqrs'                      => ['CQRS', 'Separating reads and writes with the Messenger component'],
        'event_sourcing'            => ['Event Sourcing', 'Application state as a sequence of domain events'],
        'sagas'                     => ['Sagas and Process Managers', 'Long-running processes, compensation, and eventual consistency'],
        'outbox_pattern'            => ['Outbox Pattern', 'Reliable event publishing without dual writes'],
        'performance_aspects'       => ['Read Models, Projections, and Performance', 'Snapshots, projections, caching, and read-model optimization'],
        'testing_ddd'               => ['Testing DDD', 'Unit · integration · async Messenger · architecture tests'],
        'migration_from_crud'       => ['Migrating from CRUD to DDD', 'Strangler Fig Pattern – a gradual transition'],
        'microservices_and_ddd'     => ['DDD and Microservices', 'BC as a service boundary · modular monolith · distributed monolith'],
        'ddd_pain_points'           => ['DDD in Practice – Where It Hurts', '20 real problems: Doctrine, ACL, strangler fig…'],
        'anti_patterns'             => ['Anti-Patterns and Common Mistakes', 'Anemic model, God Aggregate, primitive obsession…'],
        'when_not_to_use_ddd'       => ['When Not to Use DDD', '7 situations where DDD does more harm than good'],
        'practical_examples'        => ['Practical Examples', 'E-shop, blog, and user management – three minimal slices'],
        'case_study'                => ['Case Study', 'A project management system in DDD and CQRS, step by step'],
        // extras
        'glossary'                  => ['Glossary', 'Definitions of key DDD terms'],
        'cheat_sheet'               => ['Cheat Sheet', 'Pattern decision tree, Symfony ↔ DDD mapping, and reading paths'],
        'resources'                 => ['Resources', 'Books, blogs, videos, courses, and repos'],
        'ddd_ai'                    => ['DDD and Artificial Intelligence', 'Eric Evans · Fowler · Beck · DHH on DDD and AI'],
    ];

    /**
     * @return list<array{n:string, route:string, t:string, d:string, time:int, lvl:int, tag:string, group:string}>
     */
    public static function all(string $locale = 'cs'): array
    {
        return self::localize(self::catalog(), $locale);
    }

    /**
     * @template T of array{route:string, t:string, d:string, tag:string}
     * @param list<T> $items
     * @return list<T>
     */
    private static function localize(array $items, string $locale): array
    {
        if ($locale !== 'en') {
            return $items;
        }

        return array_map(static function (array $c): array {
            [$t, $d] = self::EN[$c['route']] ?? [$c['t'], $c['d']];

            return ['t' => $t, 'd' => $d, 'tag' => self::TAGS_EN[$c['tag']] ?? $c['tag']] + $c;
        }, $items);
    }

    /**
     * @return list<array{n:string, route:string, t:string, d:string, time:int, lvl:int, tag:string, group:string}>
     */
    private static function catalog(): array
    {
        return [
            // Předmluva
            ['n' => '00', 'route' => 'preface',                   't' => 'Předmluva',                      'd' => 'Pro koho je kniha, co pokrývá, jak číst podle role',     'time' => 14,  'lvl' => 1, 'tag' => 'Úvod',        'group' => 'preface'],

            // Hub 1 – Úvod a strategie
            ['n' => '01', 'route' => 'what_is_ddd',               't' => 'Co je Domain-Driven Design',     'd' => 'Filozofie, Ubiquitous Language, Bounded Context',         'time' => 25, 'lvl' => 1, 'tag' => 'Základy',     'group' => 'basics'],
            ['n' => '02', 'route' => 'subdomains',                't' => 'Subdomény: Core, Supporting, Generic', 'd' => 'Kde investovat modelovací úsilí, co koupit, co outsourcovat', 'time' => 39, 'lvl' => 2, 'tag' => 'Základy',     'group' => 'basics'],
            ['n' => '03', 'route' => 'context_mapping',           't' => 'Bounded Context a Context Mapping', 'd' => 'Partnership · Customer/Supplier · Conformist · ACL · OHS · PL · SK', 'time' => 40, 'lvl' => 3, 'tag' => 'Základy', 'group' => 'basics'],
            ['n' => '04', 'route' => 'event_storming',            't' => 'Event Storming a Domain Storytelling', 'd' => 'Workshopy pro objevení domény před první řádkou kódu', 'time' => 39, 'lvl' => 2, 'tag' => 'Základy',     'group' => 'basics'],
            ['n' => '05', 'route' => 'team_topologies',           't' => 'Conway\'s Law a Team Topologies', 'd' => 'Inverse Conway Maneuver – týmová struktura jako rozhodnutí', 'time' => 37, 'lvl' => 2, 'tag' => 'Základy',     'group' => 'basics'],

            // Hub 2 – Taktické modelování
            ['n' => '06', 'route' => 'basic_concepts',            't' => 'Základní koncepty DDD',          'd' => 'Entity · Value Objects · Agregáty · Repozitáře · Events', 'time' => 19, 'lvl' => 2, 'tag' => 'Taktika',     'group' => 'tactics'],
            ['n' => '07', 'route' => 'aggregate_design',          't' => 'Návrh agregátu',                  'd' => 'Hranice agregátu, transakční konzistence, invarianty, eventual consistency', 'time' => 38, 'lvl' => 4, 'tag' => 'Taktika',     'group' => 'tactics'],
            ['n' => '08', 'route' => 'lesser_known_patterns',     't' => 'Doplňující taktické vzory',      'd' => 'Specification · Domain Service · Factory · Module',       'time' => 38, 'lvl' => 3, 'tag' => 'Taktika',     'group' => 'tactics'],

            // Hub 3 – Architektura a implementace
            ['n' => '09', 'route' => 'architectural_styles',      't' => 'Architektonické styly',          'd' => 'Hexagonal · Onion · Clean Architecture · Vertical Slice', 'time' => 45, 'lvl' => 3, 'tag' => 'Architektura', 'group' => 'architecture'],
            ['n' => '10', 'route' => 'implementation_in_symfony', 't' => 'Implementace v Symfony 8',       'd' => 'Struktura projektu, Messenger, DI, Doctrine',             'time' => 42, 'lvl' => 3, 'tag' => 'Architektura', 'group' => 'architecture'],
            ['n' => '11', 'route' => 'authorization_in_ddd',      't' => 'Autorizace v DDD',               'd' => 'Voters · ACL na agregátu · policy-based · ABAC v Symfony 8', 'time' => 55, 'lvl' => 3, 'tag' => 'Architektura', 'group' => 'architecture'],

            // Hub 4 – Pokročilé vzory a infrastruktura
            ['n' => '12', 'route' => 'cqrs',                      't' => 'CQRS',                           'd' => 'Oddělení čtení a zápisu přes Messenger komponentu',       'time' => 40, 'lvl' => 3, 'tag' => 'Vzory',       'group' => 'patterns'],
            ['n' => '13', 'route' => 'event_sourcing',            't' => 'Event Sourcing',                 'd' => 'Stav aplikace jako sekvence doménových událostí',         'time' => 49, 'lvl' => 4, 'tag' => 'Vzory',       'group' => 'patterns'],
            ['n' => '14', 'route' => 'sagas',                     't' => 'Ságy a Process Managery',        'd' => 'Long-running procesy, kompenzace, eventually consistent', 'time' => 48, 'lvl' => 4, 'tag' => 'Vzory',       'group' => 'patterns'],
            ['n' => '15', 'route' => 'outbox_pattern',            't' => 'Outbox Pattern',                 'd' => 'Spolehlivé publikování událostí – eliminace dual-write', 'time' => 46, 'lvl' => 4, 'tag' => 'Vzory',       'group' => 'patterns'],
            ['n' => '16', 'route' => 'performance_aspects',       't' => 'Read modely, projekce a výkon', 'd' => 'Snapshoty, projekce, cache, read-model optimalizace',     'time' => 38, 'lvl' => 4, 'tag' => 'Vzory',       'group' => 'patterns'],

            // Hub 5 – Praxe a provoz
            ['n' => '17', 'route' => 'testing_ddd',               't' => 'Testování DDD',                  'd' => 'Unit · integrační · async Messenger · architektonické testy',      'time' => 31, 'lvl' => 3, 'tag' => 'Praxe',       'group' => 'practice'],
            ['n' => '18', 'route' => 'migration_from_crud',       't' => 'Migrace z CRUD na DDD',          'd' => 'Strangler Fig Pattern – postupný přechod bez stopy',      'time' => 34, 'lvl' => 3, 'tag' => 'Praxe',       'group' => 'practice'],
            ['n' => '19', 'route' => 'microservices_and_ddd',     't' => 'DDD a microservices',            'd' => 'BC jako service boundary · modular monolith · distributed monolith', 'time' => 51, 'lvl' => 4, 'tag' => 'Praxe',       'group' => 'practice'],
            ['n' => '20', 'route' => 'ddd_pain_points',           't' => 'DDD v praxi – kde to bolí',      'd' => '20 reálných problémů: Doctrine, ACL, strangler fig…',     'time' => 28, 'lvl' => 4, 'tag' => 'Praxe',       'group' => 'practice'],
            ['n' => '21', 'route' => 'anti_patterns',             't' => 'Anti-vzory a typické chyby',     'd' => 'Anemic model, God Aggregate, primitive obsession…',              'time' => 27, 'lvl' => 2, 'tag' => 'Praxe',       'group' => 'practice'],
            ['n' => '22', 'route' => 'when_not_to_use_ddd',       't' => 'Kdy DDD nepoužívat',             'd' => '7 situací, kdy DDD přinese víc škody než užitku',         'time' => 19, 'lvl' => 2, 'tag' => 'Praxe',       'group' => 'practice'],

            // Hub 6 – Syntéza
            ['n' => '23', 'route' => 'practical_examples',        't' => 'Praktické příklady',             'd' => 'E-shop, blog a správa uživatelů – tři minimální průřezy',       'time' => 13, 'lvl' => 3, 'tag' => 'Syntéza',     'group' => 'synthesis'],
            ['n' => '24', 'route' => 'case_study',                't' => 'Případová studie',               'd' => 'Systém pro správu projektů v DDD a CQRS, krok za krokem', 'time' => 37, 'lvl' => 4, 'tag' => 'Syntéza',     'group' => 'synthesis'],
        ];
    }

    /**
     * @return list<array{route:string, t:string, d:string, tag:string}>
     */
    public static function extras(string $locale = 'cs'): array
    {
        return self::localize([
            ['route' => 'glossary',    't' => 'Glosář',                    'd' => 'Definice klíčových DDD termínů',                          'tag' => 'Reference'],
            ['route' => 'cheat_sheet', 't' => 'Cheat sheet',               'd' => 'Rozhodovací strom vzorů, mapování Symfony ↔ DDD, cesty knihou', 'tag' => 'Reference'],
            ['route' => 'resources',   't' => 'Zdroje',                    'd' => 'Knihy, blogy, videa, kurzy, repos',                       'tag' => 'Reference'],
            ['route' => 'ddd_ai',      't' => 'DDD a umělá inteligence',   'd' => 'Eric Evans · Fowler · Beck · DHH o vztahu DDD a AI',      'tag' => 'Reference'],
        ], $locale);
    }

    /**
     * @return list<array{n:string, route:string, t:string, d:string, time:int, lvl:int, tag:string, group:string}>
     */
    public static function byGroup(string $group, string $locale = 'cs'): array
    {
        return array_values(array_filter(self::all($locale), static fn(array $c): bool => $c['group'] === $group));
    }

    /**
     * @return array{prev:?array{n:string,route:string,t:string,tag:string},next:?array{n:string,route:string,t:string,tag:string}}
     */
    public static function neighbors(string $route, string $locale = 'cs'): array
    {
        $all = self::all($locale);
        $idx = null;
        foreach ($all as $i => $c) {
            if ($c['route'] === $route) {
                $idx = $i;
                break;
            }
        }
        if ($idx === null) {
            return ['prev' => null, 'next' => null];
        }
        $project = static fn(array $c): array => [
            'n' => $c['n'], 'route' => $c['route'], 't' => $c['t'], 'tag' => $c['tag'],
        ];
        return [
            'prev' => $idx > 0 ? $project($all[$idx - 1]) : null,
            'next' => $idx < count($all) - 1 ? $project($all[$idx + 1]) : null,
        ];
    }
}
