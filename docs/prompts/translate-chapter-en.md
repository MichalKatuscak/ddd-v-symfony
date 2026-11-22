# Překlad kapitoly do angličtiny

Zadání pro překlad české kapitoly `content/chapters/<name>.md` do
`content/en/chapters/<name>.md`. Název souboru zůstává stejný – podle něj se
párují jazykové verze.

## Co se překládá a co ne

**Frontmatter**

| Pole | Pravidlo |
|---|---|
| `route` | beze změny (kanonický název routy, páruje CZ a EN verzi) |
| `path` | anglický slug s prefixem `/en/`, např. `/en/what-is-ddd` (viz tabulka slugů níže) |
| `title`, `page_title`, `meta_description`, `meta_keywords`, `breadcrumb_name`, `schema_headline`, `category`, `deck` | přeložit; `page_title` končí ` \| DDD Symfony` |
| `published` | datum vydání anglické verze |
| `modified` | datum poslední úpravy anglické verze |
| `source_modified` | hodnota `modified` české kapitoly, ze které překlad vychází (hlídá zastaralé překlady, viz `scripts/check-translations.php`) |
| `chapter_number`, `reading_time`, `difficulty`, `github_examples`, `og_type`, `schema_type` | beze změny |

**Text**

- Nadpisy přeložit, **kotvy `{#...}` ponechat beze změny**. Stejné kotvy
  v obou jazycích umožňují přepínači jazyka i odkazům zachovat pozici v textu.
- Interní odkazy **nechat s českými cestami** (`[...](/zakladni-koncepty#kotva)`).
  Parser je při vykreslení anglické stránky sám přepíše na anglickou cestu, pokud
  cílová kapitola anglickou verzi má; jinak odkaz vede na českou verzi
  a dostane značku „CZ“.
- `:::callout{label="..."}`, `:::diagram{title="..."}`, `:::faq{heading="..."}`
  – textové atributy přeložit. U diagramu `fig` a `src` beze změny (diagramy
  zatím zůstávají české, dokud nevzniknou anglické varianty SVG).
- FAQ: přeložit `question` i `answer`, zachovat validní YAML.
- Kód: identifikátory, názvy tříd a výjimky beze změny (už jsou anglicky).
  České komentáře a české řetězce v kódu přeložit.
- Citace: stejná pravidla jako v češtině. Žádná čísla stran. Neověřitelné
  přímé citace parafrázovat. U anglických zdrojů použít originální znění jen
  tehdy, je-li ověřené; jinak parafrázovat.
- „Ilustrativní scénář“ → „Illustrative scenario“.
- Pasáže, které mluví o češtině samotné (typografie, české uvozovky, vykání,
  „zde/tady“), přepsat tak, aby popisovaly anglickou verzi. Nepřekládat je
  doslovně.

## Hlas a styl (angličtina)

Hlas je stejný jako v češtině: zkušený praktik, přímý, věcný, bez prodávání.

- American English, Oxford comma.
- Věty krátké až střední. Aktivní rod, kde to jde.
- Deklarativní tón v definicích a srovnáních; imperativ jen u kroků
  (pattern callouty, postupy, nápravy) – stejné pravidlo jako v CLAUDE.md.
- Oslovení čtenáře: „you“.
- Zakázáno: powerful, robust, elegant, seamless, cutting-edge, game-changer,
  „simply“, „just“ (ve smyslu „jednoduše“), „easily“, „it's important to note“,
  „it's worth mentioning“, „plays a key role“, „in today's world“,
  „not a silver bullet“, „not a binary choice“, „Swiss army knife“,
  „holy grail“, „delve“, „leverage“ (jako sloveso), „best practice“ bez
  konkrétního obsahu, „not just X, but Y“.
- Em dash (—) zakázán; en dash s mezerami ( – ) nebo přeformulovat.
- Uvozovky: rovné anglické “ ” (typografické), ne české „ “.
- Odborné termíny DDD v originální podobě: Bounded Context, Ubiquitous Language,
  Aggregate, Value Object, Domain Event, Context Map, Anti-Corruption Layer.
  Velká písmena drží stejně jako česká verze.
- Žádné „translated from Czech“ ani poznámky překladatele.

## Slugy anglických stránek

| route | path |
|---|---|
| preface | /en/preface |
| what_is_ddd | /en/what-is-ddd |
| subdomains | /en/subdomains |
| context_mapping | /en/context-mapping |
| event_storming | /en/event-storming |
| team_topologies | /en/team-topologies |
| basic_concepts | /en/basic-concepts |
| aggregate_design | /en/aggregate-design |
| lesser_known_patterns | /en/supporting-tactical-patterns |
| architectural_styles | /en/architectural-styles |
| implementation_in_symfony | /en/implementation-in-symfony |
| authorization_in_ddd | /en/authorization |
| cqrs | /en/cqrs |
| event_sourcing | /en/event-sourcing |
| sagas | /en/sagas |
| outbox_pattern | /en/outbox-pattern |
| performance_aspects | /en/read-models-and-performance |
| testing_ddd | /en/testing |
| migration_from_crud | /en/migration-from-crud |
| microservices_and_ddd | /en/microservices |
| ddd_pain_points | /en/pain-points |
| anti_patterns | /en/anti-patterns |
| when_not_to_use_ddd | /en/when-not-to-use-ddd |
| practical_examples | /en/practical-examples |
| case_study | /en/case-study |
| ddd_ai | /en/ddd-and-ai |

## Kontrola po překladu

```bash
php bin/console cache:clear
php scripts/lint-php-snippets.php en/<name>.md   # syntaxe PHP ukázek
php scripts/check-translations.php               # kotvy shodné s CZ, zastaralé překlady
php bin/phpunit                                  # smoke test vykreslí i EN stránky
```
