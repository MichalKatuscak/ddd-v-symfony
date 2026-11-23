# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Educational web book about Domain-Driven Design (DDD) in Symfony 8, written in Czech. Content-focused site — no database entities; chapter content lives in Markdown files rendered through a custom parser.

## Common Commands

```bash
# Install dependencies
composer install

# Start local dev server (requires Symfony CLI)
symfony server:start

# Clear cache (needed after editing chapter .md files or Chapters.php)
php bin/console cache:clear

# Lint templates
php bin/console lint:twig templates/

# Syntax-check all PHP code samples in chapters (php -l per block)
php scripts/lint-php-snippets.php            # add -v for per-block output, or chapter filenames to limit scope (en/<name>.md for translations)

# Check English translations (anchors, route/path, stale translations)
php scripts/check-translations.php

# List section links in translations whose text differs from the target heading
php scripts/check-section-links.php

# Tests (smoke tests render every CZ and EN page)
php bin/phpunit
```

Frontend assets go through Vite (`vite-plugin-symfony`, see `package.json`); `highlight.js` for code blocks.

## Architecture

- `content/chapters/*.md` — **the book itself**: one Markdown file per chapter, YAML frontmatter (`route`, `path`, `title`, `chapter_number`, `category`, `modified`, SEO meta…)
- `src/Catalog/Chapters.php` — chapter catalog: numbering (00–24), titles, descriptions, reading time, hub grouping, prev/next neighbors. Source of truth for the TOC.
- `src/Content/` — `ChapterMarkdownParser`, `ChapterFrontmatter`, `ChapterRouteLoader` (routes generated from frontmatter `path:`), `ChapterHeadingRenderer`, and `Block/` renderers for custom blocks
- `src/Controller/ChapterController.php` — renders chapters via `templates/chapter.html.twig`
- `src/Controller/DddController.php` — homepage, hub pages (`/zaklady`, `/takticke-vzory`, `/architektura`, `/vzory`, `/praxe`, `/synteza`, `/reference`), glossary, cheat sheet, resources
- `templates/ddd/` — Twig templates for non-chapter pages; `templates/_partials/` — hub, callout, diagram, chapter nav partials
- `templates/diagrams/<N>_<topic>/` — PlantUML `.puml` sources + compiled SVGs (also copied under `public/images/diagrams/`)

**Adding a new chapter:** create `content/chapters/<name>.md` with full frontmatter, add an entry to `Chapters::all()` (correct hub `group`), clear cache.

## Chapter Markdown syntax

- Callout: `:::callout{type="note|pattern|warn|anti"}` … `:::` (note=info, pattern=recommended pattern, warn=risk, anti=anti-pattern)
- Code: `:::code{language="php" filename="src/...php"}` … `:::`
- Diagram: `:::diagram{fig="NN.x-A" title="..." src="images/diagrams/..."}` — `fig` is a display label and must match the chapter number; `src` points to the rendered SVG
- FAQ: `:::faq{}` … `:::`
- Headings carry explicit anchors: `## NN.MM Title {#anchor}`. Never change existing anchors — other chapters link to them.
- Internal links use paths (`[text](/co-je-ddd#anchor)`), never chapter numbers. Verify target path (frontmatter `path:`) and anchor exist before adding a link.

## Conventions established in the book

- Aggregate base class: `AggregateRoot` with `record(object $event)` / `releaseEvents(): array` (defined in `/zakladni-koncepty#aggregate-root-lifecycle`). All examples use this API. Events are recorded in named constructors / domain methods, never in `__construct` (reconstitution must not emit events).
- Domain events are named in past tense **without an "Event" suffix**: `OrderPlaced`, not `OrderPlacedEvent`.
- Value objects expose `public readonly` properties (e.g. `$email->value`), not `value()` methods.
- `Email` VO: the constructor only validates; input normalization (trim, lowercase) belongs to `Email::fromUserInput()`.
- `Money` has `public readonly int $amountInCents` and `public readonly Currency $currency`; `Currency` is a string-backed enum (read via `->value`, never `->code`).
- Canonical `Order` example: `final class Order extends AggregateRoot`, factory `Order::place()` (not `create()`), owner is `CustomerId`, items via `addItem(ProductId $productId, int $quantity, Money $unitPrice)`.
- Command-bus messages have no suffix (`PlaceOrder`, `CancelOrder`, FQCN `App\Ordering\Application\Command\…`); handlers end in `Handler`. The `Command` suffix is reserved for Symfony console commands.
- Exception messages in code are in English.
- Aggregates reference each other by ID only — never pass a whole aggregate into another aggregate's method.
- IDs are generated via `symfony/uid` `Uuid::v7()`. ULID may be mentioned only as an alternative, never as the default recommendation.
- Domain rules throw named exceptions (`InvalidOrderStateTransitionException`, `DuplicateEmailException`); bare `\DomainException` only as an acknowledged shortcut.
- Code targets PHP 8.4, Symfony 8, Doctrine ORM 3.
- Citations: no page numbers; unverifiable direct quotes are paraphrased. Partnership and Big Ball of Mud are attributed to Evans's *DDD Reference* (2015); "Supporting Subdomain" to Vernon (2013). Fictional case studies are labeled "Ilustrativní scénář".

## Živé ukázky kódu

Frontmatter `github_examples` každé kapitoly odkazuje na adresář v repozitáři
[ddd-symfony-examples](https://github.com/MichalKatuscak/ddd-symfony-examples).
Pole má **každá** kapitola; `null` je záměrný stav, ne opomenutí.

Ukázku dostává kapitola, která zavádí **vzor s vlastním kódem, jenž jde spustit
a otestovat izolovaně**. Kapitoly bez ukázky jsou dvojího druhu:

- **strategické a procesní** (`context_mapping`, `subdomains`, `team_topologies`,
  `event_storming`, `when_not_to_use_ddd`, `ddd_ai`, `preface`) – jejich obsah jsou
  rozhodnutí a diagramy, ne kód;
- **srovnávací a průřezové** (`architectural_styles`, `anti_patterns`,
  `microservices_and_ddd`, `performance_aspects`, `ddd_pain_points`, `case_study`,
  `practical_examples`) – kódu mají hodně, ale je to buď vědomý anti-vzor, nebo
  varianta téhož modelu, který už spustitelně ukazuje jiná kapitola. Samostatná
  ukázka by duplikovala kanonický agregát a rozešla by se s ním.

Ukázky sledují kanonické konvence z předchozí sekce. Kde se liší, musí to říct
README příslušné kapitoly **a uvést důvod** – jinak to vypadá jako nedodělek.

## Videokurz na webu

Videokurz ke knize (YouTube, playlist `PLXUtExCJdfGk`) se na webu ukazuje ve třech místech: `/videokurz` (osnova, `templates/video/course.html.twig`), blok nad textem kapitoly (`_partials/chapter_videos.html.twig`) a stránka dílu `/videokurz/{ep}` s kapitolami videa a přepisem (`templates/video/episode.html.twig`).

- Zdroj pravdy je `content/videokurz.yaml` (načítá `App\Catalog\VideoCourse`), přepisy dílů jsou v `content/videokurz/prepisy/<díl>.md`, náhledy v `public/images/videokurz/<díl>-480.webp`, `-960.webp` a `.jpg`. Katalog a přepisy generuje `video/scripts/web-katalog.mjs` ze scénářů a renderů; ručně vyplněná pole `youtube` a `published` opakované spuštění zachová.
- **Zveřejnění dílu:** do `content/videokurz.yaml` doplnit `youtube` (ID videa) a `published` (datum, u dílu naplánovaného na YouTube i s časem: `2026-10-02T07:00:00+02:00`). Dokud ten okamžik nenastane, díl je jen „připravuje se“ a jeho stránka vrací 404 (soukromé video by se v přehrávači nespustilo); pak se ukáže sám, bez deploye. Pozor: HTML stránek drží Cloudflare v cache i několik dní.
- Přehrávač je fasáda: YouTube (`youtube-nocookie.com`) se načte až po kliknutí (`assets/scripts/video-player.js`). CSP v `public/.htaccess` proto povoluje jen tenhle `frame-src`.
- Stránky dílů mají `noindex, follow` a nejsou v sitemapě – téma ve vyhledávání zastupuje kapitola, kde je video vložené i se strukturovanými daty `VideoObject`. Nekonkurují tak článku se stejným tématem.

## Anglická verze (/en)

Čeština je primární jazyk bez prefixu, angličtina běží pod `/en` (`App\I18n\Locale`). Překlad postupuje po kapitolách; nepřeložená stránka v anglické navigaci vede na češtinu a nese značku „CZ“.

- **Párování verzí přes routy:** česká routa `X`, anglická `X.en` se `_canonical_route: X`. `path('X')` v anglickém kontextu sám vybere anglickou verzi, jinak spadne na českou. Mapu verzí (hreflang, přepínač jazyka, sitemapa, přepis odkazů) skládá `App\I18n\LocalizedRoutes`. V šablonách se aktuální routa čte přes `ddd_route()`, ne `app.request.attributes.get('_route')`.
- **Kapitoly:** `content/en/chapters/<stejný název>.md`, routy generuje `ChapterRouteLoader`. Zadání a stylová pravidla překladu jsou v `docs/prompts/translate-chapter-en.md`. Kotvy `{#…}` zůstávají stejné jako v češtině a interní odkazy se píšou českými cestami – `LocalizedRoutes::rewriteLinks()` je při vykreslení přepíše na anglické, nebo označí `.xl-cs`.
- **Stránky mimo kapitoly:** lokalizovaná routa v `DddController` (`['cs' => …, 'en' => …]`) a anglická šablona v `templates/en/<stejná cesta>` (úvod, rozcestníky, glosář, cheat sheet, zdroje, o autorovi, security policy). Při úpravě české šablony se upravuje i anglická. Stránka jen s jednou cestou existuje jen česky (videokurz).
- **UI texty** šablon a partials jsou v `translations/messages.{cs,en}.yaml`, texty skládané v JS v `assets/scripts/i18n.js`. Při úpravě českého UI textu se upravuje klíč v obou souborech.
- **Katalog:** anglické názvy a popisy kapitol jsou v `Chapters::EN` – při přidání kapitoly doplnit i tam.
- **Údržba:** frontmatter překladu má `source_modified` (= `modified` české verze, ze které vychází). `php scripts/check-translations.php` hlídá kotvy, route a path a vypíše zastaralé překlady s příkazem `git log` na změny v české kapitole od překladu.
- **Diagramy:** anglický zdroj `<název>.en.puml` vedle českého, v něm `@startuml <název>-en` (tečku PlantUML bere jako příponu a přepsal by českou SVG). Render `scripts/build-diagrams.sh '*.en.*'` (bez lokálního PlantUML přes Docker), pak `npm run diagrams:light`. `DiagramRenderer` na anglické stránce použije `<název>-en.svg`, pokud existuje; `src` v Markdownu zůstává stejný.
- **OG obrázky:** `node scripts/generate-og-images.mjs en` (jen angličtina) – karty kapitol do `public/images/og/en/` a `og/en/index.png` pro ostatní anglické stránky.
- Videokurz je český – anglické kapitoly ho nevkládají. E-book (`ebook/`) se zatím staví jen česky.

## Templates & SEO

`templates/base.html.twig` defines the master layout. Chapter SEO (JSON-LD, breadcrumbs, meta) is generated from frontmatter. Non-chapter templates must provide:
- JSON-LD structured data (schema.org `Article` or `WebPage`)
- Breadcrumb markup with schema.org
- ARIA attributes per `docs/MICRODATA_ARIA_GUIDE.md`
- Meta tags: `description`, `keywords`, `og:*`, `twitter:*`, canonical URL

## Diagrams

Diagrams live in `templates/diagrams/<N>_<topic>/`. PlantUML `.puml` files are the source; compiled SVGs are what chapters embed. Directory numbers are historical and may not match current chapter numbers — the `fig` attribute in `:::diagram` must match the chapter, the `src` path stays as is.

## Voice, tón a jazyk

Platí vždy — při každé editaci i psaní nového obsahu.

### Hlas průvodce

Průvodce mluví jako zkušený praktik, který věci dobře zná a nebojí se říct názor. Neprodává, nevybízí, nenadsazuje. Tvrzení jsou přímá a podložená. Čtenář se cítí respektován jako profesionál.

### Pravidla věty

- Věty: krátké až střední (do ~25 slov). Dlouhé věty rozdělit.
- Věta říká jednu věc. Pokud říká dvě, rozdělit.
- Žádný odstavec nezačíná „Je důležité...", „V rámci...", „Je třeba poznamenat...".
- Mezi dvěma sousedními větami nikdy neopakovat stejné podstatné jméno v podmětu, pokud to nemá explicitní důvod (kontrastní porovnání). Použít synonymum nebo zájmeno, nebo věty spojit.
- Tón průvodce je deklarativní (autor popisuje), ne imperativní (autor velí). Imperativní formy („Použijte", „Definujte", „Rozdělte") patří tam, kde text čtenáře vede krokem, který má provést:
  - callout typu `pattern`,
  - numerované i prózou psané postupy (zavádění, migrace, workshop),
  - nápravy a diagnostiku („Náprava:", „Řešení:", „Rozpoznávací znak."),
  - navigaci mezi kapitolami („projděte si Cheat Sheet").

  Nikdy nepatří do definičních, srovnávacích a doporučujících pasáží. Test: nese věta **krok**, nebo **soud**? „Tabulku vytvořte migrací" je krok. „Nepoužívejte Event Sourcing paušálně" je soud, a ten se píše oznamovací větou – „Event Sourcing se nenasazuje paušálně". Totéž platí pro srovnání „kdy ano / kdy ne" a pro shrnutí kapitoly.
- „Lze + infinitiv" je standardní český registr v odborné próze. Substituce „lze" → „jde" / „jdou" se provádí pouze tehdy, když výsledná věta zní přirozeněji.

### Zakázáno — marketing a hype

| Vzor | Problém |
|---|---|
| mocný, výkonný, elegantní, robustní | vágní přídavná jména bez obsahu |
| revoluční, průlomový, game-changer | nadsázka |
| moderní, cutting-edge, state-of-the-art | časově nestabilní, prázdné |
| perfektní, ideální, optimální | bez zdůvodnění jsou lži |
| bezproblémový, hladký, seamless | marketingový jazyk |
| jednoduše, snadno, rychle | podceňuje čtenářův kontext |
| „posune váš projekt na další úroveň" | hype bez obsahu |
| „plně využít potenciál" | PR fráze |
| „nová éra", „nový přístup k..." | inflační superlativy |
| „není stříbrná kulka" | AI klišé, vyřezat nebo přeformulovat („má své limity", „nehodí se všude") |
| „není binární volba", „není černobílé" | AI klišé, vyřezat nebo přeformulovat |
| „svatý grál", „švýcarský nůž" | AI klišé, vyřezat nebo přeformulovat |
| „v každém případě platí, že" | obecná fráze, smazat nebo specifikovat |
| „v dnešní době", „v moderním vývoji" | časově nestabilní, smazat |
| best practice (bez dalšího) | overused — nahradit konkrétním popisem |

### Zakázáno — výplň a filler

| Vzor | Náhrada |
|---|---|
| „je důležité si uvědomit, že" | smazat, věc říct přímo |
| „hraje klíčovou roli" | konkrétní sloveso (zajišťuje / umožňuje / brání) |
| „stojí za zmínku, že" | smazat |
| „je třeba poznamenat, že" | smazat |
| „jak jsme již zmínili" | odkaz na sekci, nebo smazat |
| „v rámci" | nahradit „v", „při", „pro" |
| „klíčový" bez konkrétního obsahu | smazat nebo specifikovat |
| „s ohledem na" | „protože", „vzhledem k" |
| „co se týče X" | začít rovnou větou o X |
| „v neposlední řadě" | smazat |
| „samozřejmě", „pochopitelně", „logicky" | smazat |
| „zcela", „naprosto", „absolutně" | smazat nebo zdůvodnit |
| „jinými slovy" (opakovaně) | smazat, přeformulovat přímo |
| „celkově vzato", „shrnuto" | nahradit konkrétním shrnutím |
| „není pochyb o tom, že" | smazat |
| „jak víme" | smazat |

### Zakázáno — strukturní vzory

Pravidla na úrovni věty a odstavce:

- Dvojí výskyt stejného slovesa nebo plnovýznamového slova ve větě → přepsat. Příklad chyby: „přináší strukturu a vyjadřovací sílu, ale jeho složitost přináší řadu úskalí".
- Paralelismus dvou sousedních vět se stejnou syntaktickou kostrou → rozbít. Příklad: „Write model se soustředí výhradně na X. Read model se soustředí na Y." Druhou větu přeformulovat tak, aby měla jiný rytmus.
- Wikipedijní úvod sekce → vyřezat nebo přepsat. Definice: 1–2 věty obecného typu „X je přístup, který přináší Y a řeší Z" na začátku sekce, bez konkrétního zakotvení nebo vlastního názoru. Sekce má začínat rovnou věcí, kterou přináší novou.
- „Není to jen X, je to Y" / „Nejen X, ale i Y" → klišé, přepsat na věcné tvrzení.

### Strukturní rytmus seznamů

Bullet listy: vyhnout se uniformnímu rytmu napříč kapitolou.

- Pokud má kapitola 4+ bullet listů ve formátu `**Pojem** – věta vysvětlující X.`, alespoň jeden přepsat. Buď bez tučného leadu, nebo s různými délkami položek, nebo zlomit do dvou bloků (číslovaný + nečíslovaný), nebo nahradit prózou.
- Bullet list 4–7 položek se stejnou délkou věty = signál AI generování. Záměrně rozkolísat: jedna položka delší, jedna kratší, jedna jako věta bez bullet.
- Alespoň jednou v kapitole nahradit list souvislým odstavcem se třemi krátkými větami. Plynulost mění rytmus.

### Typografie a forma

- Em dash (—) zakázán → en pomlčka (–) s mezerami, nebo přeformulovat
- Anglické uvozovky "" zakázány → české „"
- Vykat — nikdy tykat
- „Zde" nikdy „Tady"
- „průvodce" nikdy „kurz" ani „tutoriál"
- Žádné osobní komentáře autora („z mé zkušenosti", „překvapilo mě")

### Prompt soubory

Pro komplexní úlohy použij dedikované prompt soubory:

- `docs/prompts/review-chapter.md` — revize existující kapitoly (voice, jazyk, fakta, konzistentnost)
- `docs/prompts/write-chapter.md` — psaní nové kapitoly od začátku
