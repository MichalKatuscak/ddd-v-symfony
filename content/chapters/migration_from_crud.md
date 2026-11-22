---
route: migration_from_crud
path: /migrace-z-crud
title: Migrace z CRUD architektury na DDD
page_title: "Migrace z CRUD architektury na DDD v Symfony | DDD Symfony"
meta_description: "Postupná migrace z CRUD na DDD v Symfony 8: Strangler Fig Pattern, extrakce doménové vrstvy, zavedení repozitářů a CQRS bez velké revoluce."
meta_keywords: "migrace CRUD DDD, Strangler Fig Pattern, refaktorizace na DDD, extrakce doménové vrstvy, value objects, repozitáře DDD, CQRS migrace, charakterizační testy, Symfony DDD migrace"
og_type: article
published: "2025-04-24"
modified: "2026-11-22"
breadcrumb_name: Migrace z CRUD
schema_type: TechArticle
schema_headline: "Migrace z CRUD architektury na DDD v Symfony"
chapter_number: "18"
category: Praxe
deck: "Přechod z CRUD aplikace na DDD v Symfony bez přepisování od nuly: Strangler Fig Pattern, vytažení doménové vrstvy, zavedení repozitářů a postupné CQRS. S příklady v PHP."
reading_time: 34
difficulty: 3
github_examples: Chapter09_Migration
---

## 18.01 Kdy a proč migrovat z CRUD na DDD {#kdy-migrovat}

CRUD architektura (Create, Read, Update, Delete) je výchozí volba pro většinu aplikací a dlouho stačí.
U správy dat bez komplexní logiky, jako jsou kontakty, katalogy produktů nebo administrace,
by vrstvy DDD byly jen zátěží navíc. Problém nastane, když aplikace zesložití a doménová
logika se začne usazovat na nevhodných místech.

:::callout{type="note"}
### Příznaky, že CRUD architektura nestačí {#priznaky-heading}

- **God Services (Boží služby)** – Třídy jako `UserService` nebo `OrderService` mají stovky řádků a soustřeďují celou doménovou logiku. Každá nová funkce vede do stejné třídy a riziko regresí roste.
- **Fat Controllers (Tlusté kontrolery)** – Kontrolery přestaly být tenkou HTTP vrstvou a samy implementují doménová pravidla: validaci, výpočty, přechody stavů. Kontroler má delegovat na doménový model, nikoli ho suplovat.
- **Doménová logika v repozitářích** – Doctrine repozitáře obsahují komplexní podmínky, které vyjadřují doménová pravidla (např. „objednávky, které je možné zrušit“). Taková logika patří do doménového modelu, ne do databázové vrstvy.
- **Překrývání zodpovědností** – Není jasné, zda konkrétní pravidlo patří do kontroleru, služby, nebo repozitáře. Tým nemá sdílené chápání, kde co hledat.
- **Nízká testovatelnost** – Doménová logika je srostlá s HTTP vrstvou nebo databází. Unit test doménového pravidla vyžaduje rozsáhlé mockování.
- Vývojáři a doménoví experti používají jiný slovník: **komunikační propast**. Kód neodráží doménový jazyk; pojmy jako „aktivace účtu“ nebo „storno objednávky“ nejsou viditelné v názvech tříd a metod.
:::

### Kdy DDD přináší hodnotu a kdy je CRUD dostačující

Rozhodnutí o migraci stojí na analýze komplexity domény, ne na trendech.
Martin Fowler v knize *Patterns of Enterprise Application Architecture* označuje
Transaction Script za přirozenou volbu pro aplikace s malým množstvím logiky. Se složitějšími
pravidly se podle něj takový kód udržuje čím dál hůř a výhodu získává Domain Model
[[1]](https://www.informit.com/articles/article.aspx?p=1398617).

:::callout{type="note"}
### Kdy DDD přináší hodnotu {#kdy-ddd-heading}

- Doména obsahuje komplexní pravidla, která se často mění.
- Existují přechody stavů entit (objednávka: vytvořena → potvrzena → odeslána → doručena).
- Tým komunikuje s doménovými experty a potřebuje sdílený jazyk.
- Aplikace se rozvíjí dlouhodobě a musí zůstat udržovatelná v horizontu let.
- Existuje více Bounded Contexts s odlišnými pohledy na stejné entity.

### Kdy zůstat u CRUD

- Aplikace zůstává CRUD nad databázovými tabulkami bez doménové logiky.
- Doménová pravidla jsou triviální a stabilní.
- Tým je malý a na migraci nemá čas.
- Aplikace je krátkodobá nebo se bude v blízké budoucnosti kompletně přepisovat.
:::

### Ekonomika migrace: co stojí a kdy se vrátí

Migrace z CRUD na DDD trvá podle velikosti kódové základny měsíce až roky a zákazníkovi
sama o sobě nic nepřinese. Užitek přijde, až tým začne přidávat funkce s menším rizikem regresí.

Inkrementální migrace středně velké CRUD aplikace (50–100 tabulek, 3–5 let vývoje) zabere
zpravidla 12 až 24 měsíců. To číslo je zkušenostní řádový odhad, ne měření. Počítá s tím,
že migrace běží souběžně s vývojem nových funkcí a nemá vlastní tým na plný úvazek.
Dobu prodlužuje špatná testovatelnost stávajícího kódu, slabá znalost domény v týmu
a nedostupnost doménových expertů.

Rozhodovací kritérium přitom není technické. Investice se vrátí, jen když přínos za
zbývající životnost systému převýší cenu migrace s rezervou. Nákladový model i situace, kdy
se investice nikdy nevrátí, rozebírá sekce
[Migration cost paradox](/kdy-nepouzivat-ddd#migration-paradox-heading).
Management přijme migraci snáz jako průběžnou práci vedle nových funkcí než jako izolovaný
refaktoringový projekt.

### Kdy migraci nezačínat a kdy je přepis levnější {#kdy-nezacinat}

Tři situace mluví proti migraci vůbec:

- Systému zbývá kratší životnost než samotná migrace. Aplikace, která má za dva roky skončit,
  investici nesplatí.
- Doména se ruší nebo přechází na koupené řešení. Modelovat pravidla, která za rok zaniknou,
  je práce do koše.
- V dosahu týmu není nikdo, kdo doméně rozumí. Bez doménového experta vznikne přejmenovaný
  CRUD, ne doménový model. Tuto past popisuje kapitola
  [Kdy DDD nepoužívat](/kdy-nepouzivat-ddd#pseudo-ddd-cargo-cult-heading).

Přepis od nuly naopak vyjde levněji tam, kde je systém menší než
náklad na zavedení švů a charakterizačních testů, nebo kde ještě nejsou produkční uživatelé
a data. Martin Fowler pro to má jméno Sacrificial Architecture
[[6]](https://martinfowler.com/bliki/SacrificialArchitecture.html): architektura navržená
s tím, že se za pár let zahodí, je rozumná volba. Patří k ní ale podmínka: o zahození
rozhoduje tým, který systém napsal – ne nový tým, který přijde zvenčí a starý kód chce
přepsat, protože se mu nelíbí.

## 18.02 Strangler Fig Pattern – vzor postupné náhrady {#strangler-fig}

Strangler Fig Pattern (vzor fíkovníku škrtiče) pojmenoval Martin Fowler
[[2]](https://martinfowler.com/bliki/StranglerFigApplication.html).
Vzor nahrazuje starý systém po částech, bez „big bang“ přepisu. Název pochází
od tropického fíkovníku, který roste kolem hostitelského stromu a postupně ho zardousí.

Původní zápis vyšel 29. června 2004 pod názvem *Strangler Application*. Dne 29. dubna 2019
Fowler vzor přejmenoval na *Strangler Fig Application*: zkrácené „strangler“ se odtrhlo od
botanické metafory a začalo vyznívat násilně. Starší název se v článcích i v názvech
knihoven drží dodnes.

:::diagram{fig="18.2-A" title="Strangler Fig: čtyři fáze migrace CRUD → DDD" src="images/diagrams/19_migration_from_crud/strangler_fig.svg"}
:::

:::callout{type="note"}
### Princip fungování {#strangler-princip-heading}

1. **Nová funkcionalita** vzniká vždy v DDD stylu: nové Bounded Contexts, doménové objekty, repozitáře.
2. **Stará funkcionalita** zůstává v CRUD podobě a nahrazuje se postupně při refaktoringu nebo při úpravách stávajících funkcí.
3. **Koexistence** – obě části systému fungují paralelně a propojuje je Anti-Corruption Layer. Sdílená databáze je jen přechodný stav, dokud nový kontext nemá vlastní data (viz [Datová migrace při Strangler Fig](#datova-migrace-strangler-heading)).
4. **Postupná eliminace** – s každou iterací se CRUD část zmenšuje a DDD část roste, dokud starý kód nevymizí.
:::

:::callout{type="pattern"}
### Příklad: Koexistence CRUD a DDD ve struktuře projektu {#strangler-struktura-heading}

:::code{language="bash" filename="snippet.sh"}
src/
├── Controller/                    # Stará CRUD vrstva (postupně se zmenšuje)
│   ├── UserController.php         # Původní CRUD kontroler
│   └── OrderController.php        # Původní CRUD kontroler
│
├── Service/                       # Stará service vrstva (God Services)
│   ├── UserService.php            # Bude nahrazena DDD vrstvou
│   └── OrderService.php           # Bude nahrazena DDD vrstvou
│
├── Entity/                        # Doctrine entity (sdílené nebo duplikované)
│   ├── User.php
│   └── Order.php
│
└── UserManagement/                # Nová DDD vrstva (postupně roste)
    ├── Domain/
    │   ├── Model/
    │   │   ├── User.php           # Doménová entita (ne Doctrine entita)
    │   │   └── Email.php          # Value Object
    │   ├── Repository/
    │   │   └── UserRepository.php # Doménové rozhraní
    │   └── Event/
    │       └── UserRegistered.php # Domain Event
    ├── Registration/              # Feature: registrace uživatelů
    │   └── Command/
    │       ├── RegisterUser.php
    │       └── RegisterUserHandler.php
    ├── Profile/                   # Feature: profil uživatele
    │   └── Query/
    │       ├── GetUserProfile.php
    │       └── GetUserProfileHandler.php
    └── Infrastructure/
        └── Repository/
            └── DoctrineUserRepository.php  # Implementace repozitáře
:::
:::

### Výhody oproti přepisu najednou (big bang rewrite)

Přepsat celý systém najednou („big bang rewrite“) patří k největším rizikům
softwarového vývoje. Joel Spolsky v článku „Things You Should Never Do“
[[3]](https://www.joelonsoftware.com/2000/04/06/things-you-should-never-do-part-i/)
popisuje, proč firmy ztratily konkurenční výhodu tím, že kompletně přepsaly fungující systémy.
Strangler Fig Pattern oproti tomu:

- Zákazník dostává nové funkce i během migrace.
- Snižuje riziko: systém nikdy není kompletně „rozbitý“.
- Dovoluje návrat: když nová implementace selže, stará dál funguje.
- Tým se učí DDD postupně, na reálném produkčním kódu.
- Refaktoring lze zastavit kdykoli, systém zůstává v konzistentním, funkčním stavu.

### Co vzor neřeší

Původní zápis byl krátká úvaha nad metaforou. V roce 2024 ho Fowler přepsal a převzal
od Iana Cartwrighta, Roba Horna a Jamese Lewise čtyři aktivity: ujasnit cílové výsledky,
rozdělit problém na menší části, dodávat je postupně a měnit organizaci. Pořadí podle
Fowlera neznamená posloupnost. Změna organizace prostupuje všemi ostatními aktivitami:
bez ní skončí nový systém stejně křehký jako ten nahrazený, jen na novější technologii
[[2]](https://martinfowler.com/bliki/StranglerFigApplication.html).

Vzor komplexitu neodstraňuje, rozprostírá ji v čase. Platí se za to přechodovou
architekturou: routovací vrstvou, dvojím zápisem, překladovými adaptéry. Ian Cartwright,
Rob Horn a James Lewis pro ni mají vlastní jméno: Transitional Architecture
[[7]](https://martinfowler.com/articles/patterns-legacy-displacement/transitional-architecture.html).
Připojují varování: část práce se nakonec zahodí. Kdo přechodovou vrstvu nezahodí,
zdědí ji jako trvalou součást systému.

### Datová migrace při Strangler Fig {#datova-migrace-strangler-heading}

Kód se dá nahrazovat po částech, data ne – tabulka má v každém okamžiku jeden tvar.
Strangler Fig proto potřebuje plán, jak data převést do nového modelu bez výpadku
a s možností návratu. Osvědčený postup má čtyři fáze.

**1. Dual-write s porovnáním.** Aplikace začne zapisovat do starého i nového modelu současně.
Primární zůstává starý zápis; nový běží navíc a jeho chyba se izoluje (např. savepointem), aby nestrhla celou transakci.
Asynchronní job oba zdroje porovnává a rozdíly loguje. Každý nalezený rozdíl znamená chybu
v mapování; opravit se musí ještě před přepnutím.

Pozor na termín. „Dual-write“ zde znamená zápis do dvou datových modelů v jedné databázové
transakci, tedy operaci, která buď proběhne celá, nebo vůbec. Kapitola
[Outbox Pattern](/outbox-pattern) používá tentýž pojem pro zápis do databáze a do brokeru
bez společné transakce – tedy pro problém, který outbox řeší.

Dual-write z aplikace předpokládá, že do zápisové cesty starého systému lze zasáhnout.
U kódu, kterému nikdo nerozumí, nebo u zápisů obcházejících ORM to neplatí. Náhradou je
Event Interception [[8]](https://martinfowler.com/bliki/EventInterception.html): změny
zachytává vrstva pod aplikací (databázový trigger nebo CDC nástroj typu Debezium) a nový
model je konzumuje. Volba se řídí jedním kritériem. Existuje-li v kódu jedno místo, kudy
teče každý zápis, stačí dual-write. Pokud takové místo není, zbývá vrstva pod aplikací.

**2. Backfill.** Teprve po zapnutí dual-write naplní jednorázový skript nové tabulky historickými
daty. Obrácené pořadí je vadné. UPDATE legacy řádku, který backfill už zpracoval, by se před
zapnutím dual-write ztratil, protože checkpoint `WHERE id > checkpoint` ho podruhé nenačte. Skript musí
být idempotentní: opakované spuštění nesmí vytvořit duplicity ani přepsat novější záznam, který
mezitím zapsal dual-write. Běží po dávkách podle `id` nebo `updated_at`, při konfliktu vyhrává
novější záznam, a ukládá si checkpoint posledního zpracovaného řádku, takže po pádu naváže tam,
kde skončil.

:::callout{type="pattern"}
### Příklad: Idempotentní backfill po dávkách (pseudokód)

:::code{language="php" filename="src/UserManagement/Infrastructure/Migration/BackfillUsersCommand.php"}
// Dual-write už běží – skript jen doplňuje historická data.
$lastId = $checkpoint->load() ?? 0;

do {
    $rows = $legacyDb->fetchAllAssociative(
        'SELECT * FROM users WHERE id > ? ORDER BY id LIMIT 500',
        [$lastId]
    );

    foreach ($rows as $row) {
        // UPSERT: existující záznam se aktualizuje, nikdy neduplikuje;
        // novější zápis z dual-write má přednost (porovnání updated_at)
        $newWriteModel->upsertFromLegacyIfOlder($row);
        $lastId = $row['id'];
    }

    $checkpoint->save($lastId); // po pádu skript naváže zde
} while (count($rows) === 500);
:::
:::

**3. Shadow reads.** Čte se z obou zdrojů: odpověď uživateli sestavuje starý model,
výsledek nového se jen porovná a neshoda zvedne alert. Teprve nulová míra rozdílů
po dnech až týdnech provozu dává jistotu, že nový model je úplný a správný.

**4. Cutover.** Přepnutí na nový model řídí feature flag, ne deploy. Provoz se převádí
postupně: 1 %, 10 %, 50 %, vše. Metriky z fáze shadow reads přitom zůstávají zapnuté.
Rollback znamená přepnout flag zpět; starý model je díky dual-write stále aktuální.
To platí jen tehdy, když po přepnutí primáru dual-write pokračuje v obráceném směru,
tedy když nový model zapisuje zpět do starého. Starý zápis se vypíná jako úplně poslední krok,
po několika týdnech klidného provozu. Symfony pro feature flagy vlastní komponentu nemá;
v PHP se používají knihovny třetích stran, typicky bundle `flagception/flagception-bundle`
nebo klient `unleash/client`.

**Schéma se mění stejným způsobem.** Sloupec ani tabulka se nepřejmenovává jedním
`ALTER TABLE`. Pramod Sadalage a Martin Fowler pro to popisují přechodnou fázi
[[9]](https://martinfowler.com/articles/evodb.html). Nová struktura vznikne vedle staré,
po dobu migrace se plní obě a původní název zůstane dostupný jako pohled (view)
nebo přes trigger. Závislé systémy tak migrují vlastním tempem a `DROP` přijde až na konci.
V Symfony tuto posloupnost nese `DoctrineMigrationsBundle`: každá fáze je vlastní
verzovaná migrace, ne ruční zásah do produkční databáze.

## 18.03 Anti-Corruption Layer mezi legacy a novým modelem {#acl-legacy}

Slabým místem koexistence dvou architektur jsou data. Nový model si sáhne pro
uživatele do legacy tabulky, převezme její sloupce jeden ku jedné a za měsíc vypadá stejně
jako to, co měl nahradit. Anti-Corruption Layer je vrstva, která tomu brání: překládá cizí
model na doménový a zpět, a nic jiného nedělá. Plný výklad vzoru včetně jeho místa na Context
Mapě je v kapitole [Bounded Context a Context Mapping](/context-mapping#acl), zde jde o jeho migrační podobu.

Cartwright, Horn a Lewis popisují tutéž věc pod jménem Legacy Mimic
[[10]](https://martinfowler.com/articles/patterns-legacy-displacement/legacy-mimic.html):
nový systém mluví se starým tak, aby starý o změně nevěděl. Rozdíl je v úhlu pohledu.
Legacy Mimic chrání starý systém před novým, ACL chrání nový model před tvarem toho starého.
Při migraci z CRUD potřebujete obojí, obvykle ve stejné třídě.

Tři pravidla drží ACL na uzdě:

1. Vrstva patří do infrastruktury nového Bounded Contextu, nikdy do jeho domény. Doménový
   kód o existenci legacy tabulky neví.
2. Překlad je explicitní kontrakt. Co legacy model neumí vyjádřit, se doplní výchozí
   hodnotou nebo hlasitě selže. Doménový model se kvůli tomu neohýbá.
3. ACL má datum expirace. Až legacy zápisy skončí, vrstva se maže.

:::callout{type="pattern"}
### Příklad: Translator z legacy řádku na doménový agregát {#acl-translator-heading}

:::code{language="php" filename="src/UserManagement/Infrastructure/Legacy/LegacyUserTranslator.php"}
<?php

declare(strict_types=1);

// ACL žije v infrastruktuře nového Bounded Contextu.
// Doménová vrstva o legacy tabulce ani o této třídě neví.
namespace App\UserManagement\Infrastructure\Legacy;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use App\UserManagement\Domain\ValueObject\UserStatus;
use App\UserManagement\Domain\ValueObject\VerificationToken;
use App\UserManagement\Infrastructure\Legacy\Exception\UnmappableLegacyStatusException;

final class LegacyUserTranslator
{
    /**
     * @param array<string, mixed> $row řádek z legacy tabulky `users`
     */
    public function toDomain(array $row): User
    {
        // Legacy sloupec zná hodnoty, které doména nemá.
        // Mapování je vyjmenované: neznámý stav je chyba, ne tichý default.
        $status = match ($row['status']) {
            'pending_verification' => UserStatus::PendingVerification,
            'active'               => UserStatus::Active,
            'banned', 'deleted'    => UserStatus::Blocked,
            // Inactive legacy nezná, ten stav vzniká až v novém modelu.
            default => throw new UnmappableLegacyStatusException((string) $row['status']),
        };

        // Rekonstituce, ne registrace: žádná doménová událost nevzniká.
        // Čas registrace a token se přebírají z legacy řádku; kdyby si je
        // agregát přidělil sám, migrovaní uživatelé by přišli o historii
        // i o platný aktivační odkaz.
        return User::reconstitute(
            UserId::fromString((string) $row['uuid']),
            new UserName((string) $row['name']),
            new Email((string) $row['email']),
            HashedPassword::fromHash((string) $row['password']),
            $status,
            new \DateTimeImmutable((string) $row['created_at']),
            $row['verification_token'] !== null
                ? VerificationToken::fromString((string) $row['verification_token'])
                : null,
        );
    }
}
:::

Translator je jediné místo v novém kontextu, které zná názvy legacy sloupců. Repozitář
nového modelu ho volá při čtení, dual-write přes něj v opačném směru zapisuje. Až se starý
zápis vypne, zmizí obojí a doménový kód se nezmění ani o řádek.
:::

Hranici je rozumné hlídat i staticky: pravidlo, které zakáže jmennému prostoru
`App\<BC>\Domain\*` odkazovat na `App\<BC>\Infrastructure\Legacy\*`, odhalí prosáknutí
dřív než code review. Postup popisuje sekce
[Architektonické testy](/testovani-ddd#architektonicke-testy) kapitoly Testování DDD.

## 18.04 Techniky bezpečné postupné změny {#bezpecne-zmeny}

Strangler Fig říká, co dělat v měřítku systému. K jednomu konkrétnímu refaktoringu ale
mlčí: jak vyměnit implementaci třídy, kterou volá čtyřicet míst, a přitom nasazovat každý
den. K tomu slouží tři pojmenované techniky.

### Branch by Abstraction

Fowler ji popsal v roce 2014 [[11]](https://martinfowler.com/bliki/BranchByAbstraction.html);
termín zavedl Paul Hammant a autorství připisuje Stacy Curlovi. Postup má pět kroků:

1. Nad rozhraním mezi volajícím a starou implementací vytvořte abstrakci, v PHP zpravidla
   interface.
2. Převeďte na ni všechny volající. Chování se nemění, systém zůstává nasaditelný.
3. Za stejnou abstrakcí postavte novou implementaci (doménový repozitář místo přímého
   `EntityManager`).
4. Přepínejte volající po částech, přes feature flag nebo alias v `services.yaml`.
5. Starou implementaci smažte.

Ve verzovacím systému přitom žádná větev nevznikne. Obě implementace žijí v hlavní větvi
vedle sebe a rozdíl mezi nimi drží abstrakce, ne merge.

### Parallel Change: expand – migrate – contract

Zápis na Fowlerově webu je od Danila Sata
[[12]](https://martinfowler.com/bliki/ParallelChange.html); samotnou techniku popsal Joshua
Kerievsky už v roce 2006. Týká se změny jednoho rozhraní, ne celého systému:

- **Expand** – rozhraní se rozšíří tak, aby uneslo starou i novou variantu. Metoda
  `setEmail(string $email)` dostane sourozence `changeEmail(Email $email)`.
- **Migrate** – volající se převádějí. Uvnitř aplikace je to práce na hodiny, u externích
  klientů API na měsíce; tato fáze bývá nejdelší.
- **Contract** – stará varianta se odstraní. Odchod se ohlásí atributem `#[\Deprecated]`
  (PHP 8.4) nebo `trigger_error(..., E_USER_DEPRECATED)`.

Hodnota vzoru je v tom, že kód jde nasadit v každé ze tří fází. Stejná trojice platí i pro
databázové schéma; popisuje ji čtyřfázová migrace dat v sekci
[Strangler Fig Pattern](#strangler-fig).

### Mikado Method

Metodu vytvořili Ola Ellnestam a Daniel Brolund, v PHP ji zpopularizoval Matthias Noback
[[13]](https://matthiasnoback.nl/2021/02/refactoring-the-mikado-method/). Jde shora dolů:
cílová změna se provede rovnou a nechá se selhat. Z chybových hlášek a padlých testů se
odvodí prerekvizity, změna se zahodí (`git checkout .`) a řeší se nejdřív listy vzniklého
grafu. Graf tak vzniká z reality kompilátoru a testů, ne z odhadu u tabule.

Noback k ní přidává pravidlo: refaktoring musí jít kdykoli
zastavit a projekt musí být v tu chvíli v lepším stavu než na začátku
[[14]](https://matthiasnoback.nl/2021/02/refactoring-prepare-to-stop/). Migrace, která
je použitelná až po dokončení, je big bang rozložený do sprintů.

## 18.05 Krok 1: Analýza existující domény {#analyza-domeny}

Přesouvání kódu předchází pochopení domény. Nejčastější chybou je skok rovnou do refaktoringu.
Výsledkem je DDD architektura, která kopíruje strukturu starých databázových tabulek
a skutečný doménový model neodráží.

### Identifikace Bounded Contexts z existujícího CRUD kódu

Bounded Contexts se v existující CRUD aplikaci poznají podle přirozených hranic:

- **Skupiny entit a tabulek**, které jsou silně provázané navzájem, ale slabě propojené s ostatními skupinami. To jsou kandidáti na jeden Bounded Context.
- **God Services** – velké service třídy jsou paradoxně dobrým vodítkem. Obsahuje-li `OrderService` logiku objednávky, platby i doručení, skrývá jedna třída tři Bounded Contexts.
- **Stejné slovo s různým významem.** Znamená-li „zákazník“ v prodeji něco jiného než v zákaznické podpoře, vede tudy hranice dvou Bounded Contexts.

### Event Storming jako nástroj pro analýzu

Event Storming vymyslel Alberto Brandolini
[[4]](https://www.eventstorming.com/). Workshopová technika modeluje doménu
přes doménové události a přivádí k návrhu i lidi mimo vývojový tým, hlavně doménové experty.
Při migraci z CRUD odhalí logiku ukrytou v kontrolerech a service třídách, pojmenuje přechody
stavů z pohledu domény, ne databáze, a ukáže přirozené hranice Bounded Contexts. Notaci, průběh
workshopu a jeho tři úrovně rozebírá kapitola [Event Storming a Domain Storytelling](/event-storming#big-picture).

### Co nemigrovat

Analýza má přinést dva seznamy: co existuje a co skončí. Feature parity, tedy požadavek, aby
nový systém uměl přesně totéž co starý, Cartwright, Horn a Lewis nedoporučují
[[15]](https://martinfowler.com/articles/patterns-legacy-displacement/feature-parity.html).
Náklad na replikaci existující funkcionality se soustavně podceňuje a část replikovaného
chování stejně nikdo nepoužívá. V CRUD aplikaci s deseti lety historie bývá typickým nálezem
exportní obrazovka, kterou obsluhovali dva lidé a jeden z nich je tři roky pryč. Takovou
funkci nemá smysl modelovat. Ruší se.

Verdikt ale nevydává tým sám. O seznamu funkcí ke zrušení rozhoduje produkt s doménovým expertem;
vývojáři k němu dodají data o skutečném užití z logů a metrik.

:::callout{type="pattern"}
### Příklad: Identifikace doménové logiky v CRUD kontroleru {#crud-before-heading}

Typický CRUD kontroler skrývá netriviální doménovou logiku. Další kroky ji extrahují
do doménového modelu.

:::code{language="php" filename="src/Controller/UserController.php"}
<?php

// PŘED migrací: Typický CRUD kontroler s ukrytou doménovou logikou
namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\UserService;

class UserController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    #[Route('/users/register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        $email = $request->request->get('email');
        $password = $request->request->get('password');

        // Doménová logika č. 1: validace e-mailu (patří do Value Objectu)
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['error' => 'Neplatný e-mail'], 422);
        }

        // Doménová logika č. 2: unikátnost e-mailu. Dotaz před zápisem je
        // TOCTOU race – dva souběžné požadavky projdou oba. Cílový stav ji
        // svěří unique constraintu v databázi (viz krok 4).
        $existing = $this->em->getRepository(User::class)
            ->findOneBy(['email' => $email]);
        if ($existing) {
            return $this->json(['error' => 'E-mail již existuje'], 409);
        }

        // Doménová logika č. 3: hashování hesla a bezpečnostní pravidla
        if (strlen($password) < 8) {
            return $this->json(['error' => 'Heslo musí mít alespoň 8 znaků'], 422);
        }
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($hashedPassword);
        $user->setCreatedAt(new \DateTimeImmutable());
        // Doménová logika č. 4: výchozí stav uživatele
        $user->setStatus('pending_verification');

        $this->em->persist($user);
        $this->em->flush();

        // Doménová logika č. 5: odeslání uvítacího e-mailu
        // ... (inline kód pro odeslání e-mailu)

        return $this->json(['id' => $user->getId()], 201);
    }
}
:::

Kontroler obsahuje nejméně pět kusů logiky, které patří do doménového modelu: validace formátu e-mailu, unikátnost e-mailu, bezpečnostní pravidla hesla,
výchozí stav uživatele a vedlejší efekt registrace (uvítací e-mail jako Domain Event).
:::

## 18.06 Krok 2: Extrakce doménové vrstvy {#extrakce-domainove-vrstvy}

Extrakce přesouvá doménová pravidla z kontrolerů a service tříd do objektů, kterým patří.
Ty si invarianty hlídají samy a zvenčí je nikdo neobejde.

### Přesunutí doménových pravidel do doménových objektů

Refaktoring má dva kroky. Nejdřív vzniknou Value Objects pro primitivy s doménovými pravidly. Pak se
logika přesune do entit a doménových služeb.

:::callout{type="pattern"}
### Příklad: Refaktorizace UserService – before/after {#before-after-heading}

:::code{language="php" filename="src/Service/UserService.php"}
<?php

// PŘED: God Service s přímou závislostí na Doctrine
namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;

class UserService
{
    public function __construct(
        private EntityManagerInterface $em,
        private MailerInterface $mailer
    ) {}

    public function register(string $email, string $password): User
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid e-mail');
        }
        if (strlen($password) < 8) {
            throw new \InvalidArgumentException('Password too short');
        }
        $existing = $this->em->getRepository(User::class)
            ->findOneBy(['email' => $email]);
        if ($existing) {
            throw new \RuntimeException('E-mail already exists');
        }

        $user = new User();
        $user->setEmail($email);
        $user->setPassword(password_hash($password, PASSWORD_BCRYPT));
        $user->setStatus('pending_verification');
        $this->em->persist($user);
        $this->em->flush();

        $this->mailer->send(/* uvítací e-mail */);

        return $user;
    }
}
:::

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (cílový stav migrace)"}
<?php

declare(strict_types=1);

// PO: Doménová entita s vlastními invarianty
namespace App\UserManagement\Domain\Model;

use App\SharedKernel\Domain\AggregateRoot;
use App\UserManagement\Domain\Event\UserActivated;
use App\UserManagement\Domain\Event\UserRegistered;
use App\UserManagement\Domain\Exception\InvalidVerificationTokenException;
use App\UserManagement\Domain\Exception\UserAlreadyActivatedException;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use App\UserManagement\Domain\ValueObject\UserStatus;
use App\UserManagement\Domain\ValueObject\VerificationToken;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
// Nový kontext má po dobu souběhu vlastní tabulku. Mapovat ho na legacy
// `users` by popřelo celou kapitolu: Strangler Fig i dual-write počítají
// s tím, že obě strany existují vedle sebe. Po odstavení legacy tabulky
// se `um_users` přejmenuje na `users` z kapitoly Implementace v Symfony.
#[ORM\Table(name: 'um_users')]
final class User extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'user_id')]
    public readonly UserId $id;

    // Legacy tabulka sloupec `name` má a RegisterUser ho nese. Bez něj
    // by migrace jméno tiše zahodila – a zpětný dual-write by ho neměl
    // odkud vzít. Mapování je Embedded jako v kapitole Implementace
    // v Symfony: sloupcový typ 'string' by hydratoval holý řetězec do
    // typované vlastnosti a skončil TypeError.
    #[ORM\Embedded(class: UserName::class)]
    private UserName $name;

    #[ORM\Column(type: 'email_vo', unique: true)]
    private Email $email;

    #[ORM\Embedded(class: HashedPassword::class)]
    private readonly HashedPassword $hashedPassword;

    #[ORM\Column(enumType: UserStatus::class)]
    private UserStatus $status;

    #[ORM\Column(type: 'datetime_immutable')]
    public readonly \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'verification_token', nullable: true)]
    private ?VerificationToken $verificationToken;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    // Čas registrace a token přijímá konstruktor, protože `createdAt`
    // je readonly a podruhé se přiřadit nedá. Rekonstrukce z legacy dat
    // proto musí obojí předat rovnou sem.
    private function __construct(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
        ?\DateTimeImmutable $createdAt = null,
        ?VerificationToken $verificationToken = null,
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->email = $email;
        $this->hashedPassword = $hashedPassword;
        $this->status = UserStatus::PendingVerification;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->verificationToken = $verificationToken ?? VerificationToken::generate();
    }

    // Named constructor vyjadřuje záměr lépe než new User()
    public static function register(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
    ): self {
        $user = new self($id, $name, $email, $hashedPassword);
        // Doménová událost – vedlejší efekt registrace je nyní explicitní.
        // Nahrává ji named constructor, ne __construct: rekonstituce událost nevyvolá.
        $user->record(new UserRegistered($id, $email, $user->createdAt));

        return $user;
    }

    // Rekonstituce z persistence nebo z ACL nad legacy tabulkou.
    // Nastavuje stav tak, jak byl uložen, a nezaznamenává žádnou událost.
    public static function reconstitute(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
        UserStatus $status,
        \DateTimeImmutable $createdAt,
        ?VerificationToken $verificationToken,
    ): self {
        // Bez předání původních hodnot dostane každý migrovaný uživatel
        // dnešní datum registrace a nový token – a aktivační odkaz,
        // který mu systém poslal, přestane platit.
        $user = new self($id, $name, $email, $hashedPassword, $createdAt, $verificationToken);
        $user->status = $status;

        return $user;
    }

    public function activate(VerificationToken $token): void
    {
        if ($this->status !== UserStatus::PendingVerification) {
            throw UserAlreadyActivatedException::forUser($this->id);
        }
        // Token musí odpovídat tomu, který entita vydala. Bez tohoto
        // porovnání aktivuje libovolný platný token libovolný účet.
        if (!$this->verificationToken->equals($token)) {
            throw InvalidVerificationTokenException::forUser($this->id);
        }
        $this->status = UserStatus::Active;
        $this->verificationToken = null;
        $this->record(new UserActivated($this->id, new \DateTimeImmutable()));
    }

    public function name(): UserName { return $this->name; }
    public function email(): Email { return $this->email; }
    public function hashedPassword(): HashedPassword { return $this->hashedPassword; }
    public function status(): UserStatus { return $this->status; }

    // Token potřebuje odesílatel aktivačního e-mailu i test; agregát
    // ho vydává jen ke čtení, nastavit ho zvenčí nejde.
    public function verificationToken(): ?VerificationToken { return $this->verificationToken; }
}
:::

Entita `User` teď sama vynucuje výchozí stav, přechod stavu při aktivaci a vydání
Domain Eventu při registraci. Kontroler ani service tato pravidla neobejde.

Cílový model rozšiřuje kanonického `User` z kapitoly
[Implementace v Symfony 8](/implementace-v-symfony#entity-example-heading) o aktivaci.
Vlastnosti `createdAt` a `hashedPassword` i getter `hashedPassword()` zůstávají beze změny,
přibývá stav a ověřovací token.
Typy, které k tomu potřebuje, definuje následující blok. Výjimky
`UserAlreadyActivatedException` a `InvalidVerificationTokenException` s továrnou
`forUser(UserId)` už zavedla [sekce o doménových výjimkách](/implementace-v-symfony#custom-exception-heading);
zde se jen používají.

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/UserStatus.php + VerificationToken.php + Event/UserActivated.php + Infrastructure/Doctrine/Type/VerificationTokenType.php + Infrastructure/Legacy/Exception/UnmappableLegacyStatusException.php"}
<?php

declare(strict_types=1);

// --- src/UserManagement/Domain/ValueObject/UserStatus.php ---
namespace App\UserManagement\Domain\ValueObject;

enum UserStatus: string
{
    case PendingVerification = 'pending_verification';
    case Active = 'active';
    // Inactive si zvolí uživatel sám, Blocked je zásah provozovatele.
    // Na Blocked translator mapuje legacy hodnoty „banned“ i „deleted“.
    case Inactive = 'inactive';
    case Blocked = 'blocked';

    public function isPendingVerification(): bool
    {
        return $this === self::PendingVerification;
    }

    public function isActive(): bool
    {
        return $this === self::Active;
    }
}

// --- src/UserManagement/Domain/ValueObject/VerificationToken.php ---
namespace App\UserManagement\Domain\ValueObject;

final readonly class VerificationToken
{
    private function __construct(public string $value)
    {
        if ($value === '') {
            throw new \InvalidArgumentException('Verification token must not be empty.');
        }
    }

    public static function generate(): self
    {
        return new self(bin2hex(random_bytes(32)));
    }

    // Přijímá i tokeny vydané legacy systémem; formát proto nevynucuje.
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        // Token je tajemství: porovnání v konstantním čase brání timing útoku.
        return hash_equals($this->value, $other->value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

// --- src/UserManagement/Domain/Event/UserActivated.php ---
namespace App\UserManagement\Domain\Event;

use App\UserManagement\Domain\ValueObject\UserId;

final readonly class UserActivated
{
    public function __construct(
        public UserId $userId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

// --- src/UserManagement/Infrastructure/Doctrine/Type/VerificationTokenType.php ---
namespace App\UserManagement\Infrastructure\Doctrine\Type;

use App\UserManagement\Domain\ValueObject\VerificationToken;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;

// Stejná stavba jako EmailType; v doctrine.dbal.types se registruje
// pod jménem 'verification_token'.
final class VerificationTokenType extends StringType
{
    public const NAME = 'verification_token';

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?VerificationToken
    {
        if ($value === null) {
            return null;
        }

        return VerificationToken::fromString((string) $value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value instanceof VerificationToken ? $value->value : (string) $value;
    }

    /** @param array<string, mixed> $column */
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 64]);
    }
}

// --- src/UserManagement/Infrastructure/Legacy/Exception/UnmappableLegacyStatusException.php ---
namespace App\UserManagement\Infrastructure\Legacy\Exception;

// Chyba hranice, ne domény: legacy řádek nese stav, který model nezná.
// Proto dědí z \RuntimeException a žije v infrastruktuře vedle translatoru.
final class UnmappableLegacyStatusException extends \RuntimeException
{
    public function __construct(string $legacyStatus)
    {
        parent::__construct(sprintf('Legacy status "%s" has no domain counterpart.', $legacyStatus));
    }
}
:::
:::

### Value Objects místo primitivních typů

Doménový koncept schovaný do `string` nebo `int` je příznak zvaný Primitive Obsession. Value Object
nahradí primitiv objektem, který drží validaci i chování pohromadě.

:::callout{type="pattern"}
### Příklad: Refaktorizace string emailu na Email Value Object {#email-vo-heading}

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/Email.php + Domain/Exception/ForbiddenEmailDomainException.php (cílový stav migrace)"}
<?php

// PŘED: Email jako string – validace je rozptýlena v celé aplikaci
namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController {
    public function register(Request $request): Response {
        $email = $request->request->get('email'); // string, nic negarantuje
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { /* ... */ }
        // ... validace se opakuje na každém místě použití
    }
}

// --- Soubor: Email.php ---

// PO: Email jako Value Object – validace je na jednom místě
namespace App\UserManagement\Domain\ValueObject;

use App\UserManagement\Domain\Exception\ForbiddenEmailDomainException;

final readonly class Email
{
    public function __construct(public string $value)
    {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" is not a valid e-mail address.', $value)
            );
        }

        // Zakázané domény patří do továrny pro uživatelský vstup, ne do
        // konstruktoru. Konstruktorem prochází i rehydratace z databáze,
        // takže by toto pravidlo znemožnilo načíst legacy řádky, které
        // takovou adresu už obsahují.
    }

    // Normalizace vstupu (lowercase, trim) i zakázané domény patří sem,
    // ne do konstruktoru.
    public static function fromUserInput(string $input): self
    {
        $email = new self(mb_strtolower(trim($input)));

        if (in_array($email->domain(), ['mailinator.com', 'guerrillamail.com'], true)) {
            throw ForbiddenEmailDomainException::forDomain($email->domain());
        }

        return $email;
    }

    public function domain(): string
    {
        return substr($this->value, strpos($this->value, '@') + 1);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

// --- Soubor: ForbiddenEmailDomainException.php ---

namespace App\UserManagement\Domain\Exception;

final class ForbiddenEmailDomainException extends \DomainException
{
    public static function forDomain(string $domain): self
    {
        return new self(sprintf('Registration from domain "%s" is not allowed.', $domain));
    }
}
:::

Value Object `Email` drží validaci na jednom místě. Každá instance `Email` nese platnou
hodnotu, ať ji vytvoří kterákoli část aplikace. Na tom stojí princip
„Make Illegal States Unrepresentable“.
:::

## 18.07 Krok 3: Zavedení repozitářů {#zavedeni-repozitaru}

CRUD aplikace typicky volá `EntityManagerInterface` nebo Doctrine repozitáře přímo z kontrolerů
a service tříd. DDD staví mezi doménu a persistenci doménové rozhraní repozitáře. Doménový kód
nezná `EntityManager` ani SQL a implementace se dá vyměnit bez jeho úprav.

### Vytvoření doménového rozhraní repozitáře

Rozhraní repozitáře patří do doménové vrstvy a popisuje operace tak, jak je potřebuje doména.

:::callout{type="pattern"}
### Příklad: Doménové rozhraní vs. Doctrine implementace {#repository-interface-heading}

:::code{language="php" filename="src/UserManagement/Domain/Repository/UserRepository.php (cílový stav migrace)"}
<?php

declare(strict_types=1);

// Doménové rozhraní – součást domény, žádná infrastrukturní závislost
namespace App\UserManagement\Domain\Repository;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\UserId;

interface UserRepository
{
    public function save(User $user): void;

    public function findById(UserId $id): ?User;

    public function findByEmail(Email $email): ?User;
}
:::

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php (cílový stav migrace)"}
<?php

declare(strict_types=1);

// Infrastrukturní implementace – obaluje Doctrine EntityManager
namespace App\UserManagement\Infrastructure\Repository;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineUserRepository implements UserRepository
{
    public function __construct(
        private EntityManagerInterface $em
    ) {}

    public function save(User $user): void
    {
        $this->em->persist($user);
        // Jen persist. Flush patří handleru, commit middlewaru
        // doctrine_transaction – repozitář transakci neřídí.
    }

    public function findById(UserId $id): ?User
    {
        // Identifikátor se předává jako Value Object, stejně jako u findByEmail().
        // Převod na sloupec obstará custom typ 'user_id'.
        return $this->em->find(User::class, $id);
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->em->getRepository(User::class)
            ->findOneBy(['email' => $email]);
    }
}
:::

Doménová vrstva závisí jen na rozhraní `UserRepository`, konkrétní `DoctrineUserRepository`
do služeb injektuje Symfony DI container. Seznamové dotazy, například aktivní uživatelé pro
administraci, do rozhraní nepatří. Obsluhuje je read model z [kroku 4](#cqrs-postupne).
Pole `email` je mapované custom Doctrine typem `email_vo`, proto `findOneBy` dostává přímo
Value Object. Převod na databázovou hodnotu zajistí typ, žádná cesta `email.value` neexistuje.
Totéž platí pro identifikátor: `find()` dostane `UserId`, ne primitiv. Doctrine ale u ID
mapovaných na objekt vyžaduje, aby třída implementovala `__toString()`; bez toho
`UnitOfWork` identitu nesestaví.
:::

:::callout{type="note"}
### Konfigurace Dependency Injection v Symfony {#di-config-heading}

:::code{language="yaml" filename="config/services.yaml (výřez: přechodné období)"}
services:
    App\UserManagement\Domain\Repository\UserRepository:
        alias: App\UserManagement\Infrastructure\Repository\DoctrineUserRepository
:::

Symfony pak injektuje Doctrine implementaci všude, kde je závislost typovaná na doménové
rozhraní `UserRepository`.
:::

## 18.08 Krok 4: Postupné zavedení CQRS {#cqrs-postupne}

Command Query Responsibility Segregation (CQRS) na DDD navazuje, ale přichází na řadu
až poté, co se doménový model usadí. Když přijde dřív, přesune komplexitu z domény do handleru,
kde je neviditelná a hůř se testuje.

### Začít s Command stranou (write side)

Na write side, u operací měnících stav systému, už doménový model existuje a Command jen
pojmenuje záměr. Čtení může zpočátku zůstat na přímých Doctrine dotazech;
optimalizované SQL jako read model je v DDD systému plnohodnotný trvalý stav, ne provizorium.

:::callout{type="pattern"}
### Příklad: Extrakce commandu RegisterUser z UserController {#command-extraction-heading}

:::code{language="php" filename="src/Controller/UserController.php (před zavedením CQRS)"}
<?php

// PŘED: Logika přímo v kontroleru nebo service
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Service\UserService;

class UserController extends AbstractController
{
    public function __construct(
        private UserService $userService
    ) {}

    #[Route('/users/register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        // Kontroler musí vědět, jaké parametry service očekává
        $this->userService->register(
            $request->request->get('email'),
            $request->request->get('password')
        );
        return $this->json(['status' => 'ok'], 201);
    }
}
:::

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUser.php + RegisterUserHandler.php + src/Controller/UserController.php"}
<?php

declare(strict_types=1);

// --- src/UserManagement/Registration/Command/RegisterUser.php ---
// PO: Command objekt jako explicitní kontrakt. Je to tentýž command
// jako v kapitole Implementace v Symfony; validační atributy výřez vynechává.
namespace App\UserManagement\Registration\Command;

final readonly class RegisterUser
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}
}

// --- src/UserManagement/Registration/Command/RegisterUserHandler.php ---
// Handler zapouzdřuje aplikační logiku jednoho use case
namespace App\UserManagement\Registration\Command;

use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class RegisterUserHandler
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $em,
    ) {}

    public function __invoke(RegisterUser $command): void
    {
        $email = Email::fromUserInput($command->email);
        $password = HashedPassword::fromPlainText($command->password);

        $user = User::register(
            UserId::generate(),
            new UserName($command->name),
            $email,
            $password,
        );

        $this->users->save($user);

        // Doménové události výřez vynechává. Handler je po save() vyzvedne
        // přes releaseEvents() a před flushem zapíše do outboxu, takže
        // odejdou ve stejné transakci – viz Recept 7 a kapitolu Outbox Pattern.

        // Flush patří handleru kvůli unique constraintu na e-mailu: jeho
        // porušení se tak přeloží na doménovou výjimku ještě zde. Commit
        // pak řídí doctrine_transaction middleware command busu.
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateEmailException::with($email, $e);
        }
    }
}

// --- src/Controller/UserController.php ---
// Kontroler je nyní tenký – pouze HTTP adaptér
namespace App\Controller;

use App\UserManagement\Registration\Command\RegisterUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

class UserController extends AbstractController
{
    public function __construct(
        private MessageBusInterface $commandBus
    ) {}

    #[Route('/users/register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        $this->commandBus->dispatch(new RegisterUser(
            email: $request->request->getString('email'),
            password: $request->request->getString('password'),
            name: $request->request->getString('name'),
        ));
        return $this->json(['status' => 'ok'], 201);
    }
}
:::

Command `RegisterUser` je prosté DTO (Data Transfer Object) bez závislostí. Handler
`RegisterUserHandler` orchestruje doménový model. Unikátnost e-mailu nehlídá dotaz před
zápisem, ale unique constraint v databázi. Kontrolu přes `findByEmail()` by dvě souběžné
registrace obešly, viz [Race condition v naivní variantě](/implementace-v-symfony#register-race-heading).
Kontroler se zužuje na adaptér, který jen přeloží
HTTP požadavek na Command. Každou z takto oddělených vrstev lze testovat zvlášť.
:::

### Read model nad legacy schématem jako první krok

Z toho, že query side smí zpočátku zůstat, neplyne, že se čtení odkládá na konec. Opačné
pořadí bývá dokonce bezpečnější. Read model postavený nad starým schématem nezmění ani jeden
zápis, takže nemůže poškodit data. Ověří se porovnáním výstupu se starou obrazovkou. A projekce,
která pro něj vznikne, je později připravená konzumovat doménové události z nového modelu.

Konkrétně: dotaz z `OrderRepository::findAllForListing()` se přesune do `OrderListQuery`
s vlastním handlerem a read DTO, samotné SQL zůstane beze změny. Až se write model překlopí,
mění se jen tělo handleru; kontroler ani šablona o tom nevědí. Read modely, jejich projekce
a eventual consistency rozebírá kapitola [CQRS](/cqrs).

## 18.09 Testování při migraci {#testovani-pri-migraci}

O úspěchu migrace rozhodují testy. Bez nich refaktoring zavleče regrese, které se ukážou
až v produkci. Migrace z CRUD na DDD potřebuje dvě techniky: charakterizační testy, které zachytí
stávající chování, a unit testy nové doménové vrstvy.

### Charakterizační testy (Characterization Tests)

Pojem „charakterizační testy“ pochází z knihy Michaela Featherse *Working Effectively with Legacy
Code*
[[5]](https://www.oreilly.com/library/view/working-effectively-with/0131177052/).
Charakterizační test nepopisuje, jak by se systém *měl* chovat, ale jak se *aktuálně chová*.
Při refaktoringu zachytí nechtěné změny chování. Feathers zároveň definuje legacy code
jako kód bez testů – ne jako kód starý nebo ošklivý.

### Švy: kudy se test do legacy kódu dostane

Charakterizační test je výsledek, šev (seam) je jeho předpoklad. Podle Featherse je šev
místo, kde lze změnit chování programu, aniž se edituje kód na tomtéž místě. Ke každému
patří enabling point: místo, kde se rozhoduje, která varianta chování se použije
[[16]](https://martinfowler.com/bliki/LegacySeam.html). Zavést švy do zaběhnutého systému
stojí značné úsilí. Je to investice, ne vedlejší produkt refaktoringu.

V Symfony CRUD kódu se opakují tři:

- **Konstruktorová injekce místo `new`.** Řádek `$mailer = new SmtpMailer();` uvnitř metody
  šev nemá. Závislost předaná konstruktorem ho vytvoří a enabling point tím skončí
  v konfiguraci služeb.
- **Interface místo konkrétní třídy.** Type hint na `UserRepository` místo na
  `DoctrineUserRepository` posune enabling point do `services.yaml`, kde ho test přepíše.
- **Event listener místo inline kódu.** Vedlejší efekt vytažený z metody do listeneru jde
  v testovacím prostředí odpojit; enabling point je registrace listeneru.

### Kdy charakterizační test být nemusí

Plné pokrytí legacy systému charakterizačními testy nikdo nenapíše a kdo na ně čeká,
nezačne. Matthias Noback argumentuje, že strukturální transformace zachovávající chování
jsou bezpečné i bez testů, pokud je jistí statická analýza a párové programování
[[17]](https://matthiasnoback.nl/2022/10/refactoring-without-tests-should-be-fine/).
Na jeho úvahu navazuje gradace, kterou Noback v článku takto nerozepisuje:

1. Automatizovaný refaktoring z IDE (rename, extract method, move class) proběhne bez testu.
2. Ruční strukturální změna pod PHPStan na úrovni 8 a s jedním vysokoúrovňovým smoke testem.
3. Zásah do rozhodovací logiky – teprve zde charakterizační test, a jen na dotčené cestě.

Hranice mezi druhým a třetím bodem je odhad, ne pravidlo. Když si tým není jistý, patří změna
do třetí kategorie.

Při extrakci logiky z legacy kódu pomáhají i jazykové modely: vygenerují první sadu
charakterizačních testů nebo popíší, co nepřehledná metoda dělá. Souvislosti přibližuje kapitola [DDD a umělá inteligence](/ddd-a-umela-inteligence).

:::callout{type="pattern"}
### Příklad: Charakterizační test pro CRUD kontroler {#char-test-heading}

:::code{language="php" filename="tests/Characterization/UserRegistrationCharacterizationTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Characterization;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Charakterizační testy zachycují AKTUÁLNÍ chování systému.
 * Jsou záměrně popsány jako „chová se tak, jak se chová“,
 * ne „mělo by se chovat tak a tak“.
 * Pokud refaktoring změní toto chování, test selže a upozorní tým.
 */
class UserRegistrationCharacterizationTest extends WebTestCase
{
    public function test_registration_returns_201_with_valid_data(): void
    {
        $client = static::createClient();
        $client->request('POST', '/users/register', [
            'email' => 'test@example-valid.com',
            'password' => 'SecurePassword123',
            'name' => 'Jan Novák',
        ]);

        // Zachycujeme aktuální HTTP status kód
        self::assertResponseStatusCodeSame(201);
    }

    public function test_registration_returns_422_for_invalid_email(): void
    {
        $client = static::createClient();
        $client->request('POST', '/users/register', [
            'email' => 'not-an-email',
            'password' => 'SecurePassword123',
            'name' => 'Jan Novák',
        ]);

        // Zachycujeme aktuální chybový kód a strukturu odpovědi
        self::assertResponseStatusCodeSame(422);
        $data = json_decode($client->getResponse()->getContent(), true);
        self::assertArrayHasKey('error', $data);
    }

    public function test_duplicate_email_returns_409(): void
    {
        $client = static::createClient();
        // První registrace
        $client->request('POST', '/users/register', [
            'email' => 'duplicate@example-valid.com',
            'password' => 'SecurePassword123',
            'name' => 'Jan Novák',
        ]);
        // Druhá registrace se stejným e-mailem
        $client->request('POST', '/users/register', [
            'email' => 'duplicate@example-valid.com',
            'password' => 'AnotherPassword456',
            'name' => 'Jiný Uživatel',
        ]);

        self::assertResponseStatusCodeSame(409);
    }
}
:::

Charakterizační test vzniká *před* refaktoringem části, které se týká, a prochází po celou
dobu migrace. Když selže, refaktoring změnil pozorovatelné chování systému – záměrně,
nebo omylem.

Jedna záměrná změna čeká už u registrace. Legacy kód přijme heslo od 8 znaků, cílový
`HashedPassword::fromPlainText()` až od 12. Heslo o 8 až 11 znacích, které starý systém bral,
nový odmítne. Charakterizační test na tuto hranici se proto přepisuje vědomě a změnu schvaluje
produkt, ne refaktoring.
:::

### Unit testy doménové vrstvy

Doménový objekt, který nezná databázi ani HTTP, se testuje bez nich. Test běží
v milisekundách, na okolí nezávisí a čte se jako zápis doménového pravidla.
Techniky, které tuto vrstvu pokrývají do hloubky, rozebírá kapitola
[Testování DDD](/testovani-ddd#unit-testy-domeny): InMemory repozitáře, testování
doménových událostí a architektonické testy.

:::callout{type="pattern"}
### Příklad: Unit test doménové entity {#domain-unit-test-heading}

:::code{language="php" filename="tests/UserManagement/Domain/Model/UserTest.php (po migraci)"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Domain\Model;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserStatus;
use App\UserManagement\Domain\ValueObject\VerificationToken;
use App\UserManagement\Domain\Event\UserRegistered;
use App\UserManagement\Domain\Exception\UserAlreadyActivatedException;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function test_newly_registered_user_is_pending_verification(): void
    {
        $user = User::register(
            UserId::generate(),
            new UserName('Jan Novák'),
            new Email('jan@firma.cz'),
            HashedPassword::fromPlainText('SecurePass123'),
        );

        self::assertSame(UserStatus::PendingVerification, $user->status());
    }

    public function test_registration_emits_user_registered_event(): void
    {
        $user = User::register(
            UserId::generate(),
            new UserName('Jan Novák'),
            new Email('jan@firma.cz'),
            HashedPassword::fromPlainText('SecurePass123'),
        );

        $events = $user->releaseEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserRegistered::class, $events[0]);
    }

    public function test_cannot_activate_already_active_user(): void
    {
        $user = User::register(
            UserId::generate(),
            new UserName('Jan Novák'),
            new Email('jan@firma.cz'),
            HashedPassword::fromPlainText('SecurePass123'),
        );
        // Token přiděluje agregát při registraci; podstrčený řetězec
        // by neprošel kontrolou a test by spadl už na prvním activate().
        $token = $user->verificationToken();
        $user->activate($token);

        $this->expectException(UserAlreadyActivatedException::class);
        $user->activate($token); // druhá aktivace musí selhat
    }
}
:::
:::

## 18.10 Rizika a doporučení {#rizika-a-doporuceni}

### Nejčastější chyby při migraci

- **Anémický doménový model** – Nejčastější past. Třídy dostanou názvy jako v DDD (`User`, `Order`), obsahují ale jen gettery a settery a logika zůstane v service třídách. Vznikne DDD terminologie s CRUD implementací.
- **Přílišná granularita Bounded Contexts** – Příliš mnoho malých kontextů vede k distribuované komplexitě, protože každá integrace mezi nimi něco stojí. Bezpečnější start jsou větší kontexty; dělí se, až když je důvod jasný.
- **ORM diktující tvar modelu** – Anti-vzorem není atributové mapování samo o sobě; sekce [Krok 2: Extrakce doménové vrstvy](#extrakce-domainove-vrstvy) i Recept 2 ho přijímají jako pragmatickou volbu. Problém začíná, když ORM určuje tvar modelu: public settery kvůli hydrataci, anémická entita, `flush()` volaný z kontroleru. Projekty, které potřebují striktní oddělení domény od persistence, řeší tutéž potřebu přes [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern).
- **CQRS bez doménového modelu** – Zavedení CommandBusu a QueryBusu bez refaktorovaného doménového modelu přidá vrstvy komplexity bez přínosu. CQRS je amplifikátor: zesílí jak výhody, tak problémy stávající architektury.
- **Chybějící Anti-Corruption Layer** – Integrace nové DDD vrstvy se starým CRUD kódem potřebuje překladovou vrstvu. Bez ní pronikají pojmy starého modelu do nového.

:::callout{type="pattern"}
### Tipy pro týmovou komunikaci

- Vytvořte **glosář pojmů** (Ubiquitous Language) a udržujte ho aktuální. Vyvěste ho na wiki nebo přímo v repozitáři jako součást dokumentace.
- Pravidelně pořádejte **krátká Event Storming sezení** (30–60 minut) pro nové funkcionality před jejich implementací.
- Nastavte **code review pravidla**: doménová logika nesmí být v kontrolerech, doménové objekty nesmějí záviset na infrastruktuře.
- Komunikujte s managementem v pojmech **obchodní hodnoty**, nikoli technické architektury. Migrace na DDD = schopnost rychleji a bezpečněji přidávat nové funkce.
:::

### Proč migrace selhávají

Seznam výše je technický, důvody selhání bývají organizační. Čtyři se opakují:

- **Migrace bez mandátu.** Tým ji dělá „při tom“, nikdo z vedení o ní neví, a první tlak na
  termín ji zastaví v půli. Argumentaci v jazyce obchodní hodnoty rozebírá sekce
  [Business case pro DDD refaktoring](/ddd-v-praxi-kde-to-boli#e1-management).
- **Tým bez doménového experta.** Model pak kopíruje databázi, protože jiný zdroj pravdy
  není k dispozici.
- **Chybějící rozhodnutí, co nemigrovat.** Bez něj se rozsah rovná celému legacy systému
  a konec se vzdaluje rychleji, než se pracuje.
- **Migrace nesená jedním člověkem.** Odejde-li, zůstane polovina rozdělané práce, které
  nikdo nerozumí. Bus factor a knowledge silos rozebírá sekce
  [Knowledge silos](/ddd-v-praxi-kde-to-boli#e3-silos).

Pátý důvod je tišší než ostatní: přechodová architektura, kterou nikdo nezahodil. Routovací
vrstva a dvojí zápis měly žít měsíce. Po dvou letech jsou z nich součásti systému a migrace
skončila tím, že přibyla třetí architektura vedle dvou původních.

:::callout{type="warn"}
### Varování před Big Bang Rewrites {#big-bang-warning-heading}

**Migrace na DDD nezačíná kompletním přepisem produkčního systému v aktivním
vývoji.** Big Bang Rewrite patří k nejrizikovějším architektonickým rozhodnutím, jaká tým
může přijmout. Výjimky existují a popisuje je sekce
[Kdy migraci nezačínat](#kdy-nezacinat): systém bez produkčních dat, kód menší než náklad
na zavedení švů. Živý produkt s uživateli mezi ně nepatří.

*Ilustrativní scénář.* Tým začne „přepis na zelenou louku“. Po půl roce zjistí, že nový systém
nesplňuje okrajové případy toho původního, které nikdo nezdokumentoval. Starý systém mezitím
dostává nové funkce a nový za ním nestíhá. Výsledkem je buď zrušení přepisu, nebo spuštění
nedokončeného systému se závažnými chybami.

Alternativou je **inkrementální migrace pomocí Strangler Fig Patternu**:
funkční systém zůstává v produkci, DDD část přibývá po kouscích a CRUD kód mizí
sprint po sprintu.
:::

DDD koncepty a jejich implementaci v Symfony rozebírají navazující kapitoly
[Implementace v Symfony 8](/implementace-v-symfony)
a [CQRS](/cqrs). Konkrétní třecí plochy, na které migrace naráží v produkci,
shrnuje kapitola [DDD v praxi – kde to bolí](/ddd-v-praxi-kde-to-boli): Doctrine,
asynchronní infrastruktura a tým.

## 18.11 Refaktoringová kuchařka – krátké recepty {#refactoring-kucharka}

Strangler Fig je strategický pohled na celou migraci. V denní praxi se opakují drobné situace;
kuchařka jich shrnuje devět nejčastějších, každou ve formátu *„symptomy → krok 1, 2, 3“*.
Recepty jsou záměrně krátké, důkladnější rozbor nesou odkazované kapitoly.

### Recept 1: Anémická Doctrine entita {#recept-anemic-entita-heading}

**Symptomy:** entita má jen gettery/settery, veškerá logika je v Service třídě.

1. Identifikujte invarianty entity (co se nesmí porušit).
2. Pro každý invariant najděte metodu v `*Service`, která ho dnes drží.
3. Přesuňte metodu do entity, getter/setter zúžte na `private` nebo zrušte.
4. Service se zúží na tenký koordinátor (Application Service): načte entitu, zavolá její metodu a předá události.

Souvisí: [Anti-vzor: Anemic Domain Model](/anti-vzory#anemicky-domenovy-model) · [Domain Services vs. Application Services](/mene-zname-vzory#ds-srovnani).

### Recept 2: Doctrine atributy v doménové třídě – kdy je to problém {#recept-doctrine-anotace-heading}

**Symptomy:** `App\Domain\Order` má `#[ORM\Entity]`, doména závisí na Doctrine.

Pragmatická výchozí volba v tomto průvodci atributy přijímá: jsou to metadata, ne chování,
a Symfony ekosystém s nimi pracuje idiomaticky (viz [rozhodnutí o mappingu](/implementace-v-symfony#mapping-volba-heading)).
Když projekt striktní oddělení opravdu potřebuje (Hexagonal, dlouhodobá výměna ORM,
core doména s vysokou hodnotou), postup je:

1. Zaveďte [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern):
   doménová třída zůstane POPO, persistence model + mapper jdou do
   `App\<BC>\Infrastructure\Persistence\Doctrine\`.
2. Mapper hydratujte z perzistence přes rekonstituční továrnu (jako `User::reconstitute()`
   v sekci [Krok 2: Extrakce doménové vrstvy](#extrakce-domainove-vrstvy)), která neemituje doménové události.
3. Hlídejte hranici staticky: `composer require --dev phparkitect/phparkitect` + pravidlo
   `App\<BC>\Domain\* nesmí závisět na Doctrine\*` (kniha používá phparkitect ve více
   kapitolách, alternativou je `deptrac`).

### Recept 3: Primitivní ID jako `string` / `int` {#recept-id-string-heading}

**Symptomy:** `Order::$id: string`, kdekoli se předává jen `string`.

1. Zaveďte VO `OrderId` (`final readonly class OrderId { public function __construct(public string $value) {} }`, generování přes `Uuid::v7()`).
2. Doctrine custom type pro `OrderId` (mapping z DB string ↔ VO). VO musí implementovat `__toString()`; `UnitOfWork` předpokládá, že identifikátor je převeditelný na řetězec, a bez toho mapování nefunguje.
3. Postupně upravte signatury v handlerech. PHPStan na úrovni 8 odhalí každý zapomenutý `string`.

### Recept 4: Doctrine tabulka sdílená více BC {#recept-shared-tabulka-heading}

**Symptomy:** tabulka `users` se používá v Ordering BC i Billing BC; oba do ní zapisují.

1. Určete BC, kterému tabulka patří (typicky Identity).
2. Ostatní BC do ní nesmí zapisovat – jen číst. Čtení přesuňte do read modelů (každý BC má vlastní projekci).
3. Zápisy nahraďte voláním Identity API (sync HTTP nebo async event publishing s outboxem).

Souvisí: [Outbox Pattern](/outbox-pattern).

### Recept 5: Doménová logika v kontroleru {#recept-business-logika-controlleru-heading}

**Symptomy:** 200řádkový kontroler s if-else stromem doménových rozhodnutí.

1. Vytvořte DTO commandu (např. `CancelOrder`) a jeho handler (`CancelOrderHandler`) v Application vrstvě.
2. Kontroler se zúží na tři kroky: validace vstupu → dispatch commandu → odpověď.
3. Autorizaci přesuňte do Voteru (souvisí [Autorizace](/autorizace-v-ddd)).

### Recept 6: Agregát bobtná (1000+ řádků) {#recept-aggregate-bobtna-heading}

**Symptomy:** `Order` má 30 metod a 15 polí.

1. Najděte pole, která se mění nezávisle (různé invarianty, různé use cases).
2. Zvažte rozdělení na dva agregáty (např. `Order` + `OrderShipment`). Spojí je sdílené `OrderId`, žádná silná reference.
3. Specifikační logiku vyextrahujte do `Specification` tříd (souvisí [Specifications](/mene-zname-vzory#specification)).

### Recept 7: `eventDispatcher->dispatch()` uvnitř doménové metody {#recept-event-publish-uvnitr-heading}

**Symptomy:** Agregát volá Symfony `EventDispatcher` přímo.

1. Agregát dědí z `AggregateRoot` a eventy zaznamenává voláním `record($event)`.
2. Aplikační handler po `repository->save()` volá `$order->releaseEvents()` a události zapíše do outboxu ve stejné transakci.
3. Doména ztratí závislost na Symfony EventDispatcheru a test se obejde bez frameworku.

Souvisí: [Outbox – Aggregate publikuje](/outbox-pattern#aggregate-publishes).

### Recept 8: Stav je sloupec `string $status` {#recept-fields-jako-stav-heading}

**Symptomy:** `Order::$status: string`, podmínky všude `if ($order->status === 'PLACED')`.

1. Zaveďte enum se stavy, které zná doména: `enum OrderStatus: string { case Draft = 'draft'; case Confirmed = 'confirmed'; /* … */ case Cancelled = 'cancelled'; }`. Legacy hodnotu `'PLACED'` přeloží [ACL translator](#acl-legacy) na `Confirmed`.
2. Přechody stavů provádějí metody agregátu: `$this->status = OrderStatus::Cancelled`.
3. Pro složitá pravidla přechodů zvažte stavový automat (Symfony Workflow nebo doménová reprezentace).

### Recept 9: Legacy tabulka, kterou nelze změnit {#recept-nemenitelna-tabulka-heading}

**Symptomy:** do tabulky `users` zapisuje i skript mimo aplikaci nebo cizí systém; ALTER TABLE je vyloučený.

1. Nový model si tabulku nepřivlastňuje. Čte přes [ACL translator](#acl-legacy), který legacy sloupce překládá na doménové pojmy.
2. Chybějící atributy uložte do vlastní tabulky nového kontextu, spojené cizím klíčem. Legacy schéma zůstává nedotčené.
3. Pokud jsou názvy sloupců neúnosné, vytvořte nad tabulkou pohled (view) s doménovým pojmenováním a mapujte entitu na něj.

Souvisí: [Mapping složitých Value Objects](/ddd-v-praxi-kde-to-boli#a3-value-objects).

:::faq{}
- question: Jaké příznaky ukazují, že CRUD aplikace je zralá na migraci?
  answer: 'Typickými signály jsou God Services o stovkách řádků a kontrolery obsahující doménová pravidla. Dále doménová logika zamíchaná v Doctrine repozitářích, opakované regresní chyby při drobných změnách a rostoucí čas potřebný pro onboarding nových vývojářů. Pokud aplikace tyto příznaky nevykazuje a zůstává prostým mapováním formulářů na tabulky, migrace odpovídající hodnotu nepřinese. Obecnější otázku, pro jaké projekty je DDD vhodné, řeší samostatná kapitola <a href="/kdy-nepouzivat-ddd">Kdy DDD nepoužívat</a>. Viz také <a href="#kdy-migrovat">sekci Kdy a proč migrovat</a>.'
- question: Co je Strangler Fig Pattern?
  answer: 'Strangler Fig (fíkovník škrtič) je migrační vzor popsaný Martinem Fowlerem, při kterém nová architektura postupně „obroste“ starý systém a nahradí ho po částech. Nová funkcionalita vzniká od začátku v DDD stylu, zatímco stará CRUD část zůstává v provozu a s každou iterací ubývá. Obě části existují paralelně a propojují se přes Anti-Corruption Layer. Podrobný rozbor v <a href="#strangler-fig">sekci Strangler Fig Pattern</a>.'
- question: Jak začít s analýzou existující domény?
  answer: 'Začíná se Event Stormingem nebo obdobnou kolaborativní technikou s doménovými experty: zmapují se hlavní události, příkazy a aktéři. Z této mapy vyplývá návrh Bounded Contexts a Ubiquitous Language. Paralelně se v existujícím kódu hledají implicitní hranice modelu: moduly, tabulky nebo funkční celky, které jsou málo propojené. Cílem první iterace je hrubá mapa, ne úplný model. Praktický postup v <a href="#analyza-domeny">sekci Analýza existující domény</a>.'
- question: Jak extrahovat doménovou vrstvu z existujícího CRUD kódu?
  answer: 'Migrace začíná u jednoho vybraného Bounded Contextu, pro který vzniká nová doménová vrstva oddělená od Doctrine entit. Doménová logika ze service tříd a kontrolerů se přesouvá do metod agregátu, zatímco původní CRUD kód zůstává jako adaptér pro API a persistenci. Nejprve se zavede Anti-Corruption Layer, pak se refaktorují jednotlivé use casy. Charakterizační testy proti původnímu chování minimalizují regrese. Detailní rozbor v <a href="#extrakce-domainove-vrstvy">sekci Extrakce doménové vrstvy</a>.'
- question: Jaká jsou hlavní rizika migrace z CRUD na DDD a jak je zmírnit?
  answer: 'Nejčastější pastí je anémický model: nové třídy mají DDD názvy, ale logika zůstává v service třídách. Dále hrozí nadměrná granularita Bounded Contexts, ORM diktující tvar modelu (veřejné settery kvůli hydrataci, flush z kontroleru) a zavádění CQRS bez přepracovaného modelu. Největším rizikem je Big Bang Rewrite, který se zřídka dotáhne do konce. Migrace má probíhat inkrementálně přes Strangler Fig, u středně velké aplikace s realistickým odhadem 12–24 měsíců. Rozbor rizik a zmírňujících opatření v <a href="#rizika-a-doporuceni">sekci Rizika a doporučení</a>.'
:::
