---
route: implementation_in_symfony
path: /implementace-v-symfony
title: Implementace DDD v Symfony 8
page_title: "Implementace Domain-Driven Design v Symfony 8 | DDD Symfony"
meta_description: "Mapování DDD konceptů na Symfony 8: adresářová struktura podle Bounded Context, Doctrine ORM, Messenger, services.yaml a Doctrine custom types pro VO."
meta_keywords: "DDD v Symfony, implementace DDD, Symfony 8, bounded contexts, vertikální slice architektura, entity v Symfony, hodnotové objekty v PHP, agregáty, repozitáře Doctrine, doménové služby, PHP 8.4"
og_type: article
published: "2025-04-24"
modified: "2026-11-22"
breadcrumb_name: Implementace v Symfony
schema_type: TechArticle
schema_headline: "Implementace Domain-Driven Design v Symfony 8"
chapter_number: "10"
category: Architektura
deck: "DDD koncepty přeložené do Symfony 8: struktura projektu podle Bounded Contextů, persistence agregátů přes Doctrine, konfigurace Messengeru a Doctrine custom types pro hodnotové objekty."
reading_time: 42
difficulty: 3
github_examples: Chapter04_Implementation
---

:::callout{type="pattern"}
### Evoluce příkladů napříč průvodcem

Kódové příklady v tomto průvodci záměrně nabývají na složitosti. Kapitola
[Základní koncepty DDD](/zakladni-koncepty) zjednodušuje příklady
na minimum, aby ilustrovala čistý koncept. Tato kapitola přidává reálné aspekty
implementace v Symfony: Doctrine atributy s custom typy pro hodnotové objekty,
optimistický zámek a generování doménových událostí. Kapitola
[Anti-vzory a typické chyby](/anti-vzory) pak ukazuje produkční kvalitu kódu s vlastními
výjimkami, factory metodami a plnou validací invariantů.
:::

:::callout{type="note"}
### Mapping volba: atributy jako výchozí přístup {#mapping-volba-heading}

Tento průvodce používá **Doctrine atributy přímo na doménových třídách**
(`#[ORM\Entity]`, `#[ORM\Column]`). Argumentem proti je porušení
*Dependency Inversion*: doména „ví“ o Doctrine. Jde přitom o metadata,
ne o chování: třída se chová stejně, pouze nese popisek pro mapper. Symfony Best
Practices doporučují atributy výslovně („Use Attributes to Define the Doctrine
Entity Mapping“) [[1]](https://symfony.com/doc/current/best_practices.html)
a Symfony Maker jiný formát negeneruje.

XML mapping doménu od ORM neoddělí, jen přesune metadata do jiného souboru.
Skutečné oddělení nabízí **Persisted Object Pattern**: samostatná persistence
třída a mapper na doménový agregát. Je to menšinová volba s doloženou cenou,
kterou rozebírá sekce [Persisted Object Pattern](#persisted-object-pattern).
:::

## 10.01 Kde končí DDD a kde začíná Symfony {#ddd-vs-symfony-boundary}

Diagram ukazuje hranici mezi čistým DDD kódem (zelená oblast) a Symfony infrastrukturou
(oranžová oblast). Vše v zelené oblasti je čisté PHP bez závislosti na frameworku, testovatelné
v izolaci a přenositelné mezi projekty. Kniha doméně vědomě povoluje jen `symfony/uid` pro generování
identit a z Doctrine mapovací atributy a kolekce (`Doctrine\ORM\Mapping`, `Doctrine\Common\Collections`). Symfony vrstva implementuje kontrakty
definované doménou (repository interface, event dispatch) a zajišťuje HTTP, persistenci a messaging.

:::diagram{fig="10.1-A" title="Hranice mezi DDD a Symfony" src="images/diagrams/3_implementation_in_symfony/boundary.svg"}
:::

Směr závislostí je jednoznačný: Symfony závisí na doméně (implementuje její rozhraní), nikdy naopak.
Doménová vrstva ze Symfony importuje jen `Symfony\Component\Uid`. Jedinou stopou infrastruktury v ní
jsou mapovací atributy Doctrine (viz [volba mappingu](#mapping-volba-heading)). Doctrine
proto jde nahradit jiným ORM a Messenger jiným bus systémem bez zásahu do doménové
logiky; přepíšou se jen metadata. Tento směr závislostí formalizuje hexagonální, onion
i clean architektura. Jejich srovnání rozvádí [kapitola o architektonických stylech](/architektonicke-styly).

## 10.02 Struktura projektu {#project-structure}

Výchozí struktura Symfony (`src/Controller`, `src/Entity`, `src/Repository`) řadí soubory podle technické role. Vertikální slice je řadí podle Bounded Contextu: každý kontext drží svou doménu, infrastrukturu i feature složky pohromadě. Odchylku připouštějí i Symfony Best Practices: doporučení výchozí struktury má dovětek „Unless your project follows a development practice that imposes a certain directory structure“ [[1]](https://symfony.com/doc/current/best_practices.html). Příklad:

:::callout{type="pattern"}
### Příklad: Správná struktura projektu pro DDD s vertikální slice architekturou v Symfony 8

:::code{language="bash" filename="src/ (vertikální slice struktura)"}
src/
├── UserManagement/             # Bounded Context: Správa uživatelů
│   ├── Domain/                 # Doménová vrstva pro UserManagement
│   │   ├── Model/              # Doménové modely
│   │   │   └── User.php
│   │   ├── ValueObject/        # Hodnotové objekty
│   │   │   ├── UserId.php
│   │   │   └── Email.php
│   │   ├── Event/              # Doménové události
│   │   │   └── UserRegistered.php
│   │   └── Repository/         # Repozitáře (rozhraní)
│   │       └── UserRepository.php
│   ├── Infrastructure/         # Infrastruktura pro UserManagement
│   │   └── Repository/         # Implementace repozitářů
│   │       └── DoctrineUserRepository.php
│   ├── Registration/           # Feature: Registrace uživatelů
│   │   ├── Command/            # Commands
│   │   │   ├── RegisterUser.php
│   │   │   └── RegisterUserHandler.php
│   │   ├── Controller/         # Controllers
│   │   │   ├── RegistrationController.php      # HTML formulář
│   │   │   └── RegistrationApiController.php   # JSON endpoint
│   │   ├── Form/               # Forms
│   │   │   └── RegistrationFormType.php
│   │   └── View/               # Views
│   │       └── registration.html.twig
│   └── Profile/                # Feature: Profil uživatele
│       ├── Query/              # Queries
│       │   ├── GetUserProfile.php
│       │   └── GetUserProfileHandler.php
│       ├── Controller/         # Controllers
│       │   └── ProfileController.php
│       ├── Form/               # Forms
│       │   └── ProfileFormType.php
│       └── View/               # Views
│           └── profile.html.twig
├── Ordering/           # Bounded Context: Správa objednávek
│   ├── Domain/                # Doménová vrstva pro Ordering
│   │   ├── Model/             # Doménové modely
│   │   │   ├── Order.php
│   │   │   └── OrderItem.php
│   │   ├── ValueObject/       # Hodnotové objekty
│   │   │   ├── OrderId.php
│   │   │   └── OrderStatus.php
│   │   ├── Event/             # Doménové události
│   │   │   └── OrderPlaced.php
│   │   └── Repository/        # Repozitáře (rozhraní)
│   │       └── OrderRepository.php
│   ├── Application/           # Aplikační vrstva pro Ordering
│   │   ├── Command/           # Commands
│   │   │   └── PlaceOrder.php
│   │   ├── Handler/           # Command handlery
│   │   │   └── PlaceOrderHandler.php
│   │   └── Query/             # Queries
│   │       ├── GetOrderHistory.php
│   │       └── GetOrderHistoryHandler.php
│   └── Infrastructure/        # Infrastruktura pro Ordering
│       ├── Repository/        # Implementace repozitářů
│       │   └── DoctrineOrderRepository.php
│       └── Http/              # Controllers
│           ├── CheckoutController.php
│           └── OrderHistoryController.php
└── SharedKernel/              # Skutečně sdílené komponenty
    ├── Domain/                # Sdílená doménová logika
    │   ├── AggregateRoot.php  # record() / releaseEvents()
    │   ├── Money.php          # Sdílený hodnotový objekt
    │   └── Currency.php       # Backed enum měn
    └── Infrastructure/        # Sdílená infrastruktura
        └── Persistence/       # Sdílené komponenty pro persistenci
            └── Doctrine/
                └── Mapping/
                    └── MappingTrait.php
:::
:::

Strom ukazuje obě organizace, které kniha používá. `UserManagement` řadí aplikační kód do feature složek, `Ordering` drží klasické vrstvy `Domain/Application/Infrastructure`. Kdy se vyplatí která, rozebírá [Vertical Slice Architecture](/architektonicke-styly#vertical-slice). Identifikátory nemají sdíleného předka: každý kontext má vlastní `UserId` nebo `OrderId` (důvod v [Základních konceptech](/zakladni-koncepty#entity-identity)).

Závislosti mezi kontexty procházejí přes Application vrstvu nebo události, nikdy přes přímý import doménových tříd cizího kontextu. Výjimkou jsou jen identifikátory jako `ShipmentId`, které nenesou chování cizího modelu.

:::diagram{fig="10.2-A" title="Struktura projektu s Bounded Contexts" src="images/diagrams/3_implementation_in_symfony/diagram.svg"}
:::

:::callout{type="note"}
### Hlavní principy struktury

Strom stojí na čtyřech pravidlech. Každý kontext má vlastní model, který odráží jeho potřeby a jeho jazyk: žádný sdílený `User` napříč kontexty. Jazyk kontextu se promítá do názvů tříd, adresářů i commitů. Hranici pozná čtenář z cesty souboru, ne z dokumentace.

Čtvrté pravidlo je nejtěžší: kontexty drží své modely odděleně, takže změna v jednom nenutí sáhnout do druhého.
:::

:::callout{type="warn"}
### Časté chyby při implementaci DDD

- **Doménové modely ve sdílené složce** – model v `SharedKernel/` ztrácí vazbu na kontext, kterému patří.
- **Sdílení doménových modelů mezi kontexty** – přímý přístup k datům cizího kontextu obchází Anti-Corruption Layer i doménové události.
- **Příliš mnoho závislostí mezi kontexty** – cross-context import doménových tříd je signál
  chybějící Anti-Corruption Layer. Výjimkou je identita: `ShipmentId` v `Ordering` nenese
  žádné chování cizího modelu, jen odkaz. Import agregátu, jeho entit nebo doménové služby
  je naproti tomu vždy podezřelý.
- **Ignorování Ubiquitous Language** – kód, dokumentace a řeč v týmu se rozcházejí v pojmech.
:::

## 10.03 Implementace entit {#entities}

Do agregátu se vstupuje přes **kořen agregátu**. Třída dědí z bázové `AggregateRoot`,
konstruktor je `private` a vznik probíhá přes pojmenovanou factory metodu
(`User::register()`, `Order::place()`). Agregát tak nejde vytvořit
v nekonzistentním stavu. Definice entity je v kapitole
[Základní koncepty DDD](/zakladni-koncepty), zde jde o její podobu v Symfony.

:::callout{type="pattern"}
### Příklad: kořen agregátu User {#entity-example-heading}

:::code{language="php" filename="src/SharedKernel/Domain/AggregateRoot.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

abstract class AggregateRoot
{
    /** @var list<object> */
    private array $domainEvents = [];

    final protected function record(object $event): void
    {
        $this->domainEvents[] = $event;
    }

    /** @return list<object> */
    final public function releaseEvents(): array
    {
        $events = $this->domainEvents;
        $this->domainEvents = [];

        return $events;
    }
}
:::

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\Model;

use App\SharedKernel\Domain\AggregateRoot;
use App\UserManagement\Domain\Event\UserRegistered;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
final class User extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'user_id')]
    public readonly UserId $id;

    #[ORM\Embedded(class: UserName::class)]
    private UserName $name;

    #[ORM\Column(type: 'email_vo', unique: true)]
    private Email $email;

    #[ORM\Embedded(class: HashedPassword::class)]
    private readonly HashedPassword $hashedPassword;

    #[ORM\Column(type: 'datetime_immutable')]
    public readonly \DateTimeImmutable $createdAt;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    private function __construct(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->email = $email;
        $this->hashedPassword = $hashedPassword;
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function register(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
    ): self {
        $user = new self($id, $name, $email, $hashedPassword);
        $user->record(new UserRegistered($id, $email, $user->createdAt));

        return $user;
    }

    public function name(): UserName
    {
        return $this->name;
    }

    public function email(): Email
    {
        return $this->email;
    }

    // Hash čte security vrstva při zakládání přihlašovacího záznamu.
    // Heslo v čitelné podobě agregát nezná a znát nemá.
    public function hashedPassword(): HashedPassword
    {
        return $this->hashedPassword;
    }

    public function rename(UserName $newName): void
    {
        if ($this->name->equals($newName)) {
            return;
        }

        $this->name = $newName;
    }

    public function changeEmail(Email $newEmail): void
    {
        if ($this->email->equals($newEmail)) {
            return;
        }

        $this->email = $newEmail;
    }
}
:::
:::

Detaily implementace:

- **`final class User extends AggregateRoot`.** Bázová třída poskytuje `record()`
  a `releaseEvents()`, tedy sdílené chování pro všechny agregáty místo
  kopie v každé entitě. `final` mapované entitě nevadí: nativní lazy objekty z PHP 8.4
  pracují nad původní třídou a žádnou podtřídu nevytvářejí
  [[2]](https://www.php.net/manual/en/language.oop5.lazy-objects.php), a DoctrineBundle 3
  je už neumožňuje vypnout (rozbor v kapitole [Návrh agregátu](/navrh-agregatu)).
- **Privátní konstruktor + factory `register()`.** Jediná povolená cesta, jak agregát vytvořit.
  Kdyby přibyla další kategorie (importovaný uživatel z LDAP), přidá se další
  factory, ne přepínač uvnitř konstruktoru. Událost `UserRegistered` se nahrává
  ve factory, ne v konstruktoru. Rekonstituce uloženého agregátu žádnou událost
  vyvolat nesmí. Doctrine při hydrataci konstruktor obchází, vlastní mapper
  ([Persisted Object Pattern](#persisted-object-pattern)) ho ale přes `reconstitute()` volá.
- **VO uloženy přímo, ne jako primitivy.** `UserId`, `Email`, `UserName`
  a `HashedPassword` jsou typy vlastností. Doctrine je hydratuje přes custom typy
  (`user_id`, `email_vo`) nebo `#[ORM\Embedded]`. Žádné re-validace v getterech.
- **`#[ORM\Version]` pro optimistický zámek.** Souběžná modifikace agregátu
  skončí výjimkou `OptimisticLockException`, kterou aplikační vrstva přeloží na retry.
- **Názvy metod z Ubiquitous Language.** `rename()` místo `setName()`,
  `changeEmail()` místo `updateEmail()`. Doménový jazyk, ne CRUD slovník.

:::callout{type="note"}
### Proč VO ukládáme přímo, ne jako primitivy {#doctrine-hydration-heading}

Nabízí se ukládat VO v entitě jako string a v getteru vracet `new UserId($this->id)`.
Důvodem bývá hydratace: Doctrine při čtení z DB nastavuje vlastnosti přímo, bez
konstruktoru, takže vlastnost typu `UserId` by bez další konfigurace skončila na TypeError.

Řešením jsou **custom DBAL typy** (`UserIdType`, `EmailType`) a `#[ORM\Embedded]`.
Při načítání Doctrine sám zavolá custom typ, který vyrobí instanci VO, a vlastnost
dostane správný objektový typ. Kód agregátu pak pracuje výhradně s typovými hodnotami
a getter nic znovu nesestavuje.

Detaily a registrace v sekci [Doctrine custom types](#doctrine-custom-types).
:::

## 10.04 Implementace hodnotových objektů {#value-objects}

V Symfony 8 se hodnotový objekt zapisuje jako `final readonly` PHP třída.
Validace patří do konstruktoru, rovnost se počítá z hodnot, ne z identity.
Detailní rozbor sémantiky VO je v kapitole [Základní koncepty DDD](/zakladni-koncepty):

:::callout{type="pattern"}
### Příklad: hodnotový objekt Email {#value-object-example-heading}

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/Email.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\ValueObject;

final readonly class Email
{
    public function __construct(
        public string $value,
    ) {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid e-mail format: "%s".', $value),
            );
        }
    }

    public static function fromUserInput(string $raw): self
    {
        // Vstupy z formulářů normalizujeme zde (lowercase, trim).
        // Konstruktor hodnotu jen validuje a nemění – chrání invariant
        // „dvě instance se stejnou hodnotou jsou rovnocenné“.
        return new self(mb_strtolower(trim($raw)));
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
:::

`HashedPassword` má podobnou stavbu a jiný invariant – hodnotou je hash, ne heslo:

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/HashedPassword.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;

// Mapuje se přes #[ORM\Embedded], takže potřebuje atributy –
// stejně jako UserName o kus níž.
#[ORM\Embeddable]
final readonly class HashedPassword
{
    private function __construct(
        #[ORM\Column(length: 255)]
        public string $value,
    ) {}

    public static function fromPlainText(string $plain): self
    {
        if (strlen($plain) < 12) {
            throw new \InvalidArgumentException('Password must be at least 12 characters');
        }

        return new self(password_hash($plain, PASSWORD_DEFAULT));
    }

    /** Obnova z uloženého hashe (např. v mapperu) – hash se znovu nehashuje. */
    public static function fromHash(string $hash): self
    {
        return new self($hash);
    }

    public function matches(string $plain): bool
    {
        return password_verify($plain, $this->value);
    }
}
:::

Konstruktor je tu privátní záměrně. `new HashedPassword($plain)` by uložil heslo
v otevřené podobě a nic by se nestalo. Dvě pojmenované továrny ten omyl vylučují.
:::

:::callout{type="warn"}
### Limity `FILTER_VALIDATE_EMAIL` {#email-validate-limits-heading}

PHP `FILTER_VALIDATE_EMAIL` ověřuje syntaxi `addr-spec` podle RFC 822, bez komentářů
a zalamování bílých znaků.
Drobnosti, které je dobré znát:

- **Odmítá i některé technicky platné adresy** – `a@b` (doména bez tečky,
  např. `user@localhost`) neprojde, přestože RFC ji připouští.
- **Nepouští IDN domény** (`uživatel@české-domény.cz`)
  bez explicitního převodu přes `idn_to_ascii()`.
- **Neověřuje existenci schránky.** Validní syntaxe ≠ doručitelná adresa.

Doménová vrstva tedy validuje jen **syntaxi**. Pravdivost potvrdí až
e-mail s ověřovacím odkazem (out-of-band proces), který v doméně modeluje
agregát `EmailVerification` nebo událost `EmailVerificationRequested`.
Pro pokročilejší syntaktickou validaci existuje knihovna
[`egulias/email-validator`](https://github.com/egulias/EmailValidator),
o kterou se opírá omezení `Assert\Email` Symfony Validatoru v režimu `strict`.
:::

:::callout{type="pattern"}
### Příklad: hodnotový objekt UserName s vlastními invarianty {#user-name-vo-heading}

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/UserName.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class UserName
{
    public const MIN_LENGTH = 2;
    public const MAX_LENGTH = 100;

    #[ORM\Column(type: 'string', length: self::MAX_LENGTH)]
    public string $value;

    public function __construct(string $value)
    {
        $trimmed = trim($value);
        $length = mb_strlen($trimmed);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'Name must be %d to %d characters long, got %d.',
                self::MIN_LENGTH,
                self::MAX_LENGTH,
                $length,
            ));
        }

        $this->value = $trimmed;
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
:::
:::

`UserName` ukazuje, co hodnotový objekt přináší: invariant „jméno není prázdné
a má rozumnou délku“ vynucuje typ. Volající kód nemá šanci vložit prázdný
string. Pokud by to zkusil, dostane výjimku v konstruktoru, ne až v repozitáři.
`#[ORM\Embeddable]` říká Doctrine, že VO se ukládá do sloupců tabulky vlastníka
(žádná samostatná tabulka pro VO).

Třetí typ hodnotového objektu je identita agregátu. Generuje se v aplikaci,
ne v databázi, takže handler zná ID ještě před uložením:

:::callout{type="pattern"}
### Příklad: UserId s generováním přes symfony/uid {#user-id-vo-heading}

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/UserId.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

final readonly class UserId
{
    public function __construct(
        public string $value,
    ) {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid UserId: "%s".', $value),
            );
        }
    }

    public static function generate(): self
    {
        return new self((string) Uuid::v7());
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    // Doctrine skládá klíč identity mapy přes implode() nad identifikátorem.
    // Bez __toString() padne už persist().
    public function __toString(): string
    {
        return $this->value;
    }
}
:::
:::

`Uuid::v7()` z balíčku `symfony/uid` vrací časově řaditelné UUID, vhodné
jako primární klíč (sekvenční zápisy nedrobí B-tree index). Stejný vzor platí
pro `OrderId` nebo `PaymentId`; hodnotu vždy zpřístupňuje public readonly
property `$value`, žádná metoda `value()`.

### Property hooks a asymetrická viditelnost {#php84-vo-zapis}

Symfony 8 vyžaduje PHP 8.4, takže hodnotový objekt lze zapsat i jinak než přes
`readonly`. Průvodce u něj přesto zůstává, a to ze dvou důvodů.

Asymetrická viditelnost (`public private(set) string $value`) nahrazuje dvojici
privátní vlastnost plus getter. Hodí se objektům s wither metodami, které si
uvnitř třídy potřebují hodnotu po `clone` přepsat. Pro hodnotový objekt je
`readonly` přísnější: po inicializaci zakazuje jakýkoli zápis, i zevnitř třídy,
takže neměnnost nestojí na disciplíně autora. Proto VO v celém průvodci zůstávají `final readonly`.

Property hooks svádějí přesunout validaci z konstruktoru do `set` hooku.
U hodnotového objektu se to nevyplatí. Hook nejde kombinovat s `readonly` (PHP
ohlásí „Hooked properties cannot be readonly“), takže by VO přišel o neměnnost.
Při hydrataci Doctrine zapisuje surovou hodnotu přes `ReflectionProperty::setRawValue()`
a hook obchází stejně jako konstruktor. Validace v hooku tedy nechrání nic, co by
nechránil konstruktor.

:::callout{type="warn"}
### Property hooks a Doctrine ORM {#property-hooks-orm-heading}

Doctrine ORM hooked properties podporuje od verze 3.4, se dvěma omezeními:
vlastnost musí mít backing property a nesmí být virtuální
[[3]](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/basic-mapping.html).
Zůstává past na dotazování: DQL i `findBy()` pracují s hodnotou uloženou ve
sloupci, ne s výstupem `get` hooku. Dotaz proto musí použít tvar, který
v databázi reálně leží. ORM 3.0 hooky ještě odmítalo úplně, takže na starším
minoru se stejný kód nerozběhne.
:::

## 10.05 Implementace repozitářů {#repositories}

Repozitář se v Symfony 8 dělí na dvojici: rozhraní v doméně + Doctrine implementace v infrastruktuře. Doménový kód se opírá pouze o rozhraní, výměna persistence se odehraje v jediném souboru:

:::callout{type="pattern"}
### Příklad: Implementace repozitáře v Symfony 8 {#repository-example-heading}

:::code{language="php" filename="src/UserManagement/Domain/Repository/UserRepository.php"}
<?php

declare(strict_types=1);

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

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\Repository;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineUserRepository implements UserRepository
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {}

    public function save(User $user): void
    {
        // Jen persist. Flush a commit vlastní doctrine_transaction middleware
        // command busu – repozitář transakci neřídí. Doménové události
        // (releaseEvents()) vyzvedne aplikační vrstva po flush(); co opouští
        // proces, jde přes Outbox Pattern (viz callouty níže).
        $this->em->persist($user);
    }

    public function findById(UserId $id): ?User
    {
        // Identifikátor se předává jako hodnotový objekt, ne jako řetězec:
        // custom typ převádí jen instanci UserId a na řetězec vyhodí
        // InvalidType (viz UserIdType v sekci o custom typech).
        return $this->em->find(User::class, $id);
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->em->getRepository(User::class)
            ->findOneBy(['email' => $email]);
    }
}
:::
:::

`DoctrineUserRepository` implementuje doménové rozhraní `UserRepository` přes Doctrine ORM.
`save()` jen zařadí agregát k uložení přes `persist()`; flush a commit provede
transakční middleware na command busu, takže jeden use case odpovídá jedné transakci.
Doménové události publikuje aplikační vrstva samostatným krokem až po `flush()`,
aby posluchači viděli zapsaný stav.

:::callout{type="warn"}
### Limit naivní publikace událostí {#event-dispatch-heading}

Nabízí se vypustit události hned po uložení agregátu: `releaseEvents()` a synchronní
`dispatch()` v handleru. Posluchačům ve stejném procesu to stačí, běží uvnitř téže
transakce. Potíž nastane, jakmile událost opouští proces. Dispatch před commitem ohlásí
okolí registraci, kterou rollback ještě může zrušit. Dispatch až po commitu zase událost
ztratí, když mezi oběma kroky proces spadne: OOM kill, deploy restart, výpadek brokera.
Agregát pak v databázi je, ale z pohledu ostatních kontextů se registrace neudála. Pro vývoj a méně
důležité události je to přijatelné. Jakmile na události závisí jiný Bounded Context
nebo platební tok, produkčním řešením je Outbox Pattern. Událost se zapíše do stejné
DB transakce jako agregát a samostatný worker ji doručí s retry. Detail v kapitole
[Outbox Pattern](/outbox-pattern).
:::

:::callout{type="warn"}
### Dvojí transakce: repozitář vs. middleware {#double-transaction-heading}

Nabízí se obalit tělo `save()` ještě vlastní transakcí přes
`wrapInTransaction()`. Pokud ale command bus
používá `doctrine_transaction` middleware (viz [aplikační služby](#application-services)),
vzniknou dvě vrstvy transakcí: middleware otevře vnější, repozitář vnitřní
přes savepoint. Commit point přestane být zřejmý a rollback vnitřní vrstvy
nezruší vnější zápisy. Transakci má řídit jediná vrstva. Doporučenou volbou
je middleware na command busu, který obalí celý handler, zavolá `flush()`
a commitne. Repozitář pak jen volá `persist()`, transakci ani flush neřídí.

S middlewarem se mění i okamžik commitu: `flush()` zapíše SQL, commit provede
až middleware po doběhnutí handleru. Synchronní dispatch v handleru tedy běží
uvnitř otevřené transakce. Posluchačům v témže procesu to nevadí, rollback vrátí
i jejich zápisy. Vedlejší efekty mimo proces (e-mail, broker) by ale reagovaly na
událost, která se nikdy nestala. Ty patří do [Outboxu](/outbox-pattern), kde se
událost commituje spolu s agregátem.

Doručení za commit posune stamp `DispatchAfterCurrentBusStamp`, pokud middleware
`dispatch_after_current_bus` stojí před `doctrine_transaction`
([rozbor](/zakladni-koncepty#aggregate-root-lifecycle)). Riziko ztráty události
při pádu procesu tím ale nezmizí.
:::

## 10.06 Persisted Object Pattern – oddělený persistence model {#persisted-object-pattern}

Doménová vrstva bez jediného kusu metadat o persistenci vyžaduje druhý objektový
model. Doménová třída zůstane POPO bez atributů, vedle ní v infrastrukturní vrstvě žije
samostatná persistence třída se všemi Doctrine atributy a mapper mezi nimi
překládá oběma směry. Průvodce pro tuto konstrukci používá název **Persisted
Object Pattern**; v literatuře se pro ni vžilo označení *persistence model*
a obecným rodičovským vzorem je Fowlerův *Data Mapper* (*PoEAA*, 2002)
[[4]](https://martinfowler.com/eaaCatalog/dataMapper.html).

Dva nejčastěji citovaní obhájci čisté domény jsou přitom proti. Vladimir Khorikov
označuje plnohodnotný persistence model za příliš drahý. Složitost roste s každou
asociací typu one-to-many a many-to-many. Navíc se ztrácí ORM change tracking, o který
se opírají spolehlivé doménové události
[[5]](https://enterprisecraftsmanship.com/posts/having-the-domain-model-separate-from-the-persistence-model/).
Matthias Noback nazývá oddělené entity „expensive and unnecessary form of
decoupling“ a doporučuje místo nich ORM entitu obohacenou o doménové metody,
invarianty a vlastní výjimky
[[6]](https://matthiasnoback.nl/2022/04/ddd-entities-and-orm-entities/). Jediný
scénář, který uznává, je vývoj návrhu agregátů nezávisle na schématu databáze.
Sám s ním podle svých slov zkušenost nemá a projekty s oddělenými entitami, o kterých
slyšel, takovou potřebu neměly.

Sekce v průvodci zůstává proto, že ukazuje, co taková separace stojí. Ukázka je
úplná, ať si tu cenu můžete spočítat sami.

:::callout{type="pattern"}
### Příklad: doména POPO + persistence model + mapper {#persisted-object-example-heading}

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (POPO – bez atributů)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\Model;

use App\SharedKernel\Domain\AggregateRoot;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;

final class User extends AggregateRoot
{
    private function __construct(
        public readonly UserId $id,
        private UserName $name,
        private Email $email,
        private readonly HashedPassword $hashedPassword,
        public readonly \DateTimeImmutable $createdAt,
    ) {}

    public static function register(/* ... */): self { /* ... */ }
    public static function reconstitute(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
        \DateTimeImmutable $createdAt,
    ): self {
        // Speciální factory pro mapper – obnovuje agregát z perzistovaného stavu
        // a žádnou doménovou událost nezaznamená.
        return new self($id, $name, $email, $hashedPassword, $createdAt);
    }

    // doménové operace ...
}
:::

:::code{language="php" filename="src/UserManagement/Infrastructure/Persistence/Doctrine/UserPersistenceModel.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\Persistence\Doctrine;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
class UserPersistenceModel
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    public string $id;

    #[ORM\Column(type: 'string', length: 100)]
    public string $name;

    #[ORM\Column(type: 'string', length: 255, unique: true)]
    public string $email;

    #[ORM\Column(type: 'string', length: 255)]
    public string $passwordHash;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    public int $version = 1;
}
:::

:::code{language="php" filename="src/UserManagement/Infrastructure/Persistence/Doctrine/UserMapper.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\Persistence\Doctrine;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;

final class UserMapper
{
    public function toDomain(UserPersistenceModel $row): User
    {
        return User::reconstitute(
            new UserId($row->id),
            new UserName($row->name),
            new Email($row->email),
            HashedPassword::fromHash($row->passwordHash),
            $row->createdAt,
        );
    }

    public function toPersistence(User $user): UserPersistenceModel
    {
        $model = new UserPersistenceModel();
        $model->id = $user->id->value;
        $model->name = (string) $user->name();
        $model->email = $user->email()->value;
        $model->passwordHash = $user->hashedPassword()->value;
        $model->createdAt = $user->createdAt;

        return $model;
    }
}
:::
:::

:::callout{type="note"}
### Cena čisté varianty {#persisted-object-tradeoffs-heading}

Persisted Object Pattern drží doménu úplně mimo ORM: nemá žádný atribut ani
`use Doctrine\…`. Cena:

- **2× kód.** Doménová třída + persistence model + mapper. Pro každý agregát.
- **Mapování VO ručně.** Custom typy z hlavní cesty zde nepoužijete; převod obstará
  mapper. U 5+ VO se kód mapperu rozrůstá.
- **Riziko driftu.** Když přibude pole v doméně, musí přibýt v persistence modelu
  i v mapperu. Překladač to nehlídá.
- **Optimistický zámek je řešení navíc.** `#[ORM\Version]` je v persistence modelu;
  doména `User` musí přijmout `version` jako parametr `reconstitute()`, nebo
  se spolehnout na infrastrukturu, že verzi sleduje sama.
- **Update vyžaduje find-and-copy.** `toPersistence()` výše vytváří novou instanci
  s `version = 1`, a to pro insert stačí. Při update musí repozitář nejprve načíst
  existující `UserPersistenceModel` a přepsat její pole; nová instance by
  kolidovala s primárním klíčem a vynulovala optimistický zámek.

Persisted Object se vyplatí **jen v kontextech, kde na oddělení skutečně
záleží** (Core Domain s vysokou hodnotou, dlouhodobá údržba, plán
na výměnu persistence). Pro většinu Bounded Contextů jsou atributy přijatelný kompromis.
:::

Ruční mapper je největší nákladová položka vzoru a od Symfony 7.4 na něj existuje
stabilní komponenta `symfony/object-mapper`
[[7]](https://symfony.com/doc/current/object_mapper.html). Atribut
`#[Map(target: UserPersistenceModel::class)]` popíše převod deklarativně,
`ObjectMapperInterface::map()` ho provede. Ruční kód pak zbude jen tam, kde se
tvar obou modelů rozchází, typicky u hodnotových objektů složených z více
sloupců. Riziko driftu tím ale nezmizí: komponenta přemapuje to, co jí popíšete,
a chybějící pole nenahlásí.

Další příklady průvodce zůstávají u atributů přímo na agregátech a Persisted Object
Pattern dál nerozvádějí. Principy jsou stejné, jen každý agregát potřebuje vlastní mapper.

## 10.07 Doctrine custom types pro Value Objects {#doctrine-custom-types}

Sekce [Implementace entit](#entities) deklaruje vlastnosti přímo typu `Email`
nebo `UserId`. Jejich hydrataci zajišťuje **Doctrine custom type**, konvertor
mezi databázovým primitivem a hodnotovým objektem.

:::callout{type="pattern"}
### Příklad: Doctrine custom type pro Email {#custom-type-example-heading}

:::code{language="php" filename="src/UserManagement/Infrastructure/Doctrine/Type/EmailType.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\Doctrine\Type;

use App\UserManagement\Domain\ValueObject\Email;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;

final class EmailType extends StringType
{
    public const NAME = 'email_vo';

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Email
    {
        if ($value === null) {
            return null;
        }

        return new Email((string) $value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }

        return $value instanceof Email ? $value->value : (string) $value;
    }

    /** @param array<string, mixed> $column */
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 255]);
    }
}
:::

`UserIdType` se registruje ve stejné konfiguraci. Výpis je celý kvůli detailu,
který se často přehlédne: na rozdíl od tolerantního `EmailType` musí převod
identifikátoru **selhat hlasitě**. Kdyby na neočekávaný vstup vracel `null`, dotaz
by tiše nic nenašel:

:::code{language="php" filename="src/UserManagement/Infrastructure/Doctrine/Type/UserIdType.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\Doctrine\Type;

use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\StringType;

final class UserIdType extends StringType
{
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?UserId
    {
        return $value === null ? null : UserId::fromString((string) $value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null || $value instanceof UserId) {
            return $value?->value;
        }

        throw InvalidType::new($value, self::class, ['null', UserId::class]);
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => 36, 'fixed' => true]);
    }
}
:::
:::

:::callout{type="pattern"}
### Registrace custom type v Symfony {#custom-type-registration-heading}

:::code{language="yaml" filename="config/packages/doctrine.yaml (výřez)"}
# Klíče se přilévají k `types:` z kapitoly o agregátech, kde už leží
# order_id, customer_id a product_id. Zápis `název: Třída` a
# `název: { class: Třída }` znamená totéž; míchat je v jednom souboru
# nevadí, nahradit jeden blok druhým ale znamená přijít o půlku typů.
doctrine:
    dbal:
        types:
            email_vo: App\UserManagement\Infrastructure\Doctrine\Type\EmailType
            user_id:  App\UserManagement\Infrastructure\Doctrine\Type\UserIdType
:::

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (použití typu)"}
// Atribut odkazuje na registrovaný typ jménem:
#[ORM\Column(type: 'email_vo', unique: true)]
private Email $email;
:::
:::

Proč oba typy nemají metodu `getName()`, vysvětluje [Návrh agregátu](/navrh-agregatu#symfony-doctrine).
Konstanta `NAME` je jen pojmenovaná reference, kterou lze v atributu `#[ORM\Column]`
použít místo řetězce. Bez `getSQLDeclaration()` by
délku sloupce diktoval rodičovský `StringType`.

XML mapping (`User.orm.xml`) dokáže totéž bez atributů ve třídě, doménu od ORM
ale neoddělí, jen přesune metadata do jiného formátu. Po odstranění annotation
a YAML driveru v ORM 3 zbývá vedle atributů jen XML a málo používané PHP mapování
[[8]](https://github.com/doctrine/orm/blob/3.7.x/UPGRADE.md). Nástroje kolem
Doctrine obě varianty obsluhují hůř než atributy. Kdo chce striktní oddělení, najde řešení
v sekci [Persisted Object Pattern](#persisted-object-pattern).

:::callout{type="note"}
### Kdy se bez custom type obejdete

Custom type je v tomto průvodci výchozí cesta: entita pracuje přímo s VO,
bez re-konstrukce v getterech. Primitivní ukládání (string vlastnost, getter
vrací `new Email($this->email)`) ušetří jednu třídu na typ. Hodí se pro prototyp
nebo první kontakt s DDD; s rostoucím počtem VO se vyplatí přejít na custom typy.
:::

## 10.08 Enums pro stavové typy {#php-enums}

Stav objednávky, role uživatele, priorita úkolu. Konečné množiny hodnot, které se dřív modelovaly konstantami ve třídě,
mají nativní typ: enum. Překlep v názvu case odhalí statická analýza, neznámou hodnotu odmítne typová kontrola za běhu.

:::callout{type="pattern"}
### Příklad: Backed enum pro stav objednávky {#enum-example-heading}

:::code{language="php" filename="src/Ordering/Domain/ValueObject/OrderStatus.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\ValueObject;

enum OrderStatus: string
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /**
     * Vrátí stavy, do kterých je možné z aktuálního stavu přejít.
     *
     * @return self[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Paid, self::Cancelled],
            self::Paid => [self::Shipped, self::Cancelled],
            // Odeslanou zásilku storno nevrátí; od tohoto bodu se situace
            // řeší kompenzací v sáze, ne přechodem agregátu.
            self::Shipped => [self::Delivered],
            self::Delivered => [],
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
:::
:::

:::callout{type="pattern"}
### Příklad: Použití enum v doménové entitě {#enum-usage-heading}

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (alternativa: transitionTo)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Event\OrderStatusChanged;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\SharedKernel\Domain\AggregateRoot;

final class Order extends AggregateRoot
{
    private OrderStatus $status;
    private readonly \DateTimeImmutable $createdAt;

    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
    ) {
        $this->status = OrderStatus::Draft;
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function place(OrderId $id, CustomerId $customerId): self
    {
        $order = new self($id, $customerId);
        $order->record(new OrderPlaced($id, $customerId));

        return $order;
    }

    // Getter drží výřez krátký; kanonický Order čte stav přes
    // public private(set), viz kapitola Návrh agregátu.
    public function status(): OrderStatus
    {
        return $this->status;
    }

    public function transitionTo(OrderStatus $newStatus): void
    {
        if (!$this->status->canTransitionTo($newStatus)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                $newStatus->value,
            );
        }

        $oldStatus = $this->status;
        $this->status = $newStatus;

        $this->record(new OrderStatusChanged(
            $this->id,
            $oldStatus,
            $newStatus,
            new \DateTimeImmutable(),
        ));
    }
}
:::

:::code{language="php" filename="src/Ordering/Domain/Event/OrderStatusChanged.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;

final readonly class OrderStatusChanged
{
    public function __construct(
        public OrderId $orderId,
        public OrderStatus $from,
        public OrderStatus $to,
        public \DateTimeImmutable $occurredAt,
    ) {}
}
:::
:::

`transitionTo()` je **alternativa** k pojmenovaným přechodům, ne jejich doplněk. Kanonický agregát
z [Návrhu agregátu](/navrh-agregatu#references-by-id) používá `markPaid()`, `ship()`
a `cancel()`, protože každá operace nese vlastní invariant a vlastní událost.
`OrderPaid` říká víc než `OrderStatusChanged(Confirmed, Paid)`. Kdo si nechá obojí,
dostane dvě cesty do téhož stavu, které zaznamenají různé události: `markPaid()`
vydá `OrderPaid`, `transitionTo()` vydá `OrderStatusChanged`. Projekce, která
poslouchá jen jednu z nich, pak podle toho, kudy se šlo, změnu jednou vidí a jednou ne.

Obecný přechod se vyplatí tam, kde je stavů hodně, přechody jsou jednotvárné
a odlišné události by nic nepřinesly: workflow tiketu, stavy dokumentu ve schvalování.
Objednávka mezi takové případy nepatří.

:::callout{type="note"}
### Kdy použít enum a kdy plnohodnotný hodnotový objekt?

- **Enum** – pro jednoduché konečné stavy, kde hodnota je jedna z pevně daných variant: `OrderStatus`, `UserRole`, `TaskPriority`, `Currency`. Enums podporují metody, takže lze zapouzdřit i přechodovou logiku (viz `allowedTransitions()`).
- **Plnohodnotný hodnotový objekt (Value Object)** – pro typy s vlastní validací, formátováním nebo aritmetikou. Třeba `Money` (částka, měna, zaokrouhlování), `Email` (validace formátu), `Address` (více polí) nebo `DateRange` (interval s logikou překrývání).

Obecné pravidlo: typ s konečným, předem známým počtem hodnot a bez složité vnitřní logiky je enum. Libovolné hodnoty, validace nebo výpočty vedou k hodnotovému objektu.
:::

:::callout{type="warn"}
### Doctrine a PHP enums

Doctrine ORM podporuje PHP enums nativně. Stačí atribut
`#[ORM\Column(enumType: OrderStatus::class)]` na vlastnosti a ORM pak hodnotu
mezi enumem a databázovým sloupcem převádí sám. U backed enumu se ukládá backing
value (`string` nebo `int`).
:::

:::callout{type="note"}
### Kdy sáhnout po symfony/workflow {#workflow-note-heading}

Ruční automat v enumu není jediná možnost. Symfony nabízí komponentu Workflow.
Ta přidává vizualizaci stavového grafu (`workflow:dump` → Graphviz), guard eventy
napojené na služby (Voter, feature flag) a audit trail přechodů. Vyplatí se
u procesů s mnoha stavy, které potřebuje vidět i ne-vývojář. V doménovém modelu
bývá ruční automat čistší: komponenta zavádí do domény závislost na frameworku
a přesouvá přechodová pravidla z agregátu do YAML konfigurace. Enum s `match`
drží pravidla v doménovém kódu, vedle agregátu, který je vynucuje.
:::

## 10.09 Doménové služby (a kdy je *nepoužít*) {#domain-services}

Doménová služba zapouzdřuje pravidlo, které **přirozeně nepatří žádnému agregátu
ani hodnotovému objektu**. Typicky jde o operaci nad dvěma a více agregáty
(`MoneyTransferService` mezi dvěma účty) nebo o bezstavový výpočet s externím
vstupem: kurzovní převod, kalkulace daně podle jurisdikce.

**Před sáhnutím po doménové službě stojí vždy jedna otázka: nepatří to do agregátu?**
Pravidlo „lze platit jen potvrzenou objednávku“ je čistý invariant agregátu `Order`.
Jen `Order` zná svůj stav a jen on ho smí měnit. Doménová služba na tomtéž místě
je anti-vzor: oslabuje agregát a vede k anemickému modelu.

:::callout{type="anti"}
### Anti-vzor: doménová služba pro invariant jednoho agregátu {#anti-payment-service-heading}

:::code{language="php" filename="src/Ordering/Domain/Service/PaymentService.php (ANTI-VZOR)"}
<?php

// ANTI-VZOR: pravidlo „lze platit jen potvrzenou objednávku“ je invariant
// agregátu Order, ne odpovědnost externí služby.
final class PaymentService
{
    public function processPayment(Order $order, Money $amount, PaymentMethod $pm): Payment
    {
        if ($order->status() !== OrderStatus::Confirmed) {
            throw new \DomainException('Cannot process payment for a non-confirmed order');
        }

        return new Payment(PaymentId::generate(), $order->id, $amount, $pm);
    }
}
:::

Co se tu pokazilo:

- **Invariant uniká agregátu.** `Order` neví, že někdo kontroluje jeho stav
  zvenčí. Přibude-li stav `Refunded`, oprava míří do služby, ne do agregátu.
- **Anemický model.** Getter `status()` tu neslouží čtenáři, ale cizí třídě,
  která za `Order` rozhoduje o jeho vlastním přechodu.
- **Otevřená cesta k inkonzistenci.** Nikdo nezabrání druhé službě, aby
  obešla pravidlo a vytvořila `Payment` přímo.
:::

:::callout{type="pattern"}
### Správně: invariant uvnitř agregátu, factory metoda na výsledek {#payment-aggregate-heading}

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (alternativa: recordPayment)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\PaymentRecorded;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\Domain\ValueObject\PaymentId;
use App\Ordering\Domain\ValueObject\PaymentMethod;
use App\SharedKernel\Domain\AggregateRoot;
use App\SharedKernel\Domain\Money;

final class Order extends AggregateRoot
{
    // ... id, status, items, factory method `place()` viz dříve ...

    public function recordPayment(Money $amount, PaymentMethod $method): Payment
    {
        if ($this->status !== OrderStatus::Confirmed) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Paid->value,
            );
        }

        if (!$amount->equals($this->totalAmount())) {
            // Přiznaná zkratka – plný model zde hází pojmenovanou výjimku.
            throw new \DomainException('Payment amount does not match order total.');
        }

        $this->status = OrderStatus::Paid;

        $payment = Payment::forOrder($this->id, $amount, $method);

        $this->record(new PaymentRecorded($this->id, $payment->id(), $amount));

        return $payment;
    }
}
:::
:::

`Order::recordPayment()` zapouzdřuje **pravidlo i přechod stavu** uvnitř agregátu.
Jediný způsob, jak pro objednávku vytvořit `Payment`, vede přes tuto metodu.

Ukázka je ilustrativní varianta k `markPaid()` z [Návrhu agregátu](/navrh-agregatu#references-by-id)
a stojí na čtyřech třídách, které kniha dál nerozvádí: `Payment`, `PaymentId`,
`PaymentMethod` a `PaymentRecorded`. Kanonický model platbu jako samostatný agregát
nemodeluje; má ji v kontextu `Payment` za hranicí, kam se posílá příkaz. Do projektu
podle knihy proto patří `markPaid()`; tento výpis ukazuje jen alternativu, kde platba
vzniká uvnitř objednávky. Invariant „platit lze jen potvrzenou objednávku“ tak vynucuje
agregát sám, ne naděje, že někdo zavolá správnou službu. Aplikační handler pak má jen
koordinační roli. Pojmy command a handler vysvětluje
[sekce o aplikačních službách](#application-services), podrobně kapitola [CQRS](/cqrs):

:::callout{type="pattern"}
### Aplikační handler nad agregátem {#payment-handler-heading}

:::code{language="php" filename="src/Ordering/Application/Handler/RecordPaymentHandler.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Handler;

use App\Ordering\Application\Command\RecordPayment;
use App\Ordering\Domain\Repository\OrderRepository;
use App\Ordering\Domain\Repository\PaymentRepository;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\PaymentMethod;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class RecordPaymentHandler
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly PaymentRepository $payments,
    ) {}

    public function __invoke(RecordPayment $cmd): void
    {
        $order = $this->orders->get(OrderId::fromString($cmd->orderId));

        $payment = $order->recordPayment(
            new Money($cmd->amountInCents, Currency::from($cmd->currency)),
            PaymentMethod::from($cmd->method),
        );

        $this->orders->save($order);
        $this->payments->save($payment);
    }
}
:::
:::

Handler zapisuje dva agregáty v jedné transakci. Je to odchylka od vodítka
[jeden agregát na transakci](/navrh-agregatu#transactional-consistency) a žádná
z Vernonových [výjimek](/navrh-agregatu#breaking-the-rule) ji nekryje. Rozpad na dvě
transakce by sice připustil zaplacenou objednávku bez platby, jenže invariant sdílený
dvěma agregáty je podle Khononova signál, že hranice mezi `Order` a `Payment` stojí
jinde. Ukázka odchylku drží kvůli jednoduchosti; kanonický model proto platbu nechává
v kontextu `Payment` a objednávce posílá jen `markPaid()`. Alternativou uvnitř
jednoho kontextu je eventual consistency: `Order` zaznamená
`PaymentRecorded` a `Payment` vzniká až v reakci na událost. Cena je okno, kdy
platba ještě neexistuje, a nutnost kompenzace při selhání.

:::callout{type="note"}
### Kdy doménová služba *opravdu* dává smysl {#kdy-domain-service-heading}

Doménová služba je správná volba ve třech přesně vymezených případech:

- **Operace nad 2+ agregáty.** Klasický `MoneyTransferService::transfer($from, $to, $amount)`.
  Pravidlo „součet zůstatků je konstantní“ se týká dvou účtů a nepatří jednomu
  ani druhému. Služba mění oba účty. Uložit je jednou transakcí je vědomé porušení
  vodítka [jeden agregát na transakci](/navrh-agregatu#transactional-consistency);
  bez [výjimky](/navrh-agregatu#breaking-the-rule) převod rozloží sága (viz
  [Doplňující taktické vzory](/mene-zname-vzory#ds-priklad)).
- **Bezstavový výpočet s externí znalostí.** Daňová sazba podle jurisdikce a typu
  zboží, převod měn podle aktuálního kurzu. Logika je čistě doménová, ale
  vstupy přicházejí zvenčí.
- **Generická doménová operace bez přirozeného vlastníka.** „Vyčisti expirované
  rezervace starší než X dnů“. Akce nad množinou agregátů, kde žádný z nich
  není přirozený vlastník pravidla.

Ve všech ostatních případech patří pravidlo do agregátu, hodnotového objektu nebo
specifikace ([Specification Pattern](#specification-pattern)).
:::

## 10.10 Specification Pattern {#specification-pattern}

Specification Pattern (Eric Evans, *DDD*, kap. 9) zapouzdřuje doménové pravidlo
do samostatného objektu s metodou `isSatisfiedBy()`. Pravidlo „objednávka
je způsobilá k expedici“ pak existuje na jednom místě. Táž specifikace slouží
validaci v agregátu, filtrování kolekcí i výběru v repozitáři. Malá pravidla se
skládají kombinátory `and()`, `or()` a `not()` do složitějších, bez kopírování
podmínek po kódu.

Plný výklad včetně implementace v PHP, kombinátorů a napojení na Doctrine
najdete v sekci
[Specification Pattern](/mene-zname-vzory#specification)
kapitoly Doplňující taktické vzory.

## 10.11 Implementace doménových událostí {#domain-events}

Doménová událost je fakt minulého času: registrace proběhla, platba byla zaznamenána. Kód ji v Symfony 8 modeluje jako neměnnou PHP třídu, kterou agregát zaznamená při změně stavu:

:::callout{type="pattern"}
### Příklad: Implementace doménové události v Symfony 8 {#domain-event-example-heading}

:::code{language="php" filename="src/UserManagement/Domain/Event/UserRegistered.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\Event;

use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\UserId;

final readonly class UserRegistered
{
    public string $userId;
    public string $email;

    public function __construct(
        UserId $userId,
        Email $email,
        public \DateTimeImmutable $occurredAt,
    ) {
        // Událost nese primitivy – serializuje se bez závislosti na VO třídách.
        $this->userId = $userId->value;
        $this->email = $email->value;
    }
}
:::
:::

`UserRegistered` nese minimum potřebné pro obnovu kontextu: ID uživatele, e-mail a čas registrace.
Na rozdíl od událostí objednávky, které nesou hodnotové objekty (viz
[Návrh agregátu](/navrh-agregatu#references-by-id)), jsou to primitivy. Událost odebírá
i kontext Identity ([Autorizace v DDD](/autorizace-v-ddd)), a proto má tvar
integrační události.
Listenery i externí konzumenti z těchto tří hodnot poskládají reakci, aniž by sahali zpět do `UserRepository`.
Konstruktor odpovídá volání `record(new UserRegistered(...))` ve factory
`User::register()` v sekci [Implementace entit](#entities).

:::callout{type="note"}
### Symfony EventDispatcher vs. Messenger pro doménové události {#dispatcher-vs-messenger-heading}

Symfony nabízí dva mechanismy pro „něco se stalo“:

- **EventDispatcher** (`EventDispatcherInterface`) – synchronní,
  in-process. Listenery se provedou okamžitě v témž PHP požadavku, ve sdíleném
  paměťovém prostoru. Bez serializace, bez síťové cesty tam a zpět.
- **Messenger** (`MessageBusInterface`) – může být synchronní i asynchronní.
  Podporuje transporty (RabbitMQ, Redis, databáze přes Doctrine), retry strategii
  a serializaci zprávy. Příjemce může běžet v jiném procesu i na jiném serveru.
  Transport lze určit atributem `#[AsMessage(transport: 'async_events')]` přímo na třídě
  zprávy; konfigurace `framework.messenger.routing` má nad atributem přednost,
  takže per-environment override zůstává možný
  [[9]](https://symfony.com/doc/current/messenger.html).

**Volba podle role příjemce:**

- **Posluchači uvnitř kontextu** (read model téhož kontextu, audit log,
  invalidace cache) → synchronní `event.bus` v Messengeru. Posluchač běží
  v témž požadavku a pod middlewarem `doctrine_transaction` i v téže transakci.
  Takto události odesílá [handler registrace](#command-handler-example-heading).
- **Komunikace přes hranici kontextu** (událost zpracuje jiný kontext nebo
  služba) → Messenger s asynchronním transportem. Zpráva dorazí do brokera
  a jiný kontext si ji odebere. Spolehlivé doručení zajišťuje v produkci
  [Outbox Pattern](/outbox-pattern).
- **Technické háčky frameworku** (kernel eventy, události Security a formulářů)
  patří EventDispatcheru. Doménové události jím neprocházejí.

Jedna sběrnice pro doménové události má praktický důvod. Přesun posluchače
ze synchronního zpracování na asynchronní je pak změna routingu v konfiguraci,
ne přepis kódu. Asynchronní transport ovšem něco stojí: serializaci každé zprávy,
ztrátu společné transakce a správu transportů navíc. O transportu proto rozhoduje
hranice, kterou událost překračuje, ne hypotetická budoucí potřeba.
:::

:::callout{type="warn"}
### Proč ne Doctrine lifecycle listener {#doctrine-listener-heading}

Třetí cesta, kterou v Symfony projektech potkáte často: Doctrine listener
(`#[AsDoctrineListener]`) na `onFlush` nebo `postFlush`, který si sám vybere
agregáty a vypustí jejich události. Vypadá to jako úspora: aplikační vrstva o publikaci nemusí vědět.
Obě události ale mají omezení, která se projeví až v provozu.

V `onFlush` už Doctrine spočítal changesety, takže samotný `persist()` nového
objektu se do právě probíhajícího flushe nepromítne; dovolat se musí
`UnitOfWork::computeChangeSet()`, respektive `recomputeSingleEntityChangeSet()`.
V `postFlush` zase nelze bezpečně zavolat `flush()`; rekurze do právě
dokončeného flushe končí nedefinovaným chováním. Publikace událostí se tak
ocitá v kódu, který má nejtěsnější vazbu na vnitřnosti ORM a nejhůř se testuje.
Obě omezení popisuje dokumentace Doctrine
[[10]](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/events.html).
Explicitní dispatch v aplikační vrstvě (nebo Outbox) je proto v tomto průvodci
výchozí volba.
:::

## 10.12 Strategie zpracování chyb v DDD {#error-handling}

V DDD se výjimky liší podle vrstvy, ve které vznikají. Každá vrstva
má jiné odpovědnosti a jiný typ chyb:

:::callout{type="note"}
### Typy výjimek podle vrstvy {#exception-types-heading}

- **Doménové výjimky** – porušení doménových pravidel a invariantů.
  Vyhazuje je doménový model (entity, agregáty, value objects).
  Příklady: `InvalidOrderStateTransitionException`,
  `InsufficientFundsException`, `DuplicateEmailException`.
  Patří sem i `OrderNotFoundException`: chybějící agregát je chyba v jazyce
  domény, výjimka proto leží v `Domain\Exception` a hází ji repozitář z `get()`.
- **Aplikační výjimky** – chyby use case, které neporušují doménové pravidlo:
  neplatný vstup commandu nebo chybějící oprávnění. Vznikají v handlerech
  a v middleware sběrnice.
  Příklad: `ValidationFailedException` z middlewaru `validation`.
- **Infrastrukturní výjimky** – technické chyby (databáze, síť, souborový systém).
  Vznikají v infrastrukturní vrstvě a zachytává je aplikační vrstva.
  Příklady: `ConnectionException`, `TimeoutException`.
:::

:::callout{type="pattern"}
### Příklad: Vlastní doménová výjimka {#custom-exception-heading}

:::code{language="php" filename="src/Ordering/Domain/Exception/InvalidOrderStateTransitionException.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Exception;

/**
 * Výjimka vyhazovaná při porušení pravidel přechodu stavu objednávky.
 */
final class InvalidOrderStateTransitionException extends \DomainException
{
    public static function cannotTransition(string $from, string $to): self
    {
        return new self(sprintf(
            'Cannot transition from "%s" to "%s".',
            $from,
            $to,
        ));
    }

    /** Ne každé porušení je přechod – přidání položky mimo Draft také ne. */
    public static function notAllowedInState(string $operation, string $state): self
    {
        return new self(sprintf(
            'Operation "%s" is not allowed in state "%s".',
            $operation,
            $state,
        ));
    }
}
:::

Ve stejném duchu vznikají ostatní doménové výjimky, které kniha používá. Všechny dědí
z `\DomainException` a pojmenovaná továrna nese formulaci chyby, aby se text hlášky
neopakoval na každém `throw`:

:::code{language="php" filename="src/Ordering/Domain/Exception/EmptyOrderException.php + OrderNotFoundException.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Exception;

use App\Ordering\Domain\ValueObject\OrderId;

final class EmptyOrderException extends \DomainException
{
    public static function cannotConfirm(): self
    {
        return new self('Cannot confirm an order without items.');
    }

    public static function cannotBePlaced(): self
    {
        return new self('Order must contain at least one item.');
    }

    public static function hasNoItems(): self
    {
        return new self('Cannot compute the total of an order without items.');
    }
}

final class OrderNotFoundException extends \DomainException
{
    public static function withId(OrderId $id): self
    {
        return new self(sprintf('Order "%s" not found.', $id->value));
    }
}
:::

`UserManagement` má vlastní rodinu se stejnou stavbou. `DuplicateEmailException`
s továrnou `with(Email $email)` je definovaná
[u handleru registrace](#duplicate-email-exception-heading). Zbylé dvě chrání
aktivaci účtu a obě mají továrnu `forUser(UserId $id)`:

:::code{language="php" filename="src/UserManagement/Domain/Exception/UserAlreadyActivatedException.php + InvalidVerificationTokenException.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\Exception;

use App\UserManagement\Domain\ValueObject\UserId;

final class UserAlreadyActivatedException extends \DomainException
{
    public static function forUser(UserId $id): self
    {
        return new self(sprintf('User "%s" is already activated.', $id->value));
    }
}

// --- src/UserManagement/Domain/Exception/InvalidVerificationTokenException.php ---

final class InvalidVerificationTokenException extends \DomainException
{
    public static function forUser(UserId $id): self
    {
        return new self(sprintf('Verification token for user "%s" does not match.', $id->value));
    }
}
:::

Kanonický `User` z této kapitoly aktivaci nemá. Obě výjimky použije až rozšířený
aktivační model s `VerificationToken` v kapitolách
[Migrace z CRUD na DDD](/migrace-z-crud) a [Anti-vzory a typické chyby](/anti-vzory).
:::

:::callout{type="warn"}
### Doporučení pro výjimky v DDD

- **Vlastní bázová třída nebo marker interface na kontext** (`UserManagementException`) umožní chytit „všechny doménové chyby tohoto kontextu“ jedním `catch`. SPL `\DomainException` je potomek `\LogicException`, tedy podle sémantiky SPL chyba programátora, ne očekávaný běhový stav; ukázky v tomto průvodci z něj dědí jako přiznanou zkratku.
- **Statické factory metody** (`cannotTransition()`) drží vytváření výjimek čitelné a konzistentní.
- **Infrastrukturní výjimky se do doménové vrstvy nepropagují.** Repozitář je zachytí a přeloží na doménové.
- Překlad doménové výjimky na HTTP odpověď (400, 404, 409) patří na jedno místo. Kontroler ho zvládne u jednoho use case; napříč aplikací se vyplatí `ExceptionListener` nebo atribut `#[WithHttpStatus]` na doménové výjimce. Rozbor v [sekci o kontrolerech](#controllers).
:::

## 10.13 Implementace aplikačních služeb {#application-services}

Trojice command, handler a bus se zde objevuje poprvé, proto krátce k pojmům.
**Command** je neměnný objekt popisující záměr:
„zaregistruj uživatele s tímto jménem a e-mailem“. Nemá chování, nese jen data
use case. **Handler** je třída, která command vykoná: načte agregáty, zavolá
doménovou metodu, uloží výsledek.

**Command bus** oba spojuje. Volající předá command busu (`MessageBusInterface`
ze Symfony Messenger) a ten najde příslušný handler podle typu zprávy. Mezi
dispatch a handler se navíc vkládají middleware: `validation` spustí Symfony
Validator nad commandem, `doctrine_transaction` obalí handler databázovou
transakcí.

Průvodce používá bus už zde, protože je to idiomatická Symfony cesta: kontroler
nezná handler, jen popis záměru. Stejný command lze později zpracovat asynchronně
bez zásahu do volajícího kódu. Plný výklad včetně oddělených busů pro commandy
a queries přináší kapitola [CQRS](/cqrs).

Aplikační služba má tedy v Symfony 8 podobu command nebo query handleru. Načte agregáty přes repozitář,
zavolá doménovou metodu a zapíše výsledek; žádná doménová pravidla v ní nežijí:

:::callout{type="pattern"}
### Příklad: Implementace command handleru v Symfony 8 {#command-handler-example-heading}

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUser.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegisterUser
{
    public function __construct(
        // Trim je tu schválně: UserName si vstup ořízne, takže bez něj
        // by „  a  “ prošlo délkovou kontrolou a spadlo až v hodnotovém
        // objektu jako 500. HTML formulář to maskuje, protože TextType
        // trimuje sám – JSON endpoint ne.
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(min: 2, max: 100, normalizer: 'trim')]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
        public string $email,

        #[Assert\NotBlank]
        #[Assert\Length(min: 12)]
        public string $password,
    ) {}
}
:::

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUserHandler.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Command;

use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RegisterUserHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $em,
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}

    public function __invoke(RegisterUser $command): void
    {
        $email = Email::fromUserInput($command->email);

        $user = User::register(
            UserId::generate(),
            new UserName($command->name),
            $email,
            HashedPassword::fromPlainText($command->password),
        );

        try {
            $this->userRepository->save($user);
            // Explicitní flush kvůli unique constraintu: middleware
            // doctrine_transaction flushuje až po návratu handleru a porušení
            // constraintu by vybublalo mimo tento try/catch. Commit dál
            // řídí middleware.
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Spoléháme na DB unique constraint na sloupci `email`. Aplikační check
            // přes findByEmail() je vůči souběžným registracím nedostatečný (TOCTOU
            // race – dvě paralelní volání obě projdou check a obě uloží).
            throw DuplicateEmailException::with($email, $e);
        }

        // Bez tohoto kroku zůstane UserRegistered ležet v agregátu a nikdo
        // se o registraci nedozví – ani posluchač, který zakládá přihlašovací
        // záznam. Uživatel se pak nemůže přihlásit a nic přitom nespadne.
        foreach ($user->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::
:::

:::callout{type="warn"}
### Race condition v naivní variantě s `findByEmail()` {#register-race-heading}

Naivní handler zjišťuje unikátnost přes `findByEmail()` před `save()`.
To je **TOCTOU race**: dvě paralelní registrace se stejným e-mailem obě projdou kontrolou (databáze ještě neviděla zápis
té druhé) a obě se úspěšně uloží. Vzniknou dva uživatelé se stejným e-mailem.

Bezpečné řešení má dvě vrstvy:

- **DB unique constraint** na sloupci `email`. Druhý INSERT
  vyhodí `UniqueConstraintViolationException`. Jako jediná vrstva
  garantuje unikátnost i při souběžných requestech.
- **Překlad na doménovou výjimku** v command handleru, aby kontroler infrastrukturní
  typy znát nemusel. Repozitář to v této podobě nezvládne, protože jeho `save()`
  jen volá `persist()`. Handler proto vědomě importuje `EntityManagerInterface`
  i výjimku z DBAL. Je to pragmatický ústupek od
  [Dependency Rule](/architektonicke-styly#clean), který si vynutil explicitní flush.

Explicitní `flush()` v handleru má konkrétní důvod: databázový constraint se
vyhodnotí až při flushi (viz [dvojí transakce](#double-transaction-heading)). Má-li se infrastrukturní výjimka přeložit
na doménovou ještě v handleru, musí flush proběhnout uvnitř jeho `try` bloku.
Middleware pak při commitu už jen potvrdí zapsané SQL.

Aplikační check přes `findByEmail()` můžete ponechat *navíc* pro hezčí
chybovou hlášku v běžném (ne-souběžném) případu, ale **nikdy jako jedinou ochranu**.
:::

:::callout{type="pattern"}
### Příklad: doménová výjimka s factory metodou {#duplicate-email-exception-heading}

:::code{language="php" filename="src/UserManagement/Domain/Exception/DuplicateEmailException.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\Exception;

use App\UserManagement\Domain\ValueObject\Email;

final class DuplicateEmailException extends \DomainException
{
    public static function with(Email $email, ?\Throwable $previous = null): self
    {
        return new self(
            sprintf('User with e-mail "%s" already exists.', $email->value),
            previous: $previous,
        );
    }
}
:::
:::

:::callout{type="pattern"}
### Příklad: Implementace query handleru v Symfony 8 {#query-handler-example-heading}

:::code{language="php" filename="src/UserManagement/Profile/Query/GetUserProfile.php + UserProfile.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\Query;

final readonly class GetUserProfile
{
    public function __construct(
        public string $userId,
    ) {}
}

// Vlastní soubor – PSR-4 by druhou třídu v GetUserProfile.php nenašel.
// Odpověď dotazu: hodnotové objekty ani agregát ven nepouštíme,
// šablona ani API by s nimi neuměly nic užitečného udělat.
final readonly class UserProfile
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public \DateTimeImmutable $createdAt,
    ) {}
}
:::

:::code{language="php" filename="src/UserManagement/Profile/Query/GetUserProfileHandler.php (verze nad agregátem)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\Query;

use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\UserId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class GetUserProfileHandler
{
    public function __construct(
        private UserRepository $userRepository,
    ) {}

    public function __invoke(GetUserProfile $query): ?UserProfile
    {
        $user = $this->userRepository->findById(new UserId($query->userId));

        if ($user === null) {
            return null;
        }

        return new UserProfile(
            id: $user->id->value,
            name: $user->name()->value,
            email: $user->email()->value,
            createdAt: $user->createdAt,
        );
    }
}
:::
:::

`RegisterUserHandler` a `GetUserProfileHandler` jsou aplikační služby (command a query handlery).
Koordinují use case a delegují doménovou logiku na entitu nebo doménovou službu.

Čtení zde vede přes repozitář agregátu, tedy přes write model. Pro čtyři pole to stačí
a zbytečnou vrstvu to nepřidává. Jakmile profil začne zobrazovat počet objednávek nebo
úroveň členství, přestane to vycházet: data leží v jiných kontextech a agregát je nemá
odkud vzít. Tou hranicí se zabývá [kapitola o CQRS](/cqrs#query-handler-example-heading),
kde `GetUserProfileHandler` čte z vlastního read repozitáře a vrací bohatší
`UserProfileViewModel`.

:::callout{type="note"}
### Kde validovat: Symfony Validator vs. doménová validace {#validace-kde-heading}

V DDD existují dva druhy validace, každý na jiné vrstvě:

- **Symfony Validator (aplikační vrstva)** – validace vstupních dat
  na úrovni Commands a Queries: formát e-mailu, délka jména, povinná pole.
  Atributy `#[Assert\Email]`, `#[Assert\NotBlank]` patří přímo
  na command třídy. Tato validace chrání doménovou vrstvu před neplatnými vstupy.
- **Doménová validace (doménová vrstva)** – doménová pravidla, která vynucují
  entity, agregáty a value objects: „uživatel s tímto e-mailem již existuje“,
  „objednávku nelze potvrdit bez položek“. Je součástí doménového modelu
  a na Symfony Validatoru nesmí záviset.

**Pravidlo:** formát vynucuje hodnotový objekt vždy, je to jeho invariant.
Symfony Validator tutéž kontrolu opakuje na hraně aplikace, aby neplatný vstup
skončil srozumitelnou chybovou zprávou, ne doménovou výjimkou. Pořadí obou kontrol
má viditelný důsledek: validátor běží nad surovým řetězcem z requestu, tedy **před**
`Email::fromUserInput()`. Adresa s mezerami na krajích proto skončí na 422, ne na 409; normalizace
se k ní nedostane. Sémantická
pravidla („uživatel s tímto e-mailem již existuje“) patří výhradně doménové vrstvě.

Dvojí kontrola formátu není redundance zadarmo: obě strany musí být zajedno.
`Assert\Email` má výchozí režim `html5`, který je volnější než `strict`; režim
`strict` vyžaduje balíček `egulias/email-validator`. Command s `html5` a VO
s `FILTER_VALIDATE_EMAIL` proto propustí jinou množinu adres a rozdíl se projeví
až doménovou výjimkou místo validační hlášky. Command `RegisterUser` výše volí
`strict` právě proto.

Kolik validace patří na hranu aplikace, je zároveň otevřený spor. Zastánci
always-valid modelu argumentují, že agregát nesmí existovat v neplatném stavu
a validace na hraně je jen lepší UX. Druhý tábor připouští dočasně neplatný
model a validaci soustřeďuje do jednoho kroku před uložením. Průvodce drží
první variantu.
:::

## 10.14 Implementace kontrolerů {#controllers}

Kontroler je adaptér mezi HTTP a aplikační vrstvou. Smí: validovat formát vstupu,
transformovat ho na command/query, dispatchovat, přeložit doménovou výjimku
na HTTP odpověď. Nesmí: nést doménová pravidla, volat repozitáře přímo,
manipulovat s agregáty.

Symfony k tomu nabízí `#[MapRequestPayload]`: deserializuje a validuje JSON
požadavek přímo do typového commandu. Pro klasické HTML formuláře existuje
varianta `#[MapRequestPayload(acceptFormat: 'form')]` nebo Symfony Form.

:::callout{type="pattern"}
### Příklad: kontroler s MapRequestPayload (JSON API) {#controller-example-heading}

Kontroler je JSON protějšek HTML formuláře z [kapitoly o CQRS](/cqrs#buses-example-heading). Oba posílají tentýž command, liší se jen tím, jak čtou vstup a co vracejí. Proto mají různá jména a mohou v projektu existovat vedle sebe.


:::code{language="php" filename="src/UserManagement/Registration/Controller/RegistrationApiController.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Controller;

use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Registration\Command\RegisterUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationApiController
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {}

    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function register(
        #[MapRequestPayload] RegisterUser $command,
    ): Response {
        try {
            $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $e) {
            foreach ($e->getWrappedExceptions() as $wrapped) {
                if ($wrapped instanceof DuplicateEmailException) {
                    return new JsonResponse(
                        ['error' => $wrapped->getMessage()],
                        Response::HTTP_CONFLICT,
                    );
                }
            }

            throw $e;
        }

        return new JsonResponse(['status' => 'created'], Response::HTTP_CREATED);
    }
}
:::
:::

`MapRequestPayload` převezme deserializaci, validaci přes Symfony Validator
(atributy `#[Assert\…]` na commandu) i překlad chyby validace na HTTP 422.
Kontroler tak má jen tři odpovědnosti: dispatch, mapování doménových výjimek
na HTTP, návrat odpovědi.

:::callout{type="warn"}
### Messenger balí výjimky {#handler-failed-exception-heading}

Častá past: `catch (DuplicateEmailException)` kolem `dispatch()` nikdy nechytí
nic. Synchronní Messenger každou výjimku z handleru zabalí do
`HandlerFailedException`, takže se původní typ na catch blok nepropaguje. Zabalené
výjimky zpřístupňuje `getWrappedExceptions()`; je jich pole, protože jedna
zpráva může mít víc handlerů. Kontroler proto chytá obálku, projde zabalené
výjimky a na známé doménové typy reaguje HTTP odpovědí. Vše ostatní pošle dál. Ticho po neznámé chybě
by maskovalo skutečné selhání. Kdo nechce iteraci
opakovat v každém kontroleru, napíše dekorátor command busu, který první
zabalenou výjimku rozbalí a vyhodí znovu. Ani `HandleTrait` výjimky
nerozbaluje. Vrací sice návratovou hodnotu handleru (z `HandledStamp`),
ale `HandlerFailedException` propouští zabalenou stejně jako přímý dispatch.
:::

:::callout{type="note"}
### Symfony Form patří nad command, ne nad entitu {#form-nad-commandem-heading}

Adresáře `Form/` ve [struktuře projektu](#project-structure) drží FormType
pro HTML formuláře. Rozhoduje hodnota `data_class`: formulář se váže
na command (DTO), nikdy na doménovou entitu. Form komponenta totiž nastavuje
vlastnosti napřímo a obchází factory metody i invarianty agregátu. Rozepsaný
formulář by držel `User` v nekonzistentním stavu. Tok je stejný jako u JSON
API: Form naplní `RegisterUser`, kontroler ho dispatchne, handler teprve
vytvoří agregát. U readonly commandu s povinnými parametry konstruktoru
`data_class` nefunguje. Bez předaných dat se Form pokusí zavolat `new RegisterUser()`
bez argumentů a skončí na `ArgumentCountError`. S předvyplněnou instancí zase
PropertyAccess do promovaných `readonly` vlastností nezapíše a vyhodí
`NoSuchPropertyException`. Formulář proto vrací pole a command z něj skládá
kontroler.

Má to jeden důsledek, který se často přehlédne: **bez `data_class` formulář constrainty
commandu nepřebírá.** Validace běží až na sběrnici, tedy po sestavení commandu. Prázdné
pole, které `TextType` mapuje na `null`, tak shodí konstruktor dřív, než se k validaci
dojde. V prohlížeči to zamaskuje HTML5 `required`, ale klient bez klientské validace
dostane 500. Formulář proto potřebuje vlastní `NotBlank` na každém poli, i když totéž
pravidlo nese command.
:::

:::callout{type="note"}
### Symfony idiomy: `#[AsAlias]` pro repozitáře {#symfony-idiomy-asalias}

Místo aliasování v `services.yaml` můžete použít atribut
`#[AsAlias]` přímo na implementaci:

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php (s AsAlias)"}
<?php

use App\UserManagement\Domain\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(id: UserRepository::class)]
final class DoctrineUserRepository implements UserRepository
{
    // ...
}
:::

DI Container automaticky zaregistruje rozhraní `UserRepository` jako alias
na `DoctrineUserRepository`. `services.yaml` zůstane čistý a vazba leží v jednom
souboru s implementací. Pro většinu projektů je to preferovaná cesta.
:::

Kontroler je tenký, takže těžiště testů leží pod ním. Agregáty se testují jako
čisté PHP bez kernelu. Aplikační handlery pokrývá unit test s in-memory fake
repozitářem. Unique constraint, jeho překlad na doménovou výjimku a transakční
chování fake neověří; ty patří do integračního testu proti testovací databázi.
Konkrétní testy po vrstvách rozebírá kapitola [Testování DDD](/testovani-ddd).

Mimo kontroler zůstává i autorizace; má vlastní kapitolu
[Autorizace v DDD](/autorizace-v-ddd). Stručně:
otázku „smí tento uživatel vykonat tento use case na tomto objektu“ řeší
use-case vrstva přes Symfony Voter, zatímco doménové invarianty zůstávají
v agregátu. Kapitola zavádí čtyřvrstvý rámec od HTTP firewallu po pravidla
na úrovni polí a ukazuje, proč doménová pravidla do Voteru nepatří.

## 10.15 Dependency Injection a autowiring {#dependency-injection}

DI Container v Symfony 8 váže rozhraní z doménové vrstvy na konkrétní implementaci v infrastruktuře.
Konfigurace určuje, kterou třídu autowiring injektuje, když handler typuje na `UserRepository`:

:::callout{type="pattern"}
### Příklad: Konfigurace služeb v Symfony 8 {#dependency-injection-example-heading}

:::code{language="yaml" filename="config/services.yaml (výřez: doménové služby)"}
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    # Registrace všech služeb v adresáři src/
    App\:
        resource: '../src/'
        exclude:
            - '../src/Kernel.php'
            - '../src/*/Domain/Model/'
            - '../src/*/Domain/ValueObject/'
            - '../src/*/Domain/Event/'

    # Alias rozhraní → implementace. Klíč je FQN rozhraní, hodnota je @-reference
    # na existující službu (DoctrineUserRepository zaregistruje už blok App\:
    # výše). Vznikne tak jediná instance, na kterou se odkazují obě jména.
    App\UserManagement\Domain\Repository\UserRepository: '@App\UserManagement\Infrastructure\Repository\DoctrineUserRepository'
    App\Ordering\Domain\Repository\OrderRepository: '@App\Ordering\Infrastructure\Repository\DoctrineOrderRepository'

    # Messenger busy se konfigurují v config/packages/messenger.yaml, nikoli zde.
    # Při dvou a více busech je default_bus povinný, jinak FrameworkBundle
    # kompilaci kontejneru odmítne:
    # framework:
    #     messenger:
    #         default_bus: command.bus
    #         buses:
    #             command.bus:
    #                 middleware:
    #                     - validation
    #                     - doctrine_transaction
    #             query.bus:
    #                 middleware:
    #                     - validation
:::
:::

:::callout{type="warn"}
### Pozor: alias `@...` vs. nová služba `class: ...` {#alias-vs-class-heading}

Dva podobné zápisy v `services.yaml` se chovají různě:

- `App\…\UserRepository: '@App\…\DoctrineUserRepository'` – **alias**.
  Kontejner použije existující službu pod druhým jménem. Jedna instance, dvě jména.
- `App\…\UserRepository: { class: App\…\DoctrineUserRepository }` – **nová služba**
  pod klíčem rozhraní. Vznikne *druhá* instance `DoctrineUserRepository`. Obě dostanou
  týž EntityManager, ale stav, který si repozitář drží, existuje dvakrát, a dekorátor
  nebo tag nastavený na jednu instanci se druhé netýká. Při autowiringu pak není
  na první pohled jasné, kterou instanci kontejner do závislých služeb injektuje.

Idiomatičtější forma je atribut `#[AsAlias]` přímo na implementaci, viz
[Symfony idiomy: `#[AsAlias]`](#symfony-idiomy-asalias). Konfigurace v YAML
se hodí, když implementace patří do jiného balíčku, který nemůžete upravit.
:::

Alias zajistí, že Symfony DI Container injektuje stejnou instanci `DoctrineUserRepository`
všude, kde závislost typuje na `UserRepository`. Doménové modely, hodnotové objekty
a události se z auto-registrace vylučují; nejsou to služby, ale data. Kdo nechce
udržovat glob vzory v `services.yaml`, označí takovou třídu atributem
`#[Exclude]` ze `Symfony\Component\DependencyInjection\Attribute`; kontejner ji
pak přeskočí bez ohledu na `resource:`.

### Autowiring s oddělenými Bounded Contexts {#autowiring-bounded-contexts}

Ve větších projektech s více Bounded Contexts se autowiring konfiguruje pro každý kontext samostatně.
Každý kontext dostane vlastní blok v `services.yaml`, takže se hranice promítne i do service containeru.
Následující konfigurace **nahrazuje** blok `App\:` z předchozí ukázky, nedoplňuje ho. Rozdíl
je citelný: souhrnný `App\:` zaregistruje i to, na co se zapomnělo, per-kontextový výčet nic
takového nemá. Třída v adresáři, který ve výčtu chybí, prostě není službou. Pokud na ní nic
nezávisí (handler, kontroler), chybu neohlásí `lint:container`, ale až běh.

:::callout{type="pattern"}
### Příklad: Samostatný autowiring pro každý Bounded Context {#autowiring-bc-example-heading}

:::code{language="yaml" filename="config/services.yaml (kanonická konfigurace knihy)"}
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    # ──────────────────────────────────────────────────
    # Bounded Context: UserManagement
    # ──────────────────────────────────────────────────
    App\UserManagement\:
        resource: '../src/UserManagement/'
        exclude:
            - '../src/UserManagement/Domain/Model/'
            - '../src/UserManagement/Domain/ValueObject/'
            - '../src/UserManagement/Domain/Event/'

    App\UserManagement\Domain\Repository\UserRepository: '@App\UserManagement\Infrastructure\Repository\DoctrineUserRepository'

    # ──────────────────────────────────────────────────
    # Bounded Context: Ordering
    # ──────────────────────────────────────────────────
    App\Ordering\:
        resource: '../src/Ordering/'
        exclude:
            - '../src/Ordering/Domain/Model/'
            - '../src/Ordering/Domain/ValueObject/'
            - '../src/Ordering/Domain/Event/'

    App\Ordering\Domain\Repository\OrderRepository: '@App\Ordering\Infrastructure\Repository\DoctrineOrderRepository'

    # ──────────────────────────────────────────────────
    # SharedKernel: sdílené komponenty napříč kontexty
    # ──────────────────────────────────────────────────
    App\SharedKernel\:
        resource: '../src/SharedKernel/'
        exclude:
            # Celé Domain/, ne jen Domain/ValueObject/: Money a Currency
            # leží přímo v Domain/ a jinak se zaregistrují jako služby.
            - '../src/SharedKernel/Domain/'

    # ──────────────────────────────────────────────────
    # Kontexty z kapitol o autorizaci, Outboxu a ságách
    #
    # POZOR: tyto adresáře vzniknou až v kapitolách 11, 14 a 15. Kdo čte
    # popořadě, přidá si každý řádek s jeho kapitolou – jinak kompilace
    # kontejneru spadne na „The file ../src/Reporting/ does not exist“.
    # ──────────────────────────────────────────────────
    App\Identity\: { resource: '../src/Identity/', exclude: ['../src/Identity/Domain/'] }
    App\Outbox\:    { resource: '../src/Outbox/' }
    App\Inbox\:     { resource: '../src/Inbox/' }
    App\Reporting\: { resource: '../src/Reporting/' }
    # Sběrnicové middleware z 12.15 sedí mimo kontexty. Řádek přidejte
    # až s ním – neexistující adresář shodí kompilaci kontejneru hláškou
    # „The file ../src/Infrastructure/ does not exist“.
    App\Infrastructure\: { resource: '../src/Infrastructure/' }
    App\Payment\:   { resource: '../src/Payment/',   exclude: ['../src/Payment/Domain/Event/'] }
    App\Warehouse\: { resource: '../src/Warehouse/', exclude: ['../src/Warehouse/Domain/Event/'] }
    App\Shipping\:  { resource: '../src/Shipping/',  exclude: ['../src/Shipping/Domain/ValueObject/'] }

    App\Outbox\Application\OutboxRepository: '@App\Outbox\Infrastructure\DoctrineOutboxRepository'
    App\Inbox\Application\InboxRepository: '@App\Inbox\Infrastructure\DbalInboxRepository'
    App\Ordering\Application\Saga\OrderSagaRepository: '@App\Ordering\Infrastructure\Saga\DoctrineOrderSagaRepository'
    App\Payment\Domain\PaymentGateway: '@App\Payment\Infrastructure\InMemoryPaymentGateway'
    App\Warehouse\Domain\StockService: '@App\Warehouse\Infrastructure\InMemoryStockService'
    App\Shipping\Domain\ShippingService: '@App\Shipping\Infrastructure\InMemoryShippingService'
    App\Reporting\Application\ReadModelStore: '@App\Reporting\Infrastructure\DbalReadModelStore'
    App\UserManagement\Profile\ReadModel\UserProfileReadRepository: '@App\UserManagement\Infrastructure\ReadModel\DbalUserProfileReadRepository'
:::
:::

Posledních osm řádků tvoří aliasy rozhraní na implementaci. Většinu z nich by autowiring
vytvořil sám, protože rozhraní i jeho jediná implementace leží ve stejném bloku `resource`
(viz [kapitola o architektonických stylech](/architektonicke-styly#hexagonal-symfony-di-heading)).
Explicitní řádek ale dokumentuje volbu výchozího adaptéru a vydrží i ve chvíli, kdy vedle
`InMemoryPaymentGateway` přibude skutečná platební brána a automatický alias zanikne.

:::callout{type="note"}
### Výhody odděleného autowiringu pro Bounded Contexts

Každý kontext má vlastní blok konfigurace, takže hranice jsou čitelné i na úrovni infrastruktury. Exclude pravidla se dají nastavit pro každý kontext zvlášť: jeden má doménové služby, jiný ne. Při přesunu kontextu do samostatného balíčku nebo microservice stačí odebrat příslušný blok z `services.yaml`.
:::

:::callout{type="note"}
### Co patří do sdílené složky (SharedKernel)? {#shared-folder-heading}

Do sdílené složky patří pouze komponenty, které nejsou vázané na jeden kontext:

- bázová třída `AggregateRoot`,
- hodnotové objekty se stejným významem ve všech kontextech (`Money`, `Currency`),
- utility pro práci s datem a časem a obecné výjimky,
- infrastrukturní komponenty, které používá víc kontextů.

Doménové modely, repozitáře a hodnotové objekty konkrétního kontextu (včetně identifikátorů jako `UserId`) patří do svého Bounded Contextu, ne do `SharedKernel/`.
:::

## 10.16 Další četba a citace {#further-reading}

1. Symfony – [*The Symfony Framework Best Practices*](https://symfony.com/doc/current/best_practices.html). Doporučení atributového mapování Doctrine a dovětek, který připouští odchylku od výchozí adresářové struktury.
2. PHP Manual – [*Lazy Objects*](https://www.php.net/manual/en/language.oop5.lazy-objects.php) (PHP 8.4). Nativní lazy ghost a lazy proxy bez generované podtřídy.
3. Doctrine ORM – [*Basic Mapping*](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/basic-mapping.html). Podpora property hooks od ORM 3.4 a chování DQL nad hodnotou uloženou ve sloupci.
4. Martin Fowler – [*Data Mapper*](https://martinfowler.com/eaaCatalog/dataMapper.html), *Patterns of Enterprise Application Architecture* (2002). Rodičovský vzor odděleného persistence modelu.
5. Vladimir Khorikov – [*Having the domain model separate from the persistence model*](https://enterprisecraftsmanship.com/posts/having-the-domain-model-separate-from-the-persistence-model/) (2016). Argumentace proti plnohodnotnému persistence modelu.
6. Matthias Noback – [*DDD entities and ORM entities*](https://matthiasnoback.nl/2022/04/ddd-entities-and-orm-entities/) (2022). „80% decoupling“ jako alternativa k oddělenému modelu; navazuje na [*DDD and your database*](https://matthiasnoback.nl/2020/05/ddd-and-your-database/) (2020).
7. Symfony – [*Object Mapper*](https://symfony.com/doc/current/object_mapper.html). Deklarativní mapování objektu na objekt přes atribut `#[Map]`.
8. Doctrine ORM – [*UPGRADE.md*](https://github.com/doctrine/orm/blob/3.7.x/UPGRADE.md). Odstranění annotation a YAML driveru v ORM 3 a stav nativních lazy objektů.
9. Symfony – [*Messenger*](https://symfony.com/doc/current/messenger.html). Routing zpráv, atribut `#[AsMessage]` a přednost konfigurace `framework.messenger.routing`.
10. Doctrine ORM – [*Events*](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/events.html). Omezení `onFlush` a `postFlush`, kvůli kterým se lifecycle listener nehodí na publikaci doménových událostí.
11. Matthias Noback – [*Does it belong in the application or domain layer?*](https://matthiasnoback.nl/2021/02/does-it-belong-in-the-application-or-domain-layer/) (2021). Heuristika pro dělbu mezi aplikační a doménovou vrstvou.
12. Vladimir Khorikov – [*Domain events: simple and reliable solution*](https://enterprisecraftsmanship.com/posts/domain-events-simple-reliable-solution/) (2017). Sběr událostí v agregátu a publikace až po commitu.
13. V tomto průvodci navazují kapitoly [Návrh agregátu](/navrh-agregatu), [CQRS](/cqrs), [Outbox Pattern](/outbox-pattern) a [Testování DDD](/testovani-ddd).

:::faq{}
- question: Kam v Symfony projektu patří doménová vrstva a proč ji držet odděleně?
  answer: 'Doménová vrstva patří do samostatného adresáře, odděleně od kontrolerů, Doctrine mapování a infrastruktury. V tomto průvodci je to <code>src/&lt;BoundedContext&gt;/Domain/</code>, například <code>src/UserManagement/Domain/</code>. Izolace umožňuje testovat a refaktorovat model bez závislosti na Symfony životním cyklu a dovoluje přenést doménu i do jiného technologického stacku. Viz <a href="#project-structure">sekci Struktura projektu</a>.'
- question: Jak mapovat agregát v Doctrine bez toho, aby doména závisela na ORM?
  answer: 'V tomto průvodci používáme Doctrine atributy přímo na agregátu jako pragmatickou výchozí volbu: jsou to metadata, ne chování. Doménu bez jediné stopy ORM zajistí oddělený persistence model, v tomto průvodci nazývaný <strong>Persisted Object Pattern</strong>. Doménová třída zůstane POPO, vedle ní v infrastruktuře stojí samostatná persistence třída s atributy a mapper mezi nimi. Rodičovským vzorem je Fowlerův <em>Data Mapper</em>. Khorikov i Noback tuto separaci označují za drahou a ve většině projektů zbytečnou, takže jde o menšinovou volbu, ne o výchozí doporučení. Detail v <a href="#persisted-object-pattern">sekci Persisted Object Pattern</a>.'
- question: Jak odlišit Aplikační službu od Doménové služby?
  answer: 'Doménová služba drží čistou doménovou logiku, která přirozeně nepatří žádnému agregátu ani hodnotovému objektu; je bezstavová a nekomunikuje s infrastrukturou. Aplikační služba naopak orchestruje use case: přijme vstup z kontroleru, načte agregáty přes repozitář, zavolá doménovou logiku a předá výsledek k persistenci. Aplikační služba nikdy neobsahuje doménová pravidla, pouze posloupnost kroků. Podrobný rozbor v <a href="#application-services">sekci Aplikační služby</a> a <a href="#domain-services">Doménové služby</a>.'
- question: Mají doménové operace vyhazovat výjimky, nebo vracet Result typ?
  answer: 'V PHP a Symfony ekosystému jsou výjimky dominantní cestou. Při porušení invariantu agregát vyhodí konkrétní doménovou výjimku (například <code>InsufficientFundsException</code>). Aplikační vrstva ji přeloží na HTTP odpověď nebo zprávu uživateli. Result/Either typ je v PHP možný, ale přidává složitost bez odpovídajícího přínosu. Kontrolery zachytávají jen doménové podtypy, nikdy obecnou <code>Exception</code>. Rozbor variant v <a href="#error-handling">sekci Strategie zpracování chyb</a>.'
- question: Kdy použít Doctrine Custom Type pro Value Object?
  answer: 'Doctrine Custom Type se hodí tam, kde se hodnotový objekt ukládá jako jednoduchá hodnota v jednom sloupci: e-mail, URL, vlastní identifikátor. Custom Type přeloží hodnotový objekt při zápisu do primitivu a při čtení ho zpět rekonstruuje. Doménový kód pak pracuje vždy s typovým objektem. Pro hodnotové objekty složené z více sloupců, například <code>Money</code> s částkou a měnou, je vhodnější <code>embeddable</code> mapování (viz <a href="/navrh-agregatu#symfony-doctrine">Mapování v Doctrine</a>). Detailní rozbor v <a href="#doctrine-custom-types">sekci Doctrine custom types pro Value Objects</a>.'
:::
