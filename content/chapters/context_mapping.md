---
route: context_mapping
path: /context-mapping
title: Bounded Context a Context Mapping
page_title: "Context Mapping a 8 vztahů Bounded Contextů | DDD Symfony"
meta_description: "Context Map a 8 vztahů mezi Bounded Contexts: Partnership, Customer/Supplier, Conformist, ACL, Shared Kernel, Separate Ways a další, s ukázkami v Symfony."
meta_keywords: "Context Map, Context Mapping, Bounded Context, Anti-Corruption Layer, ACL, Open Host Service, Published Language, Shared Kernel, Customer Supplier, Conformist, Partnership, Separate Ways, Symfony Messenger"
og_type: article
published: "2026-04-29"
modified: "2026-11-22"
breadcrumb_name: Context Mapping
schema_type: TechArticle
schema_headline: "Bounded Context a Context Mapping – 8 vztahů mezi Bounded Contexts"
chapter_number: "03"
category: Základy
deck: "Bounded Context určuje hranici, Context Map popisuje, co se na ní děje. Osm pojmenovaných vztahů mezi kontexty – od těsné spolupráce po úmyslné oddělení."
reading_time: 40
difficulty: 3
github_examples: null
---

Strategický design v DDD má dvě stránky. **Bounded Context** definuje *hranici* jednoho modelu: co je uvnitř, co venku a kde končí jeden Ubiquitous Language a začíná druhý. Definici rozvádí [kapitola Co je DDD](/co-je-ddd#bounded-context), taktické dopady [Základní koncepty](/zakladni-koncepty#bounded-contexts). Neřeší ale, **co se děje na té hranici**, když dva kontexty potřebují spolupracovat.

Na to odpovídá **Context Mapping**. Evans ho popsal v roce 2003 v knize *Domain-Driven Design: Tackling Complexity in the Heart of Software*, v kapitole 14 (*Maintaining Model Integrity*), jako vizuální i textovou dokumentaci všech Bounded Contexts v systému a vztahů mezi nimi [[1]](https://www.domainlanguage.com/ddd/). Vaughn Vernon v *Implementing Domain-Driven Design* (2013) disciplínu doplnil o praktické implementační vzory [[2]](https://kalele.io/books/). V praxi Context Map typicky vzniká jako výstup [Event Stormingu](/event-storming), kterému patří následující kapitola. Zde jde o osm pojmenovaných vztahů mezi BC a jejich kompromisy. Ukázky v Symfony 8 stojí na [CQRS se Symfony Messengerem](/cqrs), REST API a HTTP klientech.

## 03.01 Co je Context Map a proč ji nakreslit {#co-je-context-map}

Eric Evans vymezuje Context Map jako přehled všech modelů na projektu. Každý dostane jméno a vlastní Bounded Context. U každého bodu dotyku mezi modely se popíše explicitní překlad, všechno sdílené, izolační mechanismy a míra vlivu jedné strany na druhou [[1]](https://www.domainlanguage.com/ddd/). Evans k tomu přidává pořadí práce: napřed zmapovat terén tak, jak skutečně vypadá, transformace řešit až potom. Mapa tedy popisuje, co je, ne co by mělo být. S UML diagramem tříd nemá nic společného; je to **organizační a politická mapa**: kdo s kým mluví, jakým jazykem a kdo rozhoduje, když se jazyk musí změnit.

Context Map má dvě složky:

- **Vizuální složka** – diagram s krabičkami (Bounded Contexts) a šipkami (vztahy) opatřenými stereotypy (`<<ACL>>`, `<<OHS>>`, `U/D` pro upstream/downstream).
- **Textová složka** – krátký dokument popisující každý vztah: odpovědné týmy, kontrakt, frekvenci změn, eskalační kontakt. Váží víc než obrázek, který zastarává rychleji, než se stačí aktualizovat.

Bez mapy zůstává **implicitní vztahový graf**. Tým A ví, že volá tým B, ale nikdo neřekl, jakým způsobem, kdo kontrakt vlastní a co se stane, když ho někdo jednostranně změní. Implicitní vztahy vedou k chybám v integraci, plíživému sdílení modelů a nakonec k *Big Ball of Mud* (viz [03.12](#big-ball-of-mud)).

:::diagram{fig="03.1-A" title="Context Map: 5 Bounded Contexts a všech 8 typů vztahů" src="images/diagrams/12_context_mapping/context_map_patterns.svg"}
:::

:::callout{type="note"}
### Kdy Context Map nakreslit

- **Při zahájení projektu** jako součást discovery fáze – typicky výstup [Event Stormingu](/event-storming).
- **Před přidáním nového Bounded Contextu** – aby bylo jasné, jakým vztahem se nový BC zapojí.
- **Před migrací nebo náhradou legacy systému** – Context Map ukáže, kolik downstream BC bude potřebovat ACL.
- **Při onboardingu nových inženýrů** – mapa řekne víc o architektuře za 10 minut než README za hodinu.
:::

### Jak velký je jeden Bounded Context {#bc-modul-deployment}

Evans popisuje Bounded Context jako hranici, uvnitř které platí jeden model, typicky podsystém nebo práci jednoho týmu [[1]](https://www.domainlanguage.com/ddd/). O nasazení tam není ani slovo. Fowler jde stejným směrem: hranici určuje lidská kultura a jazyk, technická reprezentace je až důsledek. Připouští proto i dva kontexty uvnitř jediné aplikace [[3]](https://martinfowler.com/bliki/BoundedContext.html).

Prakticky jde o tři úrovně, které se v diskusi rády slévají do jedné:

- **Bounded Context** je logická hranice modelu a jazyka. Odpovídá na otázku, kde přestává slovo *Order* znamenat totéž.
- **Modul** je promítnutí té hranice do kódu. V Symfony je to namespace `App\Ordering` a adresář pod ním. Jeden BC = jeden modul je rozumné výchozí mapování.
- **Nasazovací jednotka** je provozní rozhodnutí. Modulární monolit nasazuje deset kontextů jako jednu aplikaci a hranice mezi nimi tím neztrácejí platnost.

Rovnice „Bounded Context = microservice“ je tedy zkratka, ne definice. Rozebírá ji kapitola [DDD a microservices](/ddd-a-microservices#mytus), mapování subdomén na kontexty popisují [Subdomény](/subdomeny#subdomeny-na-bc).

## 03.02 Osm vztahů a rolí – přehled {#osm-typu-prehled}

Pojmenovaných vzorů soužití Bounded Contexts je **osm**. Sedm z nich popsal Eric Evans v *Domain-Driven Design* (2003), Partnership doplnil později v *Domain-Driven Design Reference* (volně dostupná edice 2015). Vaughn Vernon v IDDD (2013) katalog rozšířil o nuance a kombinace, jádro pojmenování ale zůstalo. Taxonomie dává sdílený slovník („zde je to Customer/Supplier, ne Conformist“) a zviditelňuje cenu vazby. Některé vzory jsou dražší než jiné a volba mezi nimi je strategická.

Osm jmen přitom neleží na jedné úrovni. Čtyři z nich popisují **vztah dvou kontextů**, tedy kdo na koho tlačí a jak těsně jsou svázané release cykly. Zbylé čtyři popisují **roli jednoho konce** asymetrického vztahu: čím upstream integraci umožní a čím se downstream brání. Evans to říká přímo v definici Open Host Service. Poskytovatel služby je tím postaven do upstream pozice, každý klient je downstream a část klientů bude conformisty, část si postaví anti-corruption layer [[1]](https://www.domainlanguage.com/ddd/). Nevybírá se tedy jedna z osmi možností, ale vztah a k němu role na obou koncích.

*Pozn.:* Evans v *Domain-Driven Design Reference* (2015) uvádí vedle osmi vzorů ještě devátý, **Big Ball of Mud** převzatý od Foota a Yodera. Probírá ho samostatně sekce [03.12 Anti-vzor: Big Ball of Mud](#big-ball-of-mud). Na rozdíl od osmi vzorů níže se nenavrhuje: je to stav rozpadu, který vznikne, když žádná volba nepadne.

**Úroveň 1: vztah dvou kontextů.**

| Vztah | Symetrie | Vazba modelů | Vazba plánování | Kdo o něm rozhoduje |
|---|---|---|---|---|
| [**Partnership**](#partnership) | symetrický | volná (dva modely) | těsná (společný release) | oba týmy |
| [**Shared Kernel**](#shared-kernel) | symetrický | těsná (sdílený kód) | těsná (souhlas obou) | oba týmy souhlasem |
| [**Customer/Supplier**](#customer-supplier) | asymetrický | volná (překlad na hranici) | střední (vyjednávání) | upstream, s vlivem downstreamu |
| [**Separate Ways**](#separate-ways) | žádný vztah | žádná | žádná | strategické rozhodnutí |

**Úroveň 2: role na konci asymetrického vztahu.**

| Role | Konec | Co dělá | Vazba downstreamu na cizí model |
|---|---|---|---|
| [**Open Host Service**](#ohs) | upstream | publikuje jeden protokol pro mnoho konzumentů | snižuje |
| [**Published Language**](#published-language) | upstream + standardy | fixuje formát a sémantiku zpráv | snižuje |
| [**Conformist**](#conformist) | downstream | přebírá cizí model 1:1, bez překladu | maximální |
| [**Anti-Corruption Layer**](#acl) | downstream | překládá cizí model na vlastní | minimální |

Obě úrovně se kombinují. Customer/Supplier běžně využívá Open Host Service jako kanál a Published Language jako formát zpráv; na druhém konci si downstream postaví ACL, nebo se smíří s rolí Conformistu. Vernon (2013) upozorňuje, že souběh OHS, PL a ACL není rozpor. Pro kreslení map zavádí zkratky `OHS`, `PL` a `ACL`, které se v komunitě ujaly [[2]](https://kalele.io/books/).

:::callout{type="pattern"}
### Rychlé rozhodovací pravidlo

Pravidlo míchá obě úrovně záměrně: v reálné diskusi u tabule padne otázka o vztahu i o roli současně.

- **Když downstream *nemá kontrolu*, ale chce *chránit* svůj model** → [ACL](#acl).
- **Když downstream *má hlas*** (může požádat o změnu kontraktu) → [Customer/Supplier](#customer-supplier).
- **Když downstreamu *vůbec nezáleží*** a integrace musí být co nejlevnější → [Conformist](#conformist).
- **Když je upstream zveřejněn pro *mnoho* konzumentů** → [OHS](#ohs) + [PL](#published-language).
- **Když dva týmy *nemůžou žít odděleně*** a sdílí doménový cíl → [Partnership](#partnership).
- **Když by integrace stála *víc než vědomá duplicita*** → [Separate Ways](#separate-ways).
:::

## 03.03 Partnership {#partnership}

**Partnership** je symetrický vztah mezi dvěma Bounded Contexts, jejichž týmy *společně uspějí, nebo společně padnou*. Sdílí doménový cíl, koordinují plánování a typicky nasazují společným release procesem. Integrační náklady (synchronní porady, společná roadmapa, časté merge konflikty) jsou nižší než cena, kterou by oba týmy zaplatily za nezávislou práci.

Eric Evans vzor zachytil v *Domain-Driven Design Reference* (2015). Vychází z pozorování: kde by selhání vývoje v kterémkoli ze dvou kontextů znamenalo selhání dodávky pro oba, spolupráce obvykle vznikne sama. Doporučuje ji zformalizovat, tedy zavést koordinované plánování vývoje a společné řízení integrace. Partnership se proto typicky nevolí od stolu. Mapa ho pojmenuje a doplní mu proces.

Evans přidává i konkrétní mechanismus. Zvláštní testovací sada ověří, že rozhraní odpovídá očekáváním klientského systému, a běží v continuous integration serverového systému. Bez ní zůstane z Partnershipu jen kalendář společných porad.

### Příklad: Catalog BC + Pricing BC v začínajícím startupu

Fiktivní e-shop: tým *Catalog* vlastní produktové informace (název, popis, obrázky, kategorie), tým *Pricing* cenotvorbu (základní cena, slevy, A/B test ceny pro různé segmenty). V rané fázi na sobě závisejí oběma směry: produktovou stránku nejde zobrazit bez ceny a cena bez produktu nemá čeho se týkat.

Týmy proto Partnership **pojmenují a zformalizují**: jeden produktový manažer pokrývá oba BC, retrospektivy jsou společné, release proces jednotný (deploy obou BC současně). Uspořádání funguje, dokud se domény neusadí natolik, aby mohly žít vlastním tempem.

### Symfony detail: monorepo a společný release

Adresářové uspořádání popisuje [struktura podle subdomén](/subdomeny#symfony-implications). Pro Partnership je podstatné, co oba BC v monorepu sdílejí navíc: jeden `composer.json`, společnou DI registraci v `config/services.yaml` a jednu konfiguraci message busu v `config/messenger.yaml`.

Oba BC si přitom drží **vlastní namespacy** (`App\Catalog`, `App\Pricing`) i **vlastní invarianty**; infrastruktura (DI kontejner, databázový server) je společná. Komunikují in-process přes synchronní transport Symfony Messengeru, bez serializovaného JSON po síti.

### Anti-vzor: „Partnership jako výchozí volba“

Partnership, který vznikne, **aniž by si ho týmy vědomě zvolily**, vede přímo k *Big Ball of Mud*. Typický důvod: „nemáme čas se domluvit, takže to budeme dělat dohromady“. Agregáty jednoho BC začnou číst tabulky druhého „protože je to rychlejší“. Doménové události ustoupí sdíleným service třídám. Po roce nikdo nedokáže říct, kde přesně končí Catalog a začíná Pricing.

:::callout{type="warn"}
**Partnership znamená nákladnou spolupráci.** Patří jen tam, kde oba týmy výslovně přijmou „padáme, nebo letíme spolu“. Kdo váhá, pravděpodobně potřebuje [Customer/Supplier](#customer-supplier) nebo [Shared Kernel](#shared-kernel). Jakmile týmy začnou mít odlišné priority, Partnership se rozpadá a následuje bolestivá reorganizace.
:::

### Indikátory, že Partnership přestává fungovat

- Týmy začínají odkládat vlastní funkce, protože čekají na druhý tým. Celková rychlost klesá.
- Retrospektivy se opakovaně točí kolem stejných mezitýmových napětí.
- Release proces se prodlužuje, protože koordinace dvou roadmap je příliš nákladná.
- Jeden tým získá výrazně odlišnou prioritu (např. Catalog SEO sprint, zatímco Pricing dělá compliance) a společné nasazení ztrácí důvod.

Pak je čas *Partnership rozpustit* a přejít na [Customer/Supplier](#customer-supplier) nebo [Open Host Service](#ohs) mezi oběma BC.

## 03.04 Shared Kernel {#shared-kernel}

**Shared Kernel** je *malý* modul kódu fyzicky sdílený mezi dvěma a více Bounded Contexts. Sdílení zavazuje všechny strany: žádný vlastník nesmí Shared Kernel změnit jednostranně, protože by porušil invarianty v ostatních BC. Změna SK vyžaduje **souhlas všech vlastníků**. Takový proces je drahý, proto musí SK zůstat malý.

Evans v *Domain-Driven Design* (2003) doporučuje jasnou hranicí vyznačit podmnožinu doménového modelu, na jejímž sdílení se týmy dohodly. Rozhodují náklady: synchronizovat celý model a kódovou bázi bývá příliš drahé, pečlivě vybraná podmnožina přinese většinu užitku za zlomek ceny. Kernel zahrnuje i příslušný kód či návrh databáze. Takto sdílený materiál má zvláštní status a nemění se bez konzultace s druhým týmem.

Ke vzoru patří i provozní režim, na který se často zapomíná. Týmy integrují společný systém pravidelně, byť řidčeji než uvnitř vlastního kontextu, a při každé integraci projdou testy obou týmů. Změny se obvykle dělají na oddělených kopiích kernelu a slučují v intervalech: kde tým integruje denně, kernel se slučuje jednou týdně. Cílem není duplicitu vymýtit, ale zmenšit ji a usnadnit integraci obou podsystémů.

### Kdy Shared Kernel zvolit

- Existuje koncept, který má v obou BC **identický význam** (typicky elementární VO: `Money`, `Currency`, `Email`, `UserId`).
- Konceptů je málo (řekněme < 10 tříd) a jsou stabilní (mění se jednou ročně, ne týdně).
- Týmy spolu dobře komunikují a koordinaci na sebe berou.

### Ukázka kódu: SharedKernel\Money modul

:::code{language="php" filename="shared-kernel/src/Domain/Money.php"}
<?php

declare(strict_types=1);

// shared-kernel/src/Domain/Money.php
namespace App\SharedKernel\Domain;

use InvalidArgumentException;

final readonly class Money
{
    public function __construct(
        public int $amountInCents,
        public Currency $currency,
    ) {
        if ($amountInCents < 0) {
            throw new InvalidArgumentException(
                'Money cannot be negative; direction belongs to the operation.'
            );
        }
    }

    public static function zero(Currency $currency): self
    {
        return new self(0, $currency);
    }

    public function add(self $other): self
    {
        if ($this->currency !== $other->currency) {
            // Vědomá zkratka: v Shared Kernelu, který sdílí víc kontextů,
            // by pojmenovaná výjimka znamenala další sdílený typ. Uvnitř
            // kontextu patří podle konvence knihy pojmenovaná třída.
            throw new \DomainException(
                "Cannot add {$this->currency->value} and {$other->currency->value}."
            );
        }
        return new self($this->amountInCents + $other->amountInCents, $this->currency);
    }

    public function multiply(int $factor): self
    {
        return new self($this->amountInCents * $factor, $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->amountInCents === $other->amountInCents
            && $this->currency === $other->currency;
    }
}
:::

`Money` je VO bez identity, a tedy vhodný kandidát na SK. Nezávisí na infrastruktuře, je `readonly` a testuje se izolovaně. Catalog v něm vyjadřuje základní cenu, Pricing slevu, Ordering celkovou částku objednávky – a ve všech BC znamená přesně totéž.

### Symfony detail: composer path repository

:::code{language="json" filename="composer.json"}
{
    "name": "ddd/eshop",
    "type": "project",
    "repositories": [
        {
            "type": "path",
            "url": "shared-kernel/",
            "options": { "symlink": true }
        }
    ],
    "require": {
        "ddd/shared-kernel": "@dev"
    }
}
:::

Shared Kernel se v Symfony monorepu typicky drží jako lokální composer balíček v adresáři `shared-kernel/`. Constraint musí být `@dev`: path repository symlinkuje pracovní kopii a verzi bere z aktuální větve, ne z git tagů. `"*"` skončí hláškou *„found ddd/shared-kernel[dev-main] but it does not match your minimum-stability"*. Tagy mají význam teprve tehdy, když se balíček přestěhuje do vlastního repozitáře a přidá se přes `type: vcs`. Změny SK procházejí **společným code review** všech zúčastněných týmů; pull requestům do SK ho automaticky přiřadí pravidlo v CODEOWNERS.

### Anti-vzor: „rozjetý“ Shared Kernel

Nejčastěji Shared Kernel selže tím, že **roste**. Tým si řekne: „máme tu `Money`, přidáme `Address` – vždyť adresa je taky všude stejná“. Pak `PhoneNumber`, pak `Customer`, pak `Order`… a najednou má SK 200 tříd a každá změna trvá týdny, protože vyžaduje souhlas tří týmů. Z kernelu se stal *Big Ball of Shared Mud*.

Pravidlo: **SK musí být malý, stabilní a recenzovaný všemi zúčastněnými týmy**. Když roste, bývají nově přidávané koncepty v jednotlivých BC ve skutečnosti *odlišné*: jen vypadají podobně a mají se modelovat samostatně. Velký koncept, který by jinak do SK patřil, si zaslouží samostatný BC s [Open Host Service](#ohs).

:::callout{type="note"}
**Shared Kernel vs. sdílená utility knihovna.** Knihovna pro logování, `HttpClient`, `Cache` nebo `EventDispatcher` *nejsou* Shared Kernel, ale běžné technické závislosti. Shared Kernel obsahuje výhradně **doménový model**: VO, doménové události, doménové výjimky.

Namespace `App\SharedKernel` v ukázkách knihy nese i technické bázové typy (rozhraní sběrnic, middleware, bázová třída agregátu). Shared Kernel v Evansově smyslu z něj tvoří jen doménová podmnožina, typicky `Money` a `Currency`. Technická část je obyčejná sdílená knihovna a změna v ní nevyžaduje souhlas všech vlastníků kontextů.
:::

## 03.05 Customer/Supplier {#customer-supplier}

**Customer/Supplier** je asymetrický vztah, ve kterém upstream (*supplier*) poskytuje data nebo službu a downstream (*customer*) je konzumuje. Od Conformistu (viz dále) se liší tím, že downstream **má hlas**. Může od suppliera výslovně požadovat nové funkce, supplier je přijme do backlogu a dohodne termín. *Kdy a jak je dodá, rozhoduje ale supplier.*

Evans (2003) varuje před oběma extrémy. Právo veta downstream týmu nebo těžkopádné procedury žádostí o změny ochromí volný vývoj upstreamu. Downstream bez vlivu je zase vydán na milost prioritám upstreamu. Řešením je jasný vztah zákazník–dodavatel: downstream vystupuje v plánovacích schůzkách jako zákazník upstreamu, požadavky se vyjednávají a rozpočtují a obě strany znají závazky i termíny.

### Příklad: Catalog (supplier) → Ordering (customer)

Ordering BC potřebuje k sestavení objednávky produktové ID a aktuální cenu. Produktová data spravuje Catalog. Data tečou jedním směrem: Ordering čerpá z Catalogu a Catalog ho bere jako „prvotřídního zákazníka“, aniž by ztratil svobodu rozhodovat o vlastním modelu.

Když Ordering tým řekne „potřebujeme v product DTO i `availableStock`“, Catalog tým to **neudělá okamžitě**. Posoudí, zda to do Catalog modelu patří. Stav skladu vlastní Warehouse BC (viz [mapování subdomén na kontexty](/subdomeny#subdomeny-na-bc)). Catalog z něj přebírá jen odvozenou dostupnost pro produktový výpis, takže pole do produktového DTO přidat může. Požadavek proto naplánuje do následujícího sprintu a dodá. Kdyby do modelu nezapadal, navrhl by alternativu, třeba aby Ordering četl dostupnost přímo z API Warehouse BC.

### Ukázka kódu: Symfony Messenger external transport

Customer/Supplier se v Symfony 8 typicky staví na **asynchronních událostech**. Catalog publikuje `ProductPriceChanged` do AMQP exchange, Ordering ho konzumuje přes vlastní Messenger transport.

:::code{language="yaml" filename="config/packages/messenger.yaml (Ordering BC)"}
# config/packages/messenger.yaml – downstream Ordering BC
framework:
    messenger:
        transports:
            from_catalog:
                dsn: '%env(CATALOG_AMQP_DSN)%'
                options:
                    exchange:
                        name: 'catalog.events'
                        type: 'topic'
                    queues:
                        ordering.from_catalog:
                            binding_keys: ['product.price_changed', 'product.discontinued']
                # Služba implementující Messenger SerializerInterface,
                # překládá JSON od Catalogu na lokální třídy Orderingu
                serializer: 'App\Ordering\Infrastructure\Messaging\CatalogEventSerializer'
                # Vlastní serializer konzumenta bývá decode-only. Retry ale
                # posílá zprávu zpět přes sender téhož transportu, tedy přes
                # encode() - a ten skončí výjimkou, která shodí workera.
                # Proto nula pokusů a rovnou failure transport. Retry sem
                # patří teprve tehdy, když serializer umí i encode().
                # Rozbor v kapitole DDD a microservices, sekce 19.08.
                retry_strategy:
                    max_retries: 0

# Příjem zajišťuje worker: php bin/console messenger:consume from_catalog --bus=event.bus
# (cizí zpráva nenese BusNameStamp, bez --bus by šla na výchozí sběrnici)
:::

:::callout{type="note"}
**Konzument sekci `routing` nepotřebuje.** Ta říká, na který transport Messenger zprávu pošle při dispatchi; konzumaci cizích zpráv neřídí. Aby worker dokázal event z fronty `ordering.from_catalog` přečíst, potřebuje transport vlastní serializer (volba `serializer` v konfiguraci transportu), který JSON payload od Catalogu namapuje na lokální třídu `ProductPriceChanged`. Výchozí serializer Messengeru totiž očekává zprávy, které odeslal sám. Implementaci takového serializeru ukazuje kapitola [DDD a microservices](/ddd-a-microservices#symfony), deduplikaci na straně konzumenta [Outbox Pattern](/outbox-pattern#inbox).

Symfony 8.1 k tomu přidalo dva nástroje. Atribut `#[AsMessage(serializedTypeName: 'catalog.product.price_changed')]` nahradí PHP FQCN v hlavičce `type` vlastní hodnotou. Jméno zprávy se tím stává součástí publikovaného kontraktu, ne interním detailem namespace producenta. A selhání dekódování už tiše nemizí: receiver zprávu při chybě dekódování nesmaže, pošle ji běžnou retry/failure cestou a nečitelný payload skončí ve failure transportu. Platí to ale jen pro `MessageDecodingFailedException`. Jiná výjimka ze serializeru shodí worker a zpráva se po restartu vrátí znovu.
:::

A handler v Orderingu:

:::code{language="php" filename="src/Ordering/Application/EventHandler/ProductPriceChangedHandler.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\EventHandler;

use App\Ordering\Application\ExternalEvent\ProductPriceChanged;
use App\Ordering\Domain\PriceCache;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'event.bus')]
final class ProductPriceChangedHandler
{
    public function __construct(
        private readonly PriceCache $priceCache,
    ) {}

    public function __invoke(ProductPriceChanged $event): void
    {
        // Ordering si drží lokální projekci ceny – eventually consistent.
        $this->priceCache->update(
            productId: $event->productId,
            newPrice: $event->newPriceCents,
            currency: $event->currency,
            effectiveAt: $event->occurredAt,
        );
    }
}
:::

### Stabilní kontrakt jako základ

Customer/Supplier vyžaduje **stabilní kontrakt**. Bez něj je každá změna upstream modelu breaking change pro všechny downstream konzumenty. V praxi se proto *kombinuje* s [Open Host Service](#ohs) jako kanálem a [Published Language](#published-language) jako formátem zpráv (sekce 03.08 a 03.09).

### Plánovací rituály mezi týmy

Customer/Supplier potřebuje aspoň minimální koordinační rituály:

- **Pravidelný společný grooming** (typicky 1× za sprint), kde downstream prezentuje své požadavky.
- **Dokumentovaná roadmapa upstreamu** – downstream musí vidět, co se chystá a kdy čekat breaking changes.
- **Eskalační kanál** – kdo rozhoduje, když se týmy neshodnou? Typicky produktový manažer nebo architekt.

Bez nich sklouzne Customer/Supplier do [Conformistu](#conformist): downstream přestane mít hlas a jen se přizpůsobuje.

### Kontrakt vynucený testy, ne dohodou

Rituály pokrývají organizační polovinu vzoru. Evans (2003) přidává technickou: společně vyvinuté automatizované akceptační testy ověřují očekávané rozhraní upstreamu. Patří do testovací sady upstream týmu a běží v jeho continuous integration. Upstream pak může měnit implementaci beze strachu z vedlejších efektů dole – rozbitý downstream kontrakt shodí build u něj, ne až v produkci u zákazníka.

Dnes má tento mechanismus jméno i nástroje. Ian Robinson ho v roce 2006 popsal jako *consumer-driven contracts* [[4]](https://martinfowler.com/articles/consumerDrivenContracts.html). Konzument formuluje očekávání, poskytovatel je drží zelené ve své pipeline. V PHP k tomu slouží Pact z balíčku `pact-foundation/pact-php`. Vyplatí se všude, kde má upstream víc než jednoho konzumenta a breaking change je lepší odhalit dřív než telefonátem.

## 03.06 Conformist {#conformist}

**Conformist** je role downstreamu v asymetrickém vztahu: downstream *vědomě rezignuje* na vlastní model a přebírá upstream model 1:1, bez překladu a bez validace. Je to úspora na hranici, kde *boj o vlastní model nestojí za to*.

Evans (2003) situaci popisuje bez příkras: když upstream nemá motivaci vycházet potřebám downstream týmu vstříc, je downstream bezmocný. Otrocké převzetí upstream modelu odstraní složitost překladu mezi kontexty. Je-li upstream design dost dobrý nebo kompatibilní, nemusí to způsobit větší potíže. Jeden zisk Evans uvádí výslovně: s upstream týmem začnete sdílet Ubiquitous Language.

### Kdy Conformist zvolit

- **Externí dodavatel bez navazující doménové logiky** – data ze SaaS (Stripe, Shopify) se jen zobrazují nebo přeposílají a bojovat proti jejich modelu nemá smysl. Jakmile na nich stojí vlastní pravidla, jako platby v objednávce nebo identita uživatele, patří mezi SaaS a doménu [ACL](#acl).
- **Regulátor** – banka přijímá ISO 20022 zprávy. Boj proti formátu by byl boj proti standardu.
- **Reporting nebo dashboard BC**, který data jen přebírá a zobrazuje.
- **Krátkodobé řešení**, dokud se investice do ACL nevyplatí.

### Příklad: Reporting BC přijímá Stripe payment objekty 1:1

:::code{language="php" filename="src/Reporting/Application/StripePaymentReportRepository.php"}
<?php

declare(strict_types=1);

namespace App\Reporting\Application;

// Conformist: žádné vlastní VO, používáme přímo Stripe SDK objekty
use Stripe\PaymentIntent;

final class StripePaymentReportRepository
{
    public function __construct(
        private readonly \Stripe\StripeClient $stripe,
    ) {}

    /**
     * @return list<PaymentIntent>
     */
    public function getPaymentsInMonth(int $year, int $month): array
    {
        $from = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));

        $payments = $this->stripe->paymentIntents->all([
            'created' => [
                'gte' => $from->getTimestamp(),
                'lt'  => $from->modify('+1 month')->getTimestamp(),
            ],
            'limit'   => 100,
        ])->autoPagingIterator(); // stránkuje přes všechny platby měsíce

        return iterator_to_array($payments, false);
    }

    public function listMonthlyPayments(int $year, int $month): array
    {
        $payments = $this->getPaymentsInMonth($year, $month);

        return array_map(
            // Reporting používá pole ze Stripe tak, jak jsou – currency, amount,
            // status. Žádný překlad na Money VO, žádné české doménové pojmy.
            fn(PaymentIntent $p) => [
                'id'       => $p->id,
                'amount'   => $p->amount,        // Stripe používá centy
                'currency' => $p->currency,      // 'usd', 'eur' lower-case
                'status'   => $p->status,
            ],
            $payments,
        );
    }
}
:::

Reporting je vůči Stripe vědomě Conformist. Žádný převod na `Money` VO, žádný překlad `'usd'` → `Currency::USD`. Když Stripe přejmenuje pole nebo přidá nový status, Reporting změnu přijme. Zisk je **nulová investice do ACL**, cena **křehkost vůči neslučitelným změnám upstreamu**.

### Kompromis Conformistu

Conformist *ušetří*:

- Kód překladu (DTO → VO mapování).
- Pochopení dvou modelů namísto jednoho.
- Údržbu testů ACL vrstvy.

Conformist *zaplatí*:

- Při každé neslučitelné změně upstreamu se downstream musí přepsat.
- Doménová logika downstreamu používá pojmy upstreamu a srozumitelnost tím trpí.
- Když upstream službu ukončí, musí downstream přepsat všechno, co z jeho modelu přejal.
- Druhý upstream se přidává těžko (PayPal vedle Stripe), protože celá doménová logika kopíruje Stripe.

U proprietárního dodavatele vychází bilance záporně, jakmile na převzatém modelu stojí vlastní doménová logika: přejímáte cizí model, který se mění podle cizí roadmapy. U integrace se standardem se obrací. ISO 20022, iCalendar nebo CloudEvents definují stabilní, veřejně popsané pojmy, které čte celý obor. Conformita vůči standardu přináší sdílený jazyk s každým dalším účastníkem trhu.

:::callout{type="warn"}
**Conformist je krátkodobá úleva s dlouhodobou cenou.** Když upstream provede neslučitelnou změnu, rozbije se i downstream. Má-li downstream *jakoukoliv* doménovou logiku závislou na konzumovaných datech (a má s ní žít déle než upstream), **patří sem ACL**. Conformist obstojí jen tam, kde je downstream opravdu jen průchozí transformací (reporting, log forwarder, jednoduchý webhook handler).
:::

### Conformist jako přechodný stav

Conformist bývá přijatelný *dočasně*, třeba když projekt potřebuje rychle dodat MVP a integrace s upstreamem nesnese odklad. Rozumné je pak ho zvolit, ale **zapsat technický dluh do backlogu**: „za 6 měsíců, až budeme vědět, jak Reporting používáme, postavíme ACL“. Bez zápisu Conformist „uzraje“ v trvalé řešení a refaktor je pak dvojnásob bolestivý.

## 03.07 Anti-Corruption Layer (ACL) {#acl}

**Anti-Corruption Layer** (ACL) je izolační vrstva mezi downstream doménovým modelem a cizím (legacy, externím, nevstřícným) protějškem. Překládá oběma směry, validuje vstupní data a *filtruje neplatné stavy* dřív, než dorazí do domény. Sahá se po něm tam, kde downstream nemá vliv na upstream, ale vlastní model chránit chce. Chyby v jeho implementaci bývají nenápadné, protože cizí pojmy prosakují do domény postupně.

Evans (2003) rozlišuje dvě situace. Mezi dobře navrženými kontexty se spolupracujícími týmy může být překladová vrstva prostá. Když ale chybí kontrola nebo komunikace potřebná pro Shared Kernel, Partnership či Customer/Supplier, překlad se stává obranou. Downstream klient si pak vytvoří izolační vrstvu, která mu funkčnost upstream systému zpřístupní v pojmech jeho vlastního doménového modelu.

:::diagram{fig="03.7-A" title="Anatomie Anti-Corruption Layeru: tři odpovědnosti translátoru" src="images/diagrams/12_context_mapping/acl_anatomy.svg"}
:::

### Tři odpovědnosti ACL

1. **Schema mapping** – překlad datových struktur: SOAP response, REST DTO nebo CSV řádek na doménová VO a entity. Otázka zní „jak vypadá payload“.
2. **Concept translation** – překlad *významu* dat. Upstream používá `customerNumber` jako int, downstream `CustomerId` jako UUID. Upstream má status `"PENDING"`, downstream enum `OrderState::AwaitingPayment`. Otázka zní „co to znamená“.
3. **Anti-corruption** – validace a filtrace. Záporné částky, chybějící povinná pole, status mimo známý enum, datum v budoucnosti – všechno musí ACL odmítnout, *než* se to dostane do domény. Otázka zní „je to důvěryhodné“.

### Ukázka kódu: kompletní LegacyBillingTranslator

:::code{language="php" filename="src/Ordering/Infrastructure/Acl/LegacyBillingTranslator.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Acl;

use App\Ordering\Domain\Event\InvoicePaid;
use App\Ordering\Domain\ValueObject\InvoiceId;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * DTO upstreamu: přesně to, co vrací legacy SOAP endpoint. Doména ho nikdy
 * nevidí - je to vstup ACL, ne jeho výstup.
 */
final readonly class InvoicePaidSoapResponse
{
    public function __construct(
        public string $invoiceNumber,
        public int $amountInCents,
        public string $status,
        public string $paidAtIso,
        public string $currencyCode = 'EUR',
    ) {
    }
}

/**
 * ACL mezi legacy Billing systémem (SOAP) a Ordering BC.
 *
 * Tři odpovědnosti:
 *   1. Schema mapping  – InvoicePaidSoapResponse => InvoicePaid
 *   2. Concept translation – invoiceNumber (string, např. INV-2025-00042) => InvoiceId (UUID)
 *   3. Anti-corruption – odmítá neplatné stavy z legacy
 */
final class LegacyBillingTranslator
{
    public function translateInvoicePaid(InvoicePaidSoapResponse $r): InvoicePaid
    {
        // (3) Anti-corruption: legacy umí poslat záporný amount jako „credit“
        if ($r->amountInCents < 0) {
            throw new UnrecoverableMessageHandlingException(
                'Negative amount from legacy; credits are not supported in Ordering BC.'
            );
        }

        // (3) Anti-corruption: chybějící identifikátor
        if ($r->invoiceNumber === '') {
            throw new UnrecoverableMessageHandlingException('Missing invoiceNumber in legacy payload.');
        }

        // (3) Anti-corruption: legacy umí poslat status, kterému nerozumíme
        if ($r->status !== 'PAID') {
            throw new UnrecoverableMessageHandlingException(
                "Unsupported legacy status '{$r->status}'; expected PAID."
            );
        }

        // (3) Anti-corruption: chybějící datum. Bez téhle kontroly udělá
        // `new \DateTimeImmutable('')` z prázdného řetězce aktuální čas
        // a doména dostane „zaplaceno právě teď“ místo chyby.
        $paidAt = \DateTimeImmutable::createFromFormat(
            \DateTimeInterface::ATOM,
            $r->paidAtIso,
        );

        if ($paidAt === false) {
            throw new UnrecoverableMessageHandlingException(
                "Unparsable paidAt '{$r->paidAtIso}'; expected ISO 8601."
            );
        }

        if ($paidAt > new \DateTimeImmutable()) {
            throw new UnrecoverableMessageHandlingException('Legacy sent a future paidAt.');
        }

        // (3) Anti-corruption: měnu překládáme, ne přepisujeme. Natvrdo
        // zapsané EUR by tiše změnilo částku na každé faktuře v jiné měně -
        // vrstva proti korupci dat by data sama korumpovala.
        $currency = Currency::tryFrom($r->currencyCode)
            ?? throw new UnrecoverableMessageHandlingException(
                "Unsupported legacy currency '{$r->currencyCode}'."
            );

        // (1) Schema mapping + (2) Concept translation
        return new InvoicePaid(
            invoiceId: InvoiceId::fromLegacy($r->invoiceNumber),
            paidAt:    $paidAt,
            amount:    new Money($r->amountInCents, $currency),
        );
    }
}
:::

Translátor je `final` třída s jedinou veřejnou metodou. Nemá stav, cache ani vedlejší efekty. Vstupem je upstream DTO, výstupem doménová událost. Na téhle jednoduchosti ACL stojí; translátor se stavem a více vstupy se testuje i udržuje podstatně hůř.

### Test ACL

:::code{language="php" filename="tests/Ordering/Infrastructure/Acl/LegacyBillingTranslatorTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Infrastructure\Acl;

use App\Ordering\Infrastructure\Acl\InvoicePaidSoapResponse;
use App\Ordering\Infrastructure\Acl\LegacyBillingTranslator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

final class LegacyBillingTranslatorTest extends TestCase
{
    public function testTranslatesPaidInvoice(): void
    {
        $translator = new LegacyBillingTranslator();

        $event = $translator->translateInvoicePaid(new InvoicePaidSoapResponse(
            invoiceNumber: 'INV-2025-00042',
            amountInCents: 12_345,
            status:        'PAID',
            paidAtIso:     '2025-04-29T10:00:00Z',
        ));

        $this->assertSame(12_345, $event->amount->amountInCents);
        $this->assertSame('EUR', $event->amount->currency->value);
    }

    public function testKeepsLegacyCurrency(): void
    {
        $translator = new LegacyBillingTranslator();

        $event = $translator->translateInvoicePaid(new InvoicePaidSoapResponse(
            invoiceNumber: 'INV-3',
            amountInCents: 100,
            status:        'PAID',
            paidAtIso:     '2025-04-29T10:00:00Z',
            currencyCode:  'USD',
        ));

        $this->assertSame('USD', $event->amount->currency->value);
    }

    public function testRejectsMissingPaidAt(): void
    {
        $translator = new LegacyBillingTranslator();

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $translator->translateInvoicePaid(new InvoicePaidSoapResponse(
            invoiceNumber: 'INV-4',
            amountInCents: 100,
            status:        'PAID',
            paidAtIso:     '', // prázdné pole by se jinak přeložilo na „teď“
        ));
    }

    public function testRejectsFuturePaidAt(): void
    {
        $translator = new LegacyBillingTranslator();

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $translator->translateInvoicePaid(new InvoicePaidSoapResponse(
            invoiceNumber: 'INV-5',
            amountInCents: 100,
            status:        'PAID',
            paidAtIso:     '2099-01-01T00:00:00Z',
        ));
    }

    public function testRejectsNegativeAmount(): void
    {
        $translator = new LegacyBillingTranslator();

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $translator->translateInvoicePaid(new InvoicePaidSoapResponse(
            invoiceNumber: 'INV-1',
            amountInCents: -100,
            status:        'PAID',
            paidAtIso:     '2025-04-29T10:00:00Z',
        ));
    }

    public function testRejectsUnknownStatus(): void
    {
        $translator = new LegacyBillingTranslator();

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $translator->translateInvoicePaid(new InvoicePaidSoapResponse(
            invoiceNumber: 'INV-2',
            amountInCents: 100,
            status:        'CANCELLED', // legacy občas takhle pošle
            paidAtIso:     '2025-04-29T10:00:00Z',
        ));
    }
}
:::

ACL nemá stav a má jediný vstupní bod, takže testy mají tvar dvou tabulek: vstup → výstup a vstup → výjimka. Každý nový okrajový případ z produkce přibude jako nový test.

### Anti-vzor: prosakující ACL

ACL nejčastěji selže tak, že **cizí pojmy začnou prosakovat do domény**. Symptomy:

- Doménová třída `Order` má pole `legacyInvoiceNumber: string`.
- Doménová událost `OrderShipped` má v payloadu `stripeChargeId`.
- Application Service kontroluje `$soapResponse->status === 'PAID'`.
- ACL třída se rozrůstá do 1000 řádků s mnoha veřejnými metodami a sdíleným stavem.

Pravidlo: **ACL drží jednu odpovědnost.** Vrstva s desítkami metod a sdíleným stavem už ACL není. Jeden upstream koncept = jeden translátor. Jeho výstupem je *vždy* doménový VO, entita nebo událost, nikdy surové DTO. Microsoft Azure Architecture Center radí totéž: vrstvu soustředit na překlad a nedávat do ní obchodní pravidla ani orchestraci [[5]](https://learn.microsoft.com/azure/architecture/patterns/anti-corruption-layer). Obchodní pravidlo v translátoru patří do doménového modelu, orchestrace do *Application Service*. Ani jedno nemá zůstat schované v ACL.

### Kdy ACL nestavět

ACL dostává v této kapitole nejvíc prostoru, což svádí brát ho jako výchozí volbu. Tou ale není: vrstva něco stojí a ve třech situacích se investice do ní nevrátí.

Prvním případem je zanedbatelný sémantický rozdíl. Když upstream i downstream používají stejné pojmy ve stejném významu, zbude z ACL prázdná mapovací vrstva, která kopíruje pole z DTO do VO se stejnými jmény. Azure Architecture Center tuto situaci uvádí jako důvod, proč vzor nemusí být vhodný [[5]](https://learn.microsoft.com/azure/architecture/patterns/anti-corruption-layer). Když není co překládat, není co stavět.

Druhým případem je latence a provoz. ACL nasazený jako samostatná služba přidává síťový skok, další proces k monitorování a další místo, kde se škáluje. Při vysoké propustnosti se z něj stane úzké hrdlo a ladí se dvakrát: jednou doména, jednou překlad.

Třetí případ je časový. Odchází-li legacy systém za tři měsíce, investice do plnohodnotné vrstvy s testovací sadou se nevrátí. Zda je ACL trvalým prvkem architektury, nebo dočasným lešením pro migraci, patří do textového popisu vztahu na Context Mapě. Jinak lešení zůstane stát navždy.

### ACL a Strangler Fig Pattern

Na Anti-Corruption Layeru stojí vzor *Strangler Fig* pro postupnou migraci z legacy (viz kapitola [Migrace z CRUD na DDD](/migrace-z-crud)). **Každý nový BC je od legacy oddělen ACL**, dokud legacy nezmizí. Pak ACL většinou zmizí také, nebo se zjednoduší na čistý translátor bez anti-corruption logiky.

## 03.08 Open Host Service (OHS) {#ohs}

**Open Host Service** je role upstreamu, který *otevřeně publikuje* stabilní dokumentovaný protokol pro **mnoho** downstream konzumentů. Místo N různých integračních smluv (jeden customer = jeden kontrakt) udržuje *jeden veřejný protokol* a downstreamy se mu přizpůsobí.

Evans (2003) vychází z pozorování, že úprava translátoru pro každého z mnoha integrujících se sousedů tým utopí. Tým proto definuje protokol, který subsystém zpřístupní jako sadu služeb, a otevře ho všem, kdo integraci potřebují. Protokol se rozšiřuje podle nových integračních požadavků. Výjimkou jsou idiosynkratické potřeby jediného týmu: ty řeší jednorázový translátor, aby sdílený protokol zůstal malý a soudržný.

### Kdy zvolit OHS

- **3+ downstream konzumentů**. S jedním konzumentem se OHS nevyplatí, stačí Customer/Supplier ad hoc.
- **Stabilní doména**. Upstream model se mění zřídka, takže se investice do veřejného protokolu vrátí.
- **Otevřená integrace**, kde konzumentem může být i třetí strana (partneři, white-label klienti, mobilní aplikace).

### Implementace v Symfony 8

V Symfony 8 má OHS typicky jednu z těchto podob:

- **REST API** přes `api-platform/core` nebo vlastní controllery, popsané specifikací OpenAPI.
- **gRPC** přes `spiral/roadrunner-grpc`, popsané `.proto` souborem.
- **Event stream** publikovaný přes RabbitMQ / Kafka, popsaný JSON Schema (přechod k [PL](#published-language)).

### Ukázka kódu: minimální OHS endpoint s verzováním

:::code{language="php" filename="src/Catalog/Infrastructure/Http/OpenHostService/ProductController.php"}
<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Http\OpenHostService;

use App\Catalog\Application\Query\GetProductQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ProductController extends AbstractController
{
    use HandleTrait;

    public function __construct(MessageBusInterface $queryBus)
    {
        $this->messageBus = $queryBus;
    }

    /**
     * OHS v1 – stabilní kontrakt zveřejněný v OpenAPI.
     * Verze v URL ('/api/v1/...') je explicitní záruka, že se kontrakt nemění.
     */
    #[Route('/api/v1/products/{id}', name: 'api_v1_product_get', methods: ['GET'])]
    public function getProductV1(string $id): JsonResponse
    {
        $product = $this->handle(new GetProductQuery($id));

        return $this->json($product, context: ['groups' => ['ohs.v1']]);
    }

    /**
     * OHS v2 – přidává pole 'availableStock'. v1 zůstává funkční pro staré klienty.
     */
    #[Route('/api/v2/products/{id}', name: 'api_v2_product_get', methods: ['GET'])]
    public function getProductV2(string $id): JsonResponse
    {
        $product = $this->handle(new GetProductQuery($id));

        return $this->json($product, context: ['groups' => ['ohs.v1', 'ohs.v2']]);
    }
}
:::

Serializační skupiny fungují jen nad objektem s atributy `#[Groups]`. Když
`GetProductQuery` vrátí prosté pole, `groups` v kontextu nic nedělají a obě
verze vrátí totéž – včetně polí, která v1 slibovala nemít. View model
proto potřebuje atributy:

:::code{language="php" filename="src/Catalog/Application/Query/ProductView.php"}
<?php

declare(strict_types=1);

namespace App\Catalog\Application\Query;

use Symfony\Component\Serializer\Attribute\Groups;

final readonly class ProductView
{
    public function __construct(
        #[Groups(['ohs.v1'])]
        public string $id,
        #[Groups(['ohs.v1'])]
        public string $name,
        #[Groups(['ohs.v1'])]
        public int $priceCents,
        // Přidáno ve v2; v1 odpověď ho neobsahuje.
        #[Groups(['ohs.v2'])]
        public int $availableStock,
    ) {
    }
}
:::

**V1 a v2 koexistují.** Zveřejněná OHS v1 je *závazek*: jakmile ji nějaký downstream používá, nesmí se rozbít. Bez explicitního verzování to není OHS, jen „REST endpoint s nedostatečnou disciplínou“. Přidání pole samo o sobě v2 nevyžaduje; v ukázce slouží v2 jen k předvedení souběhu verzí.

### Strategie verzování

Tři běžné přístupy k verzování OHS:

- **Verzování v URI** (`/api/v1/...`) – nejčitelnější, cacheovatelné na úrovni HTTP, doporučené pro veřejné API.
- **Verzování v hlavičce** (`Accept: application/vnd.catalog.v2+json`) – čistší URL, ale složitější diagnostika a ladění.
- **Query parametr** (`?api-version=2`) – flexibilní, ale svádí k „polovičnímu verzování“, ve kterém v1 nikdy nezmizí.

### Politika zastarávání

OHS potřebuje politiku zastarávání. Příklad pro veřejné API:

- Jakmile vyjde nová majoritní verze (v3), dokumentace označí starší verzi (v1) jako *zastaralou*.
- Hlavičky `Deprecation: @1688169599` a `Sunset: Fri, 31 Dec 2027 23:59:59 GMT` se posílají v každé odpovědi v1.
- Minimálně 6 měsíců před odstraněním v1 dostanou všichni známí klienti oznámení.
- Po odstranění v1 vrací `410 Gone` s odkazem na migrační průvodce.

Formát obou hlaviček předepisují dvě různá RFC, která se v praxi často zaměňují. `Deprecation` definuje RFC 9745 (Standards Track, březen 2025) jako strukturované pole typu Date, tedy unixový timestamp se zavináčem [[6]](https://www.rfc-editor.org/rfc/rfc9745.html). Starší návrhy povolovaly hodnotu `true`; ta dnes platná není. `Sunset` pochází z RFC 8594 a používá datum v HTTP formátu [[7]](https://www.rfc-editor.org/rfc/rfc8594.html). Časový bod v `Sunset` nesmí předcházet ten v `Deprecation`.

:::callout{type="pattern"}
**Bez politiky verzování je OHS deklarace bez závazku.** Evansova definice verzování nepředepisuje, mluví o publikovaném protokolu a jeho rozšiřování. Praxe veřejných API k němu ale vede: jakmile kontrakt konzumuje víc týmů, vyjmenujte neslučitelné změny za poslední rok, zveřejněte kalendář zastarávání a nabídněte návod pro onboarding.
:::

## 03.09 Published Language (PL) {#published-language}

**Published Language** je dobře dokumentovaný, formálně specifikovaný *formát* zpráv mezi Bounded Contexts, nezávislý na programovacím jazyce, frameworku i databázi. Každý konzument si ho může přečíst, validovat proti němu a generovat z něj kód.

Evans (2003) doporučuje jako společné komunikační médium dobře dokumentovaný sdílený jazyk, který vyjádří potřebné doménové informace; do něj a z něj se podle potřeby překládá. Podstatné je zdůvodnění, proč tím jazykem nemá být přímo doménový model jednoho z kontextů. Model použitý jako výměnný formát zmrzne. Přestane reagovat na potřeby vývoje, protože každá jeho změna mění veřejný kontrakt. Vernon (2013) k tomu dodává, že Published Language sahá dál než schema. Je to *Ubiquitous Language pro integraci*: pojmenovává koncepty, jejich invarianty i sémantiku.

### OHS vs. PL – kanál vs. formát

Vztah OHS a PL se často plete. Rozdíl:

- **OHS je kanál** – REST endpoint, gRPC service, AMQP exchange. „Jak se data dostanou ven.“
- **PL je formát** – JSON Schema, OpenAPI, Avro, Protocol Buffers. „Jak data vypadají a co znamenají.“

OHS bez PL je REST endpoint vracející ad-hoc JSON, proti kterému downstream nemá jak validovat. Opačná kombinace, PL bez OHS (Avro schema na disku), selhává jinak: nikdo neví, jak data získat. **Plnohodnotná veřejná integrace = OHS + PL**.

### Příklady standardů PL

- **JSON Schema** ([json-schema.org](https://json-schema.org/)) – nejběžnější pro REST a event payloady.
- **OpenAPI** ([openapis.org](https://www.openapis.org/)) – popis kompletního REST API včetně paths, parameters, schemas.
- **AsyncAPI** ([asyncapi.com](https://www.asyncapi.com/)) – analogie OpenAPI pro asynchronní (eventní) integrace.
- **CloudEvents** ([cloudevents.io](https://cloudevents.io/)) – CNCF specifikace obálky pro eventy (typ, source, id, time).
- **Avro / Protobuf** – binární formáty s povinným schématem, oblíbené pro Kafku a gRPC.

### Ukázka kódu: JSON Schema pro OrderPlaced event

:::code{language="json" filename="order-placed-v1.json"}
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "https://example.com/events/order-placed-v1.json",
  "title": "OrderPlaced",
  "description": "Integrační událost publikovaná po úspěšném vytvoření objednávky v Ordering BC.",
  "type": "object",
  "required": ["eventId", "orderId", "customerId", "totalAmountCents", "currency", "occurredAt"],
  "properties": {
    "eventId": {
      "type": "string",
      "format": "uuid",
      "description": "Unikátní ID této instance eventu (pro deduplikaci na konzumentech)."
    },
    "orderId": {
      "type": "string",
      "format": "uuid",
      "description": "ID objednávky v Ordering BC."
    },
    "customerId": {
      "type": "string",
      "format": "uuid",
      "description": "ID zákazníka v Identity BC. Stabilní napříč BC."
    },
    "totalAmountCents": {
      "type": "integer",
      "minimum": 0,
      "description": "Celková částka v nejmenší jednotce měny (centech)."
    },
    "currency": {
      "type": "string",
      "pattern": "^[A-Z]{3}$",
      "description": "ISO 4217 kód měny (EUR, CZK, USD)."
    },
    "occurredAt": {
      "type": "string",
      "format": "date-time",
      "description": "ISO 8601 timestamp v UTC, kdy upstream event vyvolal."
    }
  }
}
:::

Schéma se publikuje na URL `https://example.com/events/order-placed-v1.json` jako **kanonický kontrakt**, proti kterému validuje producent i každý konzument. Chybí v něm záměrně `"additionalProperties": false`. Konzument ověřuje povinná pole a neznámá pole ignoruje (*tolerant reader*). Nové nepovinné pole, například `shippingAddressId`, proto přibude ve v1 a konzumenti ho začnou číst, až ho budou potřebovat. Schéma `order-placed-v2.json` vzniká jen při rozbíjející změně: odebrání či přejmenování pole, změně typu nebo významu. Obě verze pak koexistují nejméně po dobu okna zastarávání.

:::callout{type="pattern"}
**Konzument závisí na schématu, ne na třídě.** Vernon to v *Domain-Driven Design Distilled* formuluje přímo. Konzumenti nemají používat typy událostí publikujícího kontextu, ale výhradně jejich schéma, tedy Published Language. Publikují-li se události jako JSON, konzument je parsuje a mapuje na vlastní typ. Sdílený composer balíček s třídami událostí je pohodlný, ale je to skrytý [Shared Kernel](#shared-kernel) se všemi jeho náklady. Pravidlo, že agregáty se odkazují jen přes ID, tu platí o úroveň výš: kontexty se odkazují jen přes kontrakt.
:::

### Validace proti schématu v Symfony

:::code{language="php" filename="src/Ordering/Infrastructure/PublishedLanguage/OrderPlacedValidator.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\PublishedLanguage;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

final class OrderPlacedValidator
{
    public function __construct(
        private readonly Validator $validator,
    ) {
        // URI schématu je identifikátor, ne adresa ke stažení.
        // Opis po síti nesahá – soubor je nutné zaregistrovat.
        $this->validator->resolver()?->registerFile(
            'https://example.com/events/order-placed-v1.json',
            __DIR__ . '/schema/order-placed-v1.json',
        );
    }

    public function validate(string $json): void
    {
        $data = json_decode($json, false, flags: JSON_THROW_ON_ERROR);

        $result = $this->validator->validate(
            $data,
            'https://example.com/events/order-placed-v1.json',
        );

        if (!$result->isValid()) {
            $errors = (new ErrorFormatter())->format($result->error());
            throw new UnrecoverableMessageHandlingException(
                'Payload does not match OrderPlaced v1 schema: ' . json_encode($errors),
            );
        }
    }
}
:::

Ukázka staví na knihovně `opis/json-schema`, která vrací strukturovaný popis chyby; alternativou je `justinrainbow/json-schema`. URI v `validate()` slouží jen jako identifikátor schématu. Knihovna ho po síti nenačte, dokud ho nezaregistrujete pomocí `registerFile()`, `registerRaw()` nebo `registerPrefix()`. Schéma tak zůstává verzovaným souborem v repozitáři, ne vzdálenou závislostí za běhu. Na straně konzumenta je validace proti schématu první krok ACL. Neprojde-li payload, validátor vyhodí `UnrecoverableMessageHandlingException` a zpráva skončí v dead letter queue. Bez této validace se downstream BC vystavuje všem chybám upstreamu.

:::callout{type="note"}
### Nástroje: schema-first vs. code-first

- **Schema-first** – zdrojem pravdy je JSON Schema nebo OpenAPI, kód z něj vzniká generováním (např. `jane-php/open-api-3`). Upstream nemůže omylem rozbít kontrakt, protože je to oddělený artefakt.
- **Code-first** – zdrojem pravdy jsou třídy v kódu, schéma se generuje (Symfony Serializer s `nelmio/api-doc-bundle`). Vývoj je rychlejší, interní změna kódu ale může do veřejného kontraktu projít nepozorovaně.

Pro skutečně veřejné OHS je schema-first bezpečnější. Interní integraci mezi týmy téže firmy code-first často stačí a iteruje rychleji.
:::

## 03.10 Separate Ways {#separate-ways}

**Separate Ways** je strategické rozhodnutí, že dva Bounded Contexts *nebudou integrovány vůbec*. Tým přijímá duplicitu dat nebo paralelní procesy, protože propojení by stálo víc, než přinese. Jako jediný ze vzorů znamená „žádný vztah“.

Evans (2003) připomíná, že integrace je vždy drahá a přínos někdy bývá malý. Bounded Context lze proto prohlásit za nepropojený s ostatními. Vývojáři pak v takto malém rozsahu najdou specializovaná řešení bez ohledu na zbytek systému.

### Příklad: Marketing BC posílá maily přes vlastní SendGrid

Identity BC drží hlavní seznam zákazníků s preferencemi. Marketing BC posílá hromadné mailové kampaně. Integrovat je jde dvěma způsoby:

- Identity by publikovala událost `CustomerEmailChanged` a Marketing by si držel projekci.
- Marketing by před každým odesláním ověřoval u Identity, zda má zákazník opt-in.

Marketingový tým si spočítá: 50 kampaní ročně, integrace stojí 200 hodin vývoje a 8 hodin údržby měsíčně. Riziko špatně synchronizovaného opt-in stavu zůstane nenulové i s integrací. Místo toho přijme **Separate Ways**:

- Marketing si drží *vlastní* mailing list v SendGridu. Souhlas s obchodními sděleními se uděluje i odvolává jen tam.
- Odhlášení přes odkaz v patičce nebo přes hlavičku `List-Unsubscribe` zapíše SendGrid do globálního seznamu odhlášených.
- Identity o marketingovém souhlasu nic neví. Stránka s preferencemi v zákaznickém účtu jen odkazuje na centrum preferencí v SendGridu.

Řešení má své ústupky. Zákazník spravuje e-maily jinde než zbytek účtu a Marketing nemůže cílit kampaně podle dat z Identity. Zato je **levné** a odhlášení platí hned, jak požaduje GDPR (čl. 7 odst. 3 a čl. 21 odst. 3) i zákon č. 480/2004 Sb. Rozhodnutí padlo vědomě a stojí na jediné podmínce: souhlas žije na jednom místě. Kdyby se zákazník mohl odhlásit i v Identity, Marketing by se o tom nedozvěděl a každá další kampaň by byla porušením zákona, ne ústupkem.

### Kdy Separate Ways zvážit

- **Integrace s malou hodnotou** – synchronizovaná data uživateli výrazně nepomohou.
- **Drahá synchronizace** – integrace by vyžadovala distribuovaný konsensus, eventually consistent projekce, složitou retry logiku.
- **Krátká životnost jednoho z BC** – marketingový nástroj na kampaně se mění každé 2 roky; investice do hluboké integrace se nevyplatí.
- **Externí SaaS** bez kvalitního API – integrace by stejně byla nestabilní.

### Anti-vzor: „Separate Ways z lenosti“

Separate Ways je strategické rozhodnutí, ne výmluva, jak se vyhnout práci. Když tým prohlásí „my to nebudeme integrovat, je to příliš složité“ *bez* vyčíslení nákladů a hodnoty, nejde o Separate Ways, ale o skrytý technický dluh. Skutečný Separate Ways má zdokumentovanou alternativu (jak se problém vyřešil bez integrace) i okrajový případ (co se stane, když se to rozpadne).

:::callout{type="note"}
**Separate Ways nevylučuje pozdější integraci.** Když se ukáže, že duplicita stojí víc než integrace, je čas Separate Ways zrušit a postavit [Customer/Supplier](#customer-supplier). Typicky se to stane, když naroste objem dat, nebo když compliance audit přijde s otázkou „proč máte dva seznamy zákazníků?“. Strategická rozhodnutí platí v daném kontextu, ne navždy.
:::

## 03.11 Praktický postup – jak nakreslit Context Map za 90 minut {#postup}

Context Map nepíše jeden architekt o samotě. Je to **týmové cvičení** s lidmi, kteří znají všechny BC v systému. Doporučená velikost skupiny: 3–8 lidí. Nástroj: tabule, sticky notes, fixy. Digitální nástroje (Miro, FigJam) jsou v pořádku, u fyzické tabule ale vyjde najevo víc napětí mezi týmy než online.

### Pět kroků workshopu

1. **(0–15 min) Vyjmenovat všechny Bounded Contexts.** Sticky note pro každý BC, jméno + 1 věta popisu („Catalog: produktové info“, „Pricing: cena včetně slev“). Víc než 12 BC v jednom produktu je varovný signál: možná je modelujete příliš jemně. Celá firma s desítkami týmů jich má přirozeně víc, mapa se pak kreslí po produktech.

2. **(15–45 min) Pro každou dvojici BC, která spolu interaguje, nakreslit šipku.** Šipka = směr toku dat / kauzality. Pojmenovat vztah (Partnership, Shared Kernel, Customer/Supplier, Separate Ways) a k němu role na obou koncích (OHS, PL nahoře; Conformist, ACL dole). Pokud se tým neshodne („je to Customer/Supplier, nebo Conformist?“), je vztah *nedefinovaný* a stojí za eskalaci. Označit žlutým fixem.

3. **(45–60 min) Označit upstream (U) a downstream (D).** Na každé šipce napsat U na straně, která rozhoduje, a D na straně, která se přizpůsobuje. Pokud nikdo neví, kdo je U a kdo D, vztah *není pojmenovaný*. Eskalace.

4. **(60–80 min) Identifikovat „nebezpečné“ vztahy.** Conformist k upstreamu, který se rychle mění; Big Ball of Mud (vícenásobné nepojmenované vztahy mezi stejnými BC); Shared Kernel, který přerůstá; Partnership, který už nemá doménový důvod. Pro každý nebezpečný vztah vytvořit konkrétní úkol (Jira ticket / návrh ADR).

5. **(80–90 min) Zachytit výsledek.** Vyfotit tabuli, vložit do `docs/context-map.png` v repu, doprovázet Markdown souborem `docs/context-map.md` s textovým popisem každého vztahu (kdo vlastní, kontrakt, frekvence změn, eskalační kontakt). Vlastník mapy: architekt nebo tech lead.

### Co dát do textového popisu vztahu

:::code{language="plaintext" filename="docs/context-map.md (fragment)"}
## Catalog -> Ordering (Customer/Supplier + OHS + PL)

- **Upstream tým**: @catalog-team
- **Downstream tým**: @ordering-team
- **Kanál**: AMQP topic `catalog.events`
- **Schema**: https://schemas.example.com/catalog/product-v2.json
- **Frekvence změn**: ~1× kvartál (minor), 1× rok (major)
- **Eskalační kontakt**: @lead-architect
- **SLA**: 99,9 % zpráv doručeno do 5 s; nečitelná zpráva jde bez opakování do failure transportu (`max_retries: 0`)
- **Onboarding**: docs/onboarding/consume-catalog-events.md
:::

### Verzování Context Mapy

Context Map je **živý dokument**:

- Datum poslední aktualizace v patičce je povinné.
- Markdown i SVG/PNG leží v gitu a verzují se s kódem.
- Revize následuje po každé větší architektonické změně (nový BC, zánik BC, změna typu vztahu).
- Plánovaná revize 1× za 6 měsíců proběhne, i když se nic „nestalo“. Často se ukáže, že se stalo, jen to nikdo nezdokumentoval.

Mapu lze držet i jako zdrojový kód. [Context Mapper](https://contextmapper.org/docs/context-map/) k tomu má DSL, které odděluje typ vztahu od role na jeho konci a diagram generuje při CI. Zápis `VoyagePlanning [D,ACL] <- [U,OHS,PL] Location` říká totéž co dvě tabulky v sekci 03.02, ale dá se revidovat v pull requestu.

Jedna velká mapa celého systému stárne nejrychleji. Komunitní praxe DDD Crew doporučuje opak: víc menších map, každou ke konkrétní otázce („jak se dostaneme z Conformistu vůči billingu?“), a u každé mapy vysvětlit použité vzory lidem, kteří o nich rozhodují [[8]](https://github.com/ddd-crew/context-mapping).

:::callout{type="warn"}
**Context Map zastarává.** Přepište ji při každé větší architektonické změně, s datem a verzí v patičce. Rok stará mapa je horší než žádná, protože uvádí v omyl. Kdo nemá čas mapu pravidelně udržovat, ať si ponechá aspoň textovou složku (`docs/context-map.md`), která zastarává pomaleji.
:::

## 03.12 Anti-vzor: Big Ball of Mud {#big-ball-of-mud}

**Big Ball of Mud** popsali Brian Foote a Joseph Yoder v roce 1997 v eseji *Big Ball of Mud* [[9]](http://www.laputan.org/mud/): „*A Big Ball of Mud is haphazardly structured, sprawling, sloppy, duct-tape and bailing wire, spaghetti code jungle.*“ V jazyce Context Mappingu je to systém, kde každý BC „nějak“ mluví s každým a sdílí s ním databázové tabulky, entity i ad-hoc service vrstvy. Context Map nikdo nenakreslí, protože vztahy nejsou pojmenované.

### Symptomy

- **Sdílená databáze** mezi více BC, kde každý BC čte (a často píše) tabulky druhých.
- **Cyklické závislosti** mezi BC – A volá B volá C volá A.
- **Doctrine entity sdílené** mezi BC – jedinou třídu `Order` používají Catalog, Pricing i Billing, každý s jinými očekáváními.
- **Service třídy s 50+ veřejnými metodami**, které „obstarají všechno“.
- **Žádný dohodnutý integrační kontrakt** – komunikace přes přímé dotazy do DB, sdílené Redis klíče, file system.
- **Nikdo neumí říct, „kde končí jeden BC a začíná druhý“.**

### Proč k tomu dochází

Foote a Yoder upozorňují, že Big Ball of Mud je v praxi nejrozšířenější architektura. Nikdo ji nevolí; vzniká sama, když:

- Tým je pod tlakem dodat funkčnost rychle a nemá čas přemýšlet o hranicích.
- Noví inženýři kopírují existující vzory, které jsou samy o sobě špatné.
- Architekt(i) chybí nebo jsou ignorováni.
- Refaktoring je politicky obtížný (přidává riziko ke krátkodobému dodání).

### Cesta ven

Evansova rada v *DDD Reference* (2015) zní překvapivě pasivně: obtáhnout kolem celého nepořádku hranici a prohlásit ji za big ball of mud. Uvnitř se nepokoušet o sofistikované modelování a hlídat sklon takových systémů rozlévat se do sousedních kontextů. Je to obranné opatření, ne rezignace. Nepojmenovaný nepořádek roste dál; pojmenovaný má aspoň hranici, za kterou se čistý model brání.

Zevnitř ven nejčastěji funguje **Strangler Fig**: postupně vyčleňovat čisté BC, každý obklopit ACL a přesouvat funkčnost ze staré spaghetti vrstvy do nového modelu. Detail viz [Migrace z CRUD na DDD](/migrace-z-crud).

Přepis od nuly přitom není tabu. Foote a Yoder mají mezi svými sedmi vzory i *Reconstruction*: zahodit systém a postavit ho znovu je u původních autorů přijatelná volba, ne selhání [[9]](http://www.laputan.org/mud/). Mezi postupným škrcením a rekonstrukcí se rozhoduje podle rozpočtu a rizika, ne podle víry.

Konkrétní projevy anti-vzorů v PHP a Symfony 8 a strategie jejich nápravy rozebírá kapitola [Anti-vzory a typické chyby](/anti-vzory).

:::callout{type="warn"}
**Big Ball of Mud vzniká tam, kde chybí Context Mapping.** Prvním krokem refaktoringu BBoM *není* psaní kódu, ale čistě deskriptivní Context Map současného stavu. Teprve s ní se dá plánovat cesta ven.
:::

## 03.13 Shrnutí {#summary}

Context Map je vizuální a textová dokumentace všech Bounded Contextů v systému a vazeb
mezi nimi. Zachycuje především organizační a politickou realitu – kdo na koho čeká,
kdo komu diktuje formát, kdo s kým vůbec mluví.

Osm vzorů z této kapitoly neleží v jednom seznamu, ale ve dvou rovinách. Vztah dvou kontextů popisují Partnership, Shared Kernel,
Customer/Supplier a Separate Ways; roli jednoho konce toho vztahu pak Open Host Service
a Published Language nahoře, Conformist a Anti-Corruption Layer dole. Vybírá se tedy
vztah a k němu role na obou koncích.

Z rolí si nejvíc pozornosti zaslouží ACL. Vyžádá si ho skoro každá netriviální
integrace s legacy nebo externím systémem a nese tři odpovědnosti: schema mapping,
concept translation a vlastní anti-corruption. Na upstream straně stojí dvojice OHS a Published
Language, kde OHS je kanál a PL formát. Bez politiky verzování ale z publikovaného kontraktu
zbude jen deklarace.

Když mapa nejde nakreslit, systém je Big Ball of Mud. Cesta ven z něj nezačíná v kódu,
ale deskriptivní mapou toho, jak systém vypadá dnes.

Jako discovery workshop pro kreslení mapy slouží [Event Storming](/event-storming): v jediném sezení odhalí hranice BC i vztahy mezi nimi. Propojení s organizačním designem popisuje kapitola [Team Topologies](/team-topologies). Podle Conway's Law architektura kopíruje komunikační strukturu organizace, takže Context Map a rozdělení týmů musí odpovídat jedno druhému. Kde neodpovídají, přizpůsobí se dříve nebo později architektura týmům.

:::faq{}
- question: Jak často aktualizovat Context Map?
  answer: 'Při každé větší architektonické změně (nový BC, zánik BC, změna typu vztahu) okamžitě, a k tomu plánovaná revize minimálně 1× za 6 měsíců. Pokud nemáte čas vizuální složku udržovat aktuální, ponechte si alespoň textový popis (<code>docs/context-map.md</code>), který zastará pomaleji než obrázek. Datum poslední aktualizace v patičce je povinné. Detail v <a href="#postup">sekci 03.11 Praktický postup</a>.'
- question: Můžu mít více než 1 typ vztahu mezi 2 BC?
  answer: 'Ano, je to běžné a často nutné. Customer/Supplier popisuje organizační vztah (kdo rozhoduje, kdo prosí), Open Host Service popisuje technický kanál a Published Language popisuje formát. Tyto tři se typicky kombinují do jednoho komplexního vztahu. Anti-Corruption Layer je role downstream strany, která se před upstream modelem chrání překladem. V téže pozici je alternativou ke Conformistu, který cizí model přijímá bez překladu. Při kreslení mapy stačí na šipku napsat všechny relevantní stereotypy: <code>&lt;&lt;Customer/Supplier&gt;&gt; &lt;&lt;OHS&gt;&gt; &lt;&lt;PL&gt;&gt;</code>.'
- question: ACL vs. Adapter – jaký je rozdíl?
  answer: 'Adapter (z Hexagonal Architecture / GoF) je technický vzor: třída, která implementuje port a překládá volání na konkrétní knihovnu (Doctrine, HTTP klient, Redis). ACL je strategický vzor: vrstva, která chrání váš doménový model před modelem cizího Bounded Contextu. <em>ACL se typicky staví z Adapterů</em>, ale ne každý Adapter je ACL. Má navíc tři specifické odpovědnosti, které „obyčejný“ Adapter nemá: schema mapping, concept translation a anti-corruption (filtraci). Detail v <a href="#acl">sekci 03.07</a>.'
- question: Co dělat, když si všimnu Conformist vztahu, který tam neměl být?
  answer: 'Tři kroky. (1) Ověřte, že je to opravdu nechtěný Conformist, protože někdy jde o vědomé strategické rozhodnutí, které tým zapomněl zdokumentovat. (2) Pokud je nechtěný, vyčíslete cenu jeho opravy: kolik doménových pojmů upstreamu prosáklo do downstream modelu, kolik testů by bylo třeba přepsat, jak často upstream dělá breaking changes. (3) Otevřete ADR (Architecture Decision Record) s návrhem migrace na ACL, typicky inkrementální, jeden translátor za sprint. Dokud není ADR schválené, držte si Conformist jako známý technický dluh v backlogu, ne jako překvapení v produkci.'
- question: Je Context Map součást Architecture Decision Record (ADR)?
  answer: 'Context Map sama o sobě není ADR, ale <em>průběžně udržovaný stav</em>; ADR popisuje konkrétní rozhodnutí v čase. <strong>Každá změna Context Mapy by ale měla mít ADR</strong>: „Změnili jsme vztah Catalog ↔ Pricing z Partnership na Customer/Supplier, protože…“. ADR pak slouží jako historie změn Context Mapy a dává budoucím inženýrům kontext, proč je mapa taková, jaká je. V repu typicky drží mapa <code>docs/context-map.md</code>, ADR <code>docs/adr/0023-rozdeleni-catalog-pricing.md</code>.'
- question: Jak Context Map kreslit v textu, ne nástrojem?
  answer: 'Pro malé systémy (do 5 BC) stačí textová Context Map v Markdownu. Formát: pro každý vztah jeden odstavec s polotučnou hlavičkou ve tvaru <code>**Catalog -&gt; Ordering**</code>, šipka určuje směr (upstream → downstream), v textu typ vztahu (Customer/Supplier + OHS + PL), kontrakt, kontakt. Výhody: žádný nástroj, git review beze změny pipeline, full-text search. Nevýhody: chybí vizuální „aha“ efekt. Doporučení: textová verze <em>vždy</em>, vizuální verze (PlantUML, Mermaid, Excalidraw) navíc pro systémy s 5+ BC. PlantUML zdrojový kód lze držet vedle Markdownu a renderovat při CI.'
:::

## 03.14 Další četba {#further-reading}

- Eric Evans, *Domain-Driven Design: Tackling Complexity in the Heart of Software*, kap. 14 „Maintaining Model Integrity“ (Addison-Wesley, 2003) [[1]](https://www.domainlanguage.com/ddd/).
- Eric Evans, *Domain-Driven Design Reference: Definitions and Pattern Summaries* (2015) – stručné definice všech vzorů včetně Partnership a Big Ball of Mud; volně dostupná na [domainlanguage.com](https://www.domainlanguage.com/ddd/reference/).
- Vaughn Vernon, *Implementing Domain-Driven Design*, kap. 3 „Context Maps“ (Addison-Wesley, 2013) [[2]](https://kalele.io/books/).
- Brian Foote & Joseph Yoder, *Big Ball of Mud*, PLoP 1997 [[9]](http://www.laputan.org/mud/).
- Martin Fowler, *Bounded Context* (bliki) [[3]](https://martinfowler.com/bliki/BoundedContext.html).
- Vaughn Vernon, *Domain-Driven Design Distilled* (Addison-Wesley, 2016) – zkrácená přístupnější verze pro úvod do strategického designu.
- DDD Crew, *Context Mapping* shareable resources [[8]](https://github.com/ddd-crew/context-mapping) – komunitní vizuální notace pro Context Mapping.
- Microsoft Azure Architecture Center, *Anti-Corruption Layer pattern* [[5]](https://learn.microsoft.com/azure/architecture/patterns/anti-corruption-layer) – náklady vrstvy a situace, kdy ji nestavět.
- IETF, RFC 9745 *The Deprecation HTTP Response Header Field* (2025) [[6]](https://www.rfc-editor.org/rfc/rfc9745.html) a RFC 8594 *The Sunset HTTP Header Field* (2019) [[7]](https://www.rfc-editor.org/rfc/rfc8594.html).
- Vlad Khononov, *Learning Domain-Driven Design* (O'Reilly, 2021), kap. 4 „Integrating Bounded Contexts“ – novější pohled na volbu vzoru podle poměru nákladů na duplicitu a na koordinaci.
- Ian Robinson, *Consumer-Driven Contracts: A Service Evolution Pattern* [[4]](https://martinfowler.com/articles/consumerDrivenContracts.html) – technická podoba Customer/Supplier vztahu.
- [Context Mapper](https://contextmapper.org/docs/context-map/) – DSL a generátor map, který odděluje typ vztahu od role a mapu drží v gitu.
- DDD Crew, [*DDD Starter Modelling Process*](https://ddd-crew.github.io/ddd-starter-modelling-process/) – zasazení Context Mappingu mezi ostatní strategické artefakty.
