---
route: practical_examples
path: /prakticke-priklady
title: Praktické příklady
page_title: "Praktické příklady DDD v Symfony 8 | DDD Symfony"
meta_description: "Praktické příklady DDD v Symfony 8: e-commerce, blog a správa uživatelů v PHP 8.4+. Bounded Contexts, agregáty a vertikální slice na třech projektech."
meta_keywords: "DDD příklady, Symfony ukázky, bounded contexts, doménové modely, agregáty, e-commerce DDD, blog DDD, vertikální slice architektura, praktické implementace, ukázky kódu, reálné projekty"
og_type: article
published: "2025-04-24"
modified: "2026-11-22"
breadcrumb_name: Praktické příklady
schema_type: TechArticle
schema_headline: "Praktické příklady Domain-Driven Design v Symfony"
chapter_number: "23"
category: Syntéza
deck: "Tři malé projekty v Symfony 8: e-shop, blog a správa uživatelů. Na každém je vidět rozdělení na Bounded Contexty, doménový model a vertical slice architektura."
reading_time: 13
difficulty: 3
github_examples: null
---

Tři krátké příklady skládají vzory z taktického DDD, CQRS a Implementace v Symfony
do funkční aplikace.
Každý příklad obsahuje strukturu projektu a kostru hlavních tříd; plné tělo dostávají
jen metody, které nesou doménový invariant. Detaily (Doctrine mapování, kontrolery, testy,
okrajové případy) zůstávají v předchozích kapitolách.

Plný end-to-end příklad rozebírá krok za krokem navazující [Případová studie](/pripadova-studie):
od doménové analýzy přes Context Mapu po read modely.

Výchozím bodem je prázdný projekt: `composer create-project symfony/skeleton`.
Ukázky v knize cílí na PHP 8.4, Symfony 8 a Doctrine ORM 3 a potřebují tyto balíčky:

:::code{language="bash" filename="terminál"}
composer require \
    symfony/uid \
    symfony/messenger \
    symfony/doctrine-messenger \
    symfony/serializer symfony/property-access symfony/property-info \
    symfony/validator egulias/email-validator \
    symfony/security-bundle \
    symfony/twig-bundle symfony/form \
    symfony/expression-language \
    doctrine/orm doctrine/doctrine-bundle doctrine/doctrine-migrations-bundle
:::

Seznam nevypadá minimalisticky, každá položka ale má důvod v některé z kapitol.
`doctrine-messenger` dodává transport `doctrine://default`. Bez `serializer`
a `property-access` neprojde outbox, bez `egulias/email-validator` shodí
`Assert\Email` s `VALIDATION_MODE_STRICT` každý dispatch. A bez
`migrations-bundle` nespustíte ani jednu migraci z kapitoly o Outboxu.
Kontrolery, které vracejí HTML, potřebují `twig-bundle` a `form`. Ty z kapitoly o CQRS
volají `createForm()` a `render()`. Kdo staví jen JSON API, obejde se bez nich.
`expression-language` je naopak povinný, jakmile v projektu leží `PolicyEvaluator`
z kapitoly o autorizaci. Komponentu bere jako výchozí hodnotu parametru, takže bez
balíčku spadne už `cache:clear`, ne teprve vyhodnocení pravidla.

Instalace tím ale nekončí. Další dva kroky se přeskakují, protože se jejich vynechání
hned neprojeví. Recept `doctrine/doctrine-bundle` vygeneruje mapování na `src/Entity`
s prefixem `App\Entity`, tedy na adresář, který ve vertikálním řezu neexistuje. Doctrine pak
mlčky nevidí žádnou entitu:

:::code{language="bash" filename="terminál"}
php bin/console doctrine:schema:update --dump-sql
# [OK] No Metadata Classes to process.
:::

Hláška vypadá jako úspěch, znamená ale opak. Blok `mappings:` je proto potřeba přepsat
podle [kapitoly o agregátech](/navrh-agregatu#symfony-doctrine) dřív, než vznikne první
migrace. Druhý krok je `DATABASE_URL` v `.env`. Recept nastaví PostgreSQL, takže
u SQLite nebo MySQL připojení míří do prázdna:

:::code{language="ini" filename=".env.local"}
# SQLite stačí na všechny ukázky v knize a nepotřebuje běžící server
DATABASE_URL="sqlite:///%kernel.project_dir%/var/data.db"
:::

Přepínače testovacích adaptérů z kapitoly o ságách patří naopak do verzovaného `.env`,
ne do `.env.local`. Kernel testy `.env.local` nečtou, takže by první test sáhající
na platební bránu spadl na `EnvNotFoundException`:

:::code{language="ini" filename=".env"}
PAYMENT_FAILS=0
STOCK_FAILS=0
:::

:::code{language="bash" filename="terminál"}
# doctrine:database:create u SQLite není potřeba a skončí chybou
# „getCreateDatabaseSQL is not supported by platform“ – soubor si
# ovladač založí sám při prvním připojení.

# Migrace nejdřív vzniknou z mapování. Bez tohoto kroku skončí migrate
# hláškou „there are no registered migrations“.
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
:::

Tabulky read modelů `migrations:diff` nevygeneruje: ORM o nich neví a `schema_filter` je
z porovnávání schématu záměrně vyřazuje. Migraci pro `order_dashboard`, `reporting_orders`
a `order_audit_log` proto napíšete ručně podle DDL v kapitolách
[o CQRS](/cqrs#read-model-optimalizace), [o Outboxu](/outbox-pattern) a
[o autorizaci](/autorizace-v-ddd).

Testy z kapitoly o CQRS běží proti skutečné databázi, takže potřebují víc přípravy.
Test ságy z kapitoly [Ságy a Process Managery](/sagy-a-process-managery) si vystačí
s in-memory repozitářem, PHPUnit ale potřebuje také.
V seznamu výše záměrně chybí, protože ho nepotřebuje každý:

:::code{language="bash" filename="terminál"}
composer require --dev symfony/test-pack
:::

Zbývá detail, který stojí půl hodiny hledání: **`.env.local` se v prostředí `test`
nenačítá.** Kernel testy proto sáhnou po `DATABASE_URL` z `.env`, tedy po PostgreSQL
z receptu, a spadnou na `Connection refused`. Hodnota patří
do `.env.test.local`:

:::code{language="ini" filename=".env.test.local"}
DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db"
:::

Recept Symfony 8 zapíná bezstavovou ochranu proti CSRF (`csrf_protection.stateless_token_ids`).
Formuláře z knihy s ní projdou i bez řádku JavaScriptu: `SameOriginCsrfTokenManager` uzná
požadavek, kterému sedí `Origin` nebo `Sec-Fetch-Site: same-origin`, a to prohlížeč u běžného
odeslání formuláře posílá. Ochrana přitom funguje, cross-origin požadavek neprojde.
Klasický režim s tokenem v session zapnete smazáním klíče `stateless_token_ids`
z `config/packages/csrf.yaml`, potřeba to ale není.

Testovací databáze je jiný soubor a potřebuje vlastní migraci, jinak první kernel
test spadne na `no such table: users`:

:::code{language="bash" filename="terminál"}
php bin/console doctrine:migrations:migrate --no-interaction --env=test
:::

## 23.00 Aplikace potřebuje dva běžící procesy {#workery}

Tento krok se přehlédne nejsnáz, protože jeho absence nic neshodí. Po instalaci
a spuštění webserveru objednávka projde: `POST /orders` vrátí přesměrování, hláška oznámí
úspěch, detail se vykreslí. Dál se ale nic nestane.

:::code{language="bash" filename="terminál"}
# stav po odeslání objednávky, když neběží workery
order            confirmed  (saga_in_progress = 1)
order_dashboard  0 řádků
reporting_orders 0 řádků
outbox           1 řádek ve stavu pending
:::

Objednávka zůstane zamčená procesem, který nikdy nezačal, takže ji nepůjde ani zrušit –
`isCancellable()` vrací `false` a šablona tlačítko nenabídne. Nikde přitom nespadne
výjimka a v logu nic není.

Chybí dva **trvale běžící** procesy. Relay vybírá řádky z outboxu a posílá je na sběrnici;
worker je zpracovává:

:::code{language="bash" filename="terminál – dva samostatné terminály"}
php bin/console app:outbox:dispatch --time-limit=3600
php bin/console messenger:consume async_events async_commands --time-limit=3600
:::

V produkci je hlídá supervisord nebo systemd, jak popisuje
[kapitola o Outboxu](/outbox-pattern#relay). Při vývoji stačí dvě okna terminálu.
Bez nich aplikace jen sbírá objednávky, které nikdo nezpracuje.

## 23.01 Příklad: E-commerce aplikace {#e-commerce}

Výřez e-shopu nad košíkem a objednávkami má dva Bounded Contexts: **Cart** (rozpracovaný nákup)
a **Ordering** (potvrzená transakce). Mezi nimi přechází doménová událost `CartCheckedOut`,
na kterou kontext Ordering reaguje vytvořením agregátu `Order`.

:::diagram{fig="23.1-A" title="E-shop: Bounded Contexty Cart a Ordering" src="images/diagrams/7_examples/eshop/diagram.svg"}
:::

### Struktura projektu {#e-commerce-structure}

:::code{language="bash" filename="src/ struktura"}
src/
├── Cart/                      # Bounded Context: Košík
│   ├── Domain/
│   │   ├── Model/Cart.php          # Aggregate Root
│   │   ├── Model/CartItem.php
│   │   ├── ValueObject/CartId.php, ProductId.php, UserId.php
│   │   ├── Event/ItemAddedToCart.php, CartCheckedOut.php, CheckedOutItem.php
│   │   ├── Exception/EmptyCartException.php, CartAlreadyCheckedOutException.php
│   │   └── Repository/CartRepository.php, ProductRepository.php
│   ├── Infrastructure/Repository/DoctrineCartRepository.php
│   ├── AddItem/{Command, Controller}/  # Feature slice
│   ├── GetCart/{Query, ViewModel}/     # Feature slice
│   └── Checkout/Controller/             # Feature slice
├── Ordering/                  # Bounded Context: Objednávky (vrstvy)
│   ├── Domain/Model/Order.php          # Aggregate Root
│   ├── Domain/ValueObject/OrderId.php, CustomerId.php, ProductId.php
│   ├── Domain/Event/OrderPlaced.php
│   ├── Application/Command/PlaceOrder.php
│   ├── Application/Handler/PlaceOrderHandler.php
│   ├── Application/Listener/PlaceOrderOnCartCheckedOut.php
│   └── Infrastructure/Http/PlaceOrderController.php
└── SharedKernel/Domain/{Money.php, Exception/DomainException.php}
:::

Cart je členěný do feature slices. Ordering drží vrstvy Domain, Application a Infrastructure
jako ve zbytku knihy, takže command i handler jde převzít z kapitoly o Outboxu beze změny
namespace.

### Agregát Cart {#cart-aggregate}

Agregát `Cart` hlídá tři pravidla: u stejného `productId` navyšuje množství stávající
položky místo přidání nové, z prázdného košíku objednávka nevznikne a košík se odbaví
jen jednou. Obě metody nesoucí invarianty mají plné tělo, zbytek
zůstává kostrou:

:::code{language="php" filename="src/Cart/Domain/Model/Cart.php (skeleton)"}
final class Cart extends AggregateRoot
{
    public readonly CartId $id;
    public readonly UserId $userId;
    /** @var Collection<int, CartItem> */
    private Collection $items;
    private bool $checkedOut = false;

    public static function open(CartId $id, UserId $userId): self { /* ... */ }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        // INVARIANT: jedna položka na produkt – množství se sčítá, řádek se neduplikuje.
        $existing = $this->findItem($productId);

        if ($existing !== null) {
            $existing->increaseQuantity($quantity);
        } else {
            $this->items->add(new CartItem($this->id, $productId, $quantity, $unitPrice));
        }

        $this->record(new ItemAddedToCart($this->id, $productId, $quantity));
    }

    public function checkout(): void
    {
        // INVARIANT: z prázdného košíku objednávka nevznikne.
        if ($this->items->isEmpty()) {
            throw EmptyCartException::withId($this->id);
        }

        // INVARIANT: košík se odbaví jednou. Bez toho by dvojklik nebo
        // retry vyrobil dvě události, a tím dvě objednávky.
        if ($this->checkedOut) {
            throw CartAlreadyCheckedOutException::withId($this->id);
        }

        $this->checkedOut = true;

        $this->record(new CartCheckedOut(
            $this->id,
            $this->userId,
            array_map(CheckedOutItem::fromCartItem(...), $this->items->toArray()),
            new \DateTimeImmutable(),
        ));
    }

    public function removeItem(ProductId $productId): void { /* ... */ }
    public function totalAmount(): Money { /* sumace přes items */ }
    private function findItem(ProductId $productId): ?CartItem { /* ... */ }
}
:::

Plnou implementaci včetně Doctrine mappingu (`#[ORM\OneToMany]`, `cascade`, `orphanRemoval`,
optimistický zámek přes `#[ORM\Version]`) ukazuje [Návrh agregátu](/navrh-agregatu) a
[Implementace v Symfony](/implementace-v-symfony).

### Command Handler: AddItemToCart {#add-item-handler}

Tenký aplikační handler: načte agregát, deleguje doménovou logiku, uloží.

:::code{language="php" filename="src/Cart/AddItem/Command/AddItemToCartHandler.php (skeleton)"}
#[AsMessageHandler(bus: 'command.bus')]
final readonly class AddItemToCartHandler
{
    public function __construct(
        private CartRepository $carts,
        private ProductRepository $products,
    ) {}

    public function __invoke(AddItemToCart $command): void
    {
        $cart = $this->carts->get(new CartId($command->cartId));
        $product = $this->products->get(new ProductId($command->productId));

        $cart->addItem($product->id, $command->quantity, $product->price);

        $this->carts->save($cart);
    }
}
:::

Rozhraní `ProductRepository` existuje v Cart kontextu jen jako port. Implementaci ve struktuře
záměrně nemá, dodává ji kontext Catalog, který ukázka vynechává.

Plnou CQRS implementaci s validací, autorizací a outboxem ukazují kapitoly [CQRS](/cqrs) a
[Outbox Pattern](/outbox-pattern).

### Přechod z košíku do objednávky {#cart-checkout-to-order}

Checkout je jediné místo, kde se oba kontexty potkávají. Cart o objednávkách nic neví;
zaznamená událost a tím pro něj práce končí. Událost nese kopii dat, ne entity
košíku, protože kontexty se znají jen přes identifikátory a hodnoty.

:::code{language="php" filename="src/Cart/Domain/Event/CartCheckedOut.php"}
<?php

declare(strict_types=1);

namespace App\Cart\Domain\Event;

use App\Cart\Domain\ValueObject\CartId;
use App\Cart\Domain\ValueObject\UserId;

final readonly class CartCheckedOut
{
    /** @param list<CheckedOutItem> $items */
    public function __construct(
        public CartId $cartId,
        public UserId $userId,
        public array $items,
        public \DateTimeImmutable $occurredAt,
    ) {}
}
:::

Na druhé straně hranice stojí listener kontextu Ordering. Cizí slovník překládá na command
vlastního kontextu: `UserId` z košíku se stává `customerId` objednávky.

:::code{language="php" filename="src/Ordering/Application/Listener/PlaceOrderOnCartCheckedOut.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Listener;

use App\Cart\Domain\Event\CartCheckedOut;
use App\Cart\Domain\Event\CheckedOutItem;
use App\Ordering\Application\Command\PlaceOrder;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'event.bus')]
final readonly class PlaceOrderOnCartCheckedOut
{
    public function __construct(
        #[Target('command.bus')]
        private MessageBusInterface $commandBus,
    ) {}

    public function __invoke(CartCheckedOut $event): void
    {
        // Listener sám nic neukládá. event.bus nemá doctrine_transaction,
        // takže save() bez flushe by nic nezapsal a OrderPlaced by nikdo
        // nevyzvedl. Transakci, potvrzení i outbox obstará handler commandu.
        $this->commandBus->dispatch(new PlaceOrder(
            customerId: $event->userId->value,
            items: array_map(
                static fn (CheckedOutItem $item): array => [
                    'productId' => $item->productId->value,
                    'quantity' => $item->quantity,
                    'unitPriceInCents' => $item->unitPrice->amountInCents,
                ],
                $event->items,
            ),
        ));
    }
}
:::

Command `PlaceOrder` je týž jako v kapitole Outbox Pattern, včetně FQCN
`App\Ordering\Application\Command\PlaceOrder`. Messenger hledá handler podle třídy, takže
kopie v jiném namespace by skončila na `NoHandlerForMessageException`. Kanonický
[handler](/outbox-pattern#place-order-handler-heading) objednávku založí přes `placeWithItems()`,
potvrdí ji a integrační událost uloží do outboxu v téže transakci.

Listener pro stručnost odebírá doménovou událost kontextu Cart přímo. V produkci by Cart
publikoval integrační událost, jako to dělá Ordering s `OrderPlacedIntegrationEvent`. Nejpozději
ve chvíli, kdy se kontext Ordering osamostatní, potřebuje vlastní integrační DTO naplněné
z payloadu zprávy. Důvody rozebírá
[DDD a microservices](/ddd-a-microservices). Spolehlivé doručení mezi kontexty přitom
nezajistí sběrnice sama, ale [Outbox Pattern](/outbox-pattern).

## 23.02 Příklad: Blog {#blog}

Blog tvoří jeden Bounded Context s jediným agregátem `Post` a slices pro vytvoření
příspěvku, přidání komentáře, výpis a detail. `Comment` je entita uvnitř agregátu.

:::diagram{fig="23.2-A" title="Blog: doménový model a feature slices" src="images/diagrams/7_examples/blog/diagram.svg"}
:::

### Struktura projektu {#blog-structure}

:::code{language="bash" filename="src/ struktura"}
src/
└── Blog/                      # Bounded Context: Blog
    ├── Domain/
    │   ├── Model/Post.php           # Aggregate Root
    │   ├── Model/Comment.php
    │   ├── ValueObject/PostId.php, CommentId.php, AuthorId.php
    │   ├── Event/PostCreated.php, CommentAdded.php
    │   ├── Exception/CommentsClosedException.php, InvalidPostTitleException.php,
    │   │   EmptyPostContentException.php
    │   └── Repository/PostRepository.php
    ├── Infrastructure/Repository/DoctrinePostRepository.php
    ├── CreatePost/{Command, Controller}/
    ├── AddComment/{Command, Controller}/
    ├── GetPost/{Query, Controller, ViewModel}/
    └── GetPosts/{Query, Controller, ViewModel}/
:::

### Agregát Post {#post-aggregate}

Agregát `Post` vzniká přes named constructor `create()`. Ten vynucuje invarianty
(titulek 3–255 znaků, neprázdný obsah) a nová instance zaznamená `PostCreated`. Konstruktor
zůstává privátní a událost nenahrává, jinak by ji rekonstituce z databáze emitovala znovu.

:::code{language="php" filename="src/Blog/Domain/Model/Post.php (skeleton)"}
final class Post extends AggregateRoot
{
    /** @var Collection<int, Comment> */
    private Collection $comments;
    private bool $commentsClosed = false;

    private function __construct(
        public readonly PostId $id,
        private string $title,
        private string $content,
        public readonly AuthorId $authorId,
        public readonly \DateTimeImmutable $createdAt,
    ) {
        $this->comments = new ArrayCollection();
    }

    public static function create(PostId $id, string $title, string $content, AuthorId $authorId): self
    {
        // INVARIANT: titulek má 3–255 znaků a obsah není prázdný.
        $titleLength = mb_strlen($title);
        if ($titleLength < 3 || $titleLength > 255) {
            throw InvalidPostTitleException::lengthOutOfRange($titleLength);
        }
        if (trim($content) === '') {
            throw EmptyPostContentException::forPost($id);
        }

        $post = new self($id, $title, $content, $authorId, new \DateTimeImmutable());
        $post->record(new PostCreated($id, $title, $authorId));

        return $post;
    }

    public function addComment(CommentId $id, AuthorId $authorId, string $text): void
    {
        // INVARIANT: do uzavřené diskuse komentář nepřibude.
        if ($this->commentsClosed) {
            throw CommentsClosedException::forPost($this->id);
        }

        $this->comments->add(new Comment($id, $this->id, $authorId, $text));
        $this->record(new CommentAdded($this->id, $id, $authorId));
    }

    public function closeComments(): void { /* ... */ }
    public function updateTitle(string $newTitle): void { /* ... */ }
    public function updateContent(string $newContent): void { /* ... */ }
}
:::

`Comment` je entita uvnitř agregátu, ne samostatný kořen agregátu. Vzniká jen přes
`Post::addComment()`, takže invariant „uzavřená diskuse“ nelze obejít. Hranici agregátu
a důsledky pro souběžné zápisy rozebírá [Návrh agregátu](/navrh-agregatu).

### Command Handler: CreatePost {#create-post-handler}

:::code{language="php" filename="src/Blog/CreatePost/Command/CreatePostHandler.php (skeleton)"}
#[AsMessageHandler(bus: 'command.bus')]
final readonly class CreatePostHandler
{
    public function __construct(private PostRepository $posts) {}

    public function __invoke(CreatePost $command): void
    {
        $post = Post::create(
            new PostId($command->postId),
            $command->title,
            $command->content,
            new AuthorId($command->authorId),
        );

        $this->posts->save($post);
    }
}
:::

Handler nic nevrací a identifikátor příspěvku přichází v commandu. Kontroler ho
vygeneruje přes `PostId::generate()` ještě před dispatchem. Návrat ID z handleru přes
`HandledStamp` je druhá možnost, ale u asynchronního transportu se výsledek k volajícímu
nedostane; srovnání obou variant je v [CQRS](/cqrs#command-navratova-hodnota-heading).

Read model pro výpis příspěvků patří mimo zápisový repozitář: paginace, řazení
podle data, projekce z událostí. Rozebírá ho [CQRS](/cqrs#view-models)
a [Read modely, projekce a výkon](/vykonnostni-aspekty).

## 23.03 Příklad: Správa uživatelů {#user-management}

Bounded Context **UserManagement** drží jediný agregát `User` a tři slices: registraci,
autentizaci a profil. Agregát se integruje se Symfony Security (implementuje `UserInterface`).

:::diagram{fig="23.3-A" title="Správa uživatelů: feature slices" src="images/diagrams/7_examples/users/diagram.svg"}
:::

### Struktura projektu {#user-mgmt-structure}

:::code{language="bash" filename="src/ struktura"}
src/
└── UserManagement/            # Bounded Context: Správa uživatelů
    ├── Domain/
    │   ├── Model/User.php           # Aggregate Root
    │   ├── ValueObject/UserId.php, UserName.php, Email.php, HashedPassword.php
    │   ├── Event/UserRegistered.php
    │   ├── Exception/DuplicateEmailException.php
    │   └── Repository/UserRepository.php
    ├── Infrastructure/Repository/DoctrineUserRepository.php
    ├── Registration/{Command, Controller}/
    ├── Authentication/Controller/
    └── Profile/{Query, Controller}/
:::

### Agregát User {#user-aggregate}

Agregát `User` implementuje Symfony `UserInterface` pro Security komponentu. Hodnotový
objekt `Email` validuje formát v konstruktoru, `HashedPassword` zapouzdřuje logiku hashování.

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (skeleton, varianta s UserInterface)"}
final class User extends AggregateRoot implements UserInterface, PasswordAuthenticatedUserInterface
{
    private function __construct(
        public readonly UserId $id,
        private UserName $name,
        private Email $email,
        private HashedPassword $hashedPassword,
        public readonly \DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(UserId $id, UserName $name, Email $email, HashedPassword $hashedPassword): self
    {
        $user = new self($id, $name, $email, $hashedPassword, new \DateTimeImmutable());
        $user->record(new UserRegistered($id, $email, $user->createdAt));

        return $user;
    }

    public function changeEmail(Email $newEmail): void { /* invariant: nový != starý */ }
    public function rename(UserName $newName): void { /* ... */ }

    // UserInterface – eraseCredentials() Symfony 8 z rozhraní odstranilo
    public function getRoles(): array { return ['ROLE_USER']; }
    public function getUserIdentifier(): string { return $this->email->value; }
    public function getPassword(): ?string { return $this->hashedPassword->value; }
}
:::

Jde o zjednodušenou variantu referenční implementace z kapitoly
[Implementace v Symfony 8](/implementace-v-symfony#entities). Signatura `register()`
i hodnotové objekty `UserName`, `Email` a `HashedPassword` jsou stejné a událost `UserRegistered`
se nahrává v tovární metodě `register()`, nikdy v konstruktoru. Malý příklad dělá jeden kompromis:
`UserInterface` implementuje přímo agregát, zatímco v plné architektuře
patří adaptéru v infrastrukturní vrstvě (viz
[Autorizace v DDD](/autorizace-v-ddd)). `final` u entity mapované Doctrine přitom projde,
protože se zapnutými nativními lazy objekty (PHP 8.4, ORM 3.4+) Doctrine z entity nedědí.

Hash hesla nemá putovat do session. Dokumentace `PasswordAuthenticatedUserInterface` k tomu
nabízí `__serialize()` na entitě: hash lze ze serializace vynechat, nebo ho nahradit otiskem
`crc32c`. Druhá varianta zachová, že změna hesla zneplatní přihlášené relace.

### Command Handler: RegisterUser {#register-user-handler}

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUserHandler.php (skeleton)"}
#[AsMessageHandler(bus: 'command.bus')]
final readonly class RegisterUserHandler
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $em,
    ) {}

    public function __invoke(RegisterUser $command): void
    {
        // Normalizace vstupu (trim, lowercase) patří do fromUserInput(),
        // konstruktor Email jen validuje.
        $email = Email::fromUserInput($command->email);

        $user = User::register(
            UserId::generate(),
            new UserName($command->name),
            $email,
            HashedPassword::fromPlainText($command->password),
        );

        try {
            $this->users->save($user);
            // Flush ručně: unique constraint se vyhodnotí až zde a překlad
            // na doménovou výjimku musí proběhnout uvnitř try bloku.
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateEmailException::with($email, $e);
        }
    }
}
:::

Unikátnost e-mailu garantuje databázový constraint, ne kontrola přes `findByEmail()`
před zápisem, kterou souběžné registrace obejdou. Rozbor race condition
a obou vrstev ochrany je v
[Implementaci v Symfony](/implementace-v-symfony#register-race-heading).

Autorizaci uživatele po přihlášení rozebírá [Autorizace v DDD](/autorizace-v-ddd):
čtyři vrstvy přístupu, Voter a doménové invarianty.

## 23.04 Tři projekty vedle sebe {#tri-projekty-vedle-sebe}

Příklady se liší doménovou komplexitou i počtem kontextů. Srovnání ukazuje, co která
varianta vyžaduje a kde její struktura narazí na strop:

| | E-shop | Blog | Správa uživatelů |
|---|---|---|---|
| **Komplexita domény** | Střední: invarianty v košíku, přechod stavu checkout → objednávka | Nízká: validace titulku a obsahu, uzavírání diskuse pod příspěvkem | Nízká až střední: unikátní e-mail, hash hesla, integrace se Security |
| **Počet Bounded Contexts** | 2 (Cart, Ordering) | 1 | 1 |
| **Použité vzory** | Agregáty, hodnotové objekty, doménová událost mezi kontexty, CQRS, repozitář | Agregát s entitou uvnitř, named constructor, CQRS slices, repozitář | Agregát s `UserInterface`, hodnotové objekty `Email` a `HashedPassword`, repozitář |
| **Co se změní při růstu** | Přibudou kontexty Payment, Inventory, Shipping; checkout se stane procesem přes [ságu](/sagy-a-process-managery); publikace událostí dostane [outbox](/outbox-pattern) | Moderace a verzování obsahu si vyžádají oddělený Comment kontext a read model pro výpisy | Role, oprávnění a SSO oddělí Identity od Profile; autorizační pravidla se přesunou do [voterů](/autorizace-v-ddd) |
| **Kdy struktura přestane stačit** | Když synchronní komunikace mezi kontexty začne vytvářet řetězy závislostí – pak nastupuje plně asynchronní integrace | Jakmile přibude workflow redakce a schvalování, přestane stačit jediný kontext s CRUD jádrem | Když počet pravidel „kdo smí co“ přeroste agregát – pravidla patří do samostatné autorizační vrstvy |

Rozhodnutí o hloubce stacku se odvíjí od domény, ne od technologie. Strategický
i taktický design v plné šíři (více kontextů, CQRS, doménové události, outbox) se vyplatí tam, kde
doména nese netriviální invarianty, na systému pracuje více týmů a jednotlivé části
se vyvíjejí různým tempem. E-shop z této kapitoly k tomu směřuje: dva kontexty
a událost mezi nimi jsou první krok, zbytek přijde s růstem.

Střední cesta pokrývá projekty typu blog nebo správa uživatelů: agregát s repozitářem,
bez oddělených read modelů a bez více kontextů. Doménová pravidla existují
a zaslouží si zapouzdření, čtení ale zůstává triviální a tým malý. Signál k dalšímu
kroku je jeden: jakmile výpisy začnou hydratovat agregáty jen kvůli zobrazení,
je čas na oddělený read model.

Kde pravidla nejsou žádná a aplikace jen přesouvá data mezi formulářem a tabulkou,
DDD jen stojí čas. Symfony formuláře, Doctrine entity a generické
CRUD kontrolery takový případ řeší levněji. Hranici mezi oběma světy rozebírá
kapitola [Kdy DDD nepoužívat](/kdy-nepouzivat-ddd).

## 23.05 Závěr {#zaver}

Všechny tři příklady sledují stejný řetězec: kontroler → command bus → handler → agregát →
repozitář → událost. Variace v počtu Bounded Contexts, počtu agregátů a integraci se Symfony
Security tu kostru nemění. Doménové invarianty patří do agregátu, aplikační orchestraci nese
handler, infrastrukturu drží repozitář.

Ukázky zabírají střed toho řetězce. Kontrolery, Doctrine mapování a implementace repozitářů
zůstávají v [Implementaci v Symfony](/implementace-v-symfony), kde mají prostor na detail.

Celý projekt od Event Stormingu přes Context Mapu po read modely s reconciliation
rozebírá navazující [Případová studie](/pripadova-studie).

:::faq{}
- question: Proč všechny tři příklady kombinují vertikální slice a CQRS?
  answer: 'Vertikální slice určuje, jak kód organizovat (podle feature); CQRS odděluje čtení od zápisu. Doplňují se: každá feature má vlastní command nebo query handler. Command pracuje s agregátem, query vrací ViewModel pro odpověď. Kombinace se v ukázkách opakuje záměrně. Výjimkou je kontext Ordering v e-shopu, který drží vrstvy, aby seděl s kanonickým kódem z kapitoly o Outboxu; podobné členění podle případů užití s CQRS sběrnicí drží i veřejné referenční projekty, například <code>CodelyTV/php-ddd-example</code>.'
- question: Lze strukturu z těchto příkladů přímo převzít do produkčního projektu?
  answer: 'Ukázky jsou záměrně zjednodušené – chybí jim úplná autentizace a autorizace, transakční koordinace mezi agregáty, retry logika a komplexnější doménová pravidla. Převzít lze principy: oddělení doménové a infrastrukturní vrstvy, členění podle funkcí a CQRS sběrnici. Adresářová struktura slouží jako výchozí šablona; rozšiřuje se podle reálných potřeb projektu. Doporučená dlouhodobá architektura v kapitole <a href="/implementace-v-symfony">Implementace v Symfony 8</a>.'
- question: Kde najdu plnou implementaci agregátu se všemi metodami?
  answer: 'V kapitolách <a href="/navrh-agregatu">Návrh agregátu</a> (kompletní agregát Order s invariantami, optimistickým zámkem, doménovými událostmi a Doctrine mappingem) a <a href="/implementace-v-symfony">Implementace v Symfony 8</a> (agregát User se Symfony Security, custom typy pro hodnotové objekty, repozitář s outbox patternem).'
- question: Proč mají blog a správa uživatelů jen jeden Bounded Context?
  answer: 'Pro shrnující kapitolu fungují srozumitelněji jednodušší případy s jedním kontextem. E-shop má dva kontexty (Cart a Ordering), aby ilustroval komunikaci mezi kontexty přes doménovou událost <code>CartCheckedOut</code>. V reálném projektu by každý ze tří příkladů měl pravděpodobně více kontextů (Identity, Billing, Notifications), ale to už je látka <a href="/pripadova-studie">Případové studie</a>.'
:::
