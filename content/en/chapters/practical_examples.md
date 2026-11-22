---
route: practical_examples
path: /en/practical-examples
title: Practical Examples
page_title: "Practical DDD Examples in Symfony 8 | DDD Symfony"
meta_description: "Practical DDD examples in Symfony 8: e-commerce, a blog, and user management in PHP 8.4+. Bounded Contexts, aggregates, and vertical slices in three projects."
meta_keywords: "DDD examples, Symfony examples, bounded contexts, domain models, aggregates, e-commerce DDD, blog DDD, vertical slice architecture, practical implementations, code samples, real projects"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-11-22
breadcrumb_name: Practical Examples
schema_type: TechArticle
schema_headline: "Practical Examples of Domain-Driven Design in Symfony"
chapter_number: "23"
category: Synthesis
deck: "Three small projects in Symfony 8: an online store, a blog, and user management. Each one shows the split into Bounded Contexts, the domain model, and vertical slice architecture."
reading_time: 13
difficulty: 3
github_examples: null
---

Three short examples assemble the patterns from tactical DDD, CQRS, and Implementation in Symfony
into a working application.
Each example contains the project structure and a skeleton of the main classes; only the methods
that carry a domain invariant get a full body. The details (Doctrine mapping, controllers, tests,
edge cases) stay in the earlier chapters.

A full end-to-end example is worked through step by step in the following [Case Study](/pripadova-studie):
from domain analysis through the Context Map to read models.

The starting point is an empty project: `composer create-project symfony/skeleton`.
The samples in the book target PHP 8.4, Symfony 8, and Doctrine ORM 3 and need these packages:

:::code{language="bash" filename="terminal"}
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

The list does not look minimal, but every item has a reason in one of the chapters.
`doctrine-messenger` provides the `doctrine://default` transport. Without `serializer`
and `property-access` the outbox fails, and without `egulias/email-validator`,
`Assert\Email` with `VALIDATION_MODE_STRICT` brings down every dispatch. And without
`migrations-bundle` you cannot run a single migration from the Outbox chapter.
Controllers that return HTML need `twig-bundle` and `form`. The ones in the CQRS chapter
call `createForm()` and `render()`. If you build only a JSON API, you can do without them.
`expression-language`, on the other hand, is mandatory as soon as the project contains the `PolicyEvaluator`
from the authorization chapter. It takes the component as a default parameter value, so without
the package even `cache:clear` fails, not only the evaluation of a rule.

Installation does not end there. The next two steps tend to get skipped, because leaving them out
does not show right away. The `doctrine/doctrine-bundle` recipe generates a mapping to `src/Entity`
with the `App\Entity` prefix, that is, to a directory that does not exist in a vertical slice layout. Doctrine then
silently sees no entity at all:

:::code{language="bash" filename="terminal"}
php bin/console doctrine:schema:update --dump-sql
# [OK] No Metadata Classes to process.
:::

The message looks like success, but it means the opposite. The `mappings:` block therefore has to be rewritten
following the [aggregate chapter](/navrh-agregatu#symfony-doctrine) before the first
migration is created. The second step is `DATABASE_URL` in `.env`. The recipe sets up PostgreSQL, so
with SQLite or MySQL the connection points at nothing:

:::code{language="ini" filename=".env.local"}
# SQLite is enough for all the samples in the book and needs no running server
DATABASE_URL="sqlite:///%kernel.project_dir%/var/data.db"
:::

The test adapter switches from the sagas chapter, by contrast, belong in the versioned `.env`,
not in `.env.local`. Kernel tests do not read `.env.local`, so the first test that touches
the payment gateway would fail with `EnvNotFoundException`:

:::code{language="ini" filename=".env"}
PAYMENT_FAILS=0
STOCK_FAILS=0
:::

:::code{language="bash" filename="terminal"}
# doctrine:database:create is not needed with SQLite and ends with the error
# “getCreateDatabaseSQL is not supported by platform” – the driver creates
# the file itself on the first connection.

# Migrations first have to be generated from the mapping. Without this step,
# migrate ends with “there are no registered migrations.”
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
:::

`migrations:diff` does not generate the read model tables: the ORM does not know about them, and `schema_filter`
deliberately excludes them from the schema comparison. You therefore write the migration for `order_dashboard`, `reporting_orders`,
and `order_audit_log` by hand, following the DDL in the chapters
[on CQRS](/cqrs#read-model-optimalizace), [on the Outbox](/outbox-pattern), and
[on authorization](/autorizace-v-ddd).

The tests from the CQRS chapter run against a real database, so they need more preparation.
The saga test from [Sagas and Process Managers](/sagy-a-process-managery) gets by
with an in-memory repository, but it needs PHPUnit as well.
PHPUnit is deliberately missing from the list above, because not everyone needs it:

:::code{language="bash" filename="terminal"}
composer require --dev symfony/test-pack
:::

One detail remains that costs half an hour of searching: **`.env.local` is not loaded in the `test`
environment.** Kernel tests therefore pick up `DATABASE_URL` from `.env`, that is, the PostgreSQL
from the recipe, and fail with `Connection refused`. The value belongs
in `.env.test.local`:

:::code{language="ini" filename=".env.test.local"}
DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db"
:::

The Symfony 8 recipe turns on stateless CSRF protection (`csrf_protection.stateless_token_ids`).
The forms in the book pass it without a single line of JavaScript: `SameOriginCsrfTokenManager` accepts
a request whose `Origin` or `Sec-Fetch-Site: same-origin` matches, and the browser sends those on a regular
form submission. The protection still works; a cross-origin request does not get through.
You can switch to the classic mode with a token in the session by deleting the `stateless_token_ids` key
from `config/packages/csrf.yaml`, but there is no need to.

The test database is a different file and needs its own migration, otherwise the first kernel
test fails with `no such table: users`:

:::code{language="bash" filename="terminal"}
php bin/console doctrine:migrations:migrate --no-interaction --env=test
:::

## 23.00 The application needs two running processes {#workery}

This step is the easiest to overlook, because leaving it out breaks nothing. After installation
and starting the web server, an order goes through: `POST /orders` returns a redirect, a flash message reports
success, and the detail page renders. After that, nothing happens.

:::code{language="bash" filename="terminal"}
# state after submitting an order when the workers are not running
order            confirmed  (saga_in_progress = 1)
order_dashboard  0 rows
reporting_orders 0 rows
outbox           1 row in the pending state
:::

The order stays locked by a process that never started, so it cannot even be cancelled –
`isCancellable()` returns `false` and the template does not offer the button. No exception
is thrown anywhere, and there is nothing in the log.

Two **continuously running** processes are missing. The relay picks rows from the outbox and sends them to the bus;
the worker processes them:

:::code{language="bash" filename="terminal – two separate terminals"}
php bin/console app:outbox:dispatch --time-limit=3600
php bin/console messenger:consume async_events async_commands --time-limit=3600
:::

In production, supervisord or systemd keeps them running, as the
[Outbox chapter](/outbox-pattern#relay) describes. During development, two terminal windows are enough.
Without them, the application only collects orders that nobody processes.

## 23.01 Example: an e-commerce application {#e-commerce}

A slice of an online store covering the cart and orders has two Bounded Contexts: **Cart** (a purchase in progress)
and **Ordering** (a confirmed transaction). The domain event `CartCheckedOut` passes between them,
and the Ordering context reacts to it by creating an `Order` aggregate.

:::diagram{fig="23.1-A" title="Online store: the Cart and Ordering Bounded Contexts" src="images/diagrams/7_examples/eshop/diagram.svg"}
:::

### Project structure {#e-commerce-structure}

:::code{language="bash" filename="src/ structure"}
src/
├── Cart/                      # Bounded Context: Cart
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
├── Ordering/                  # Bounded Context: Orders (layers)
│   ├── Domain/Model/Order.php          # Aggregate Root
│   ├── Domain/ValueObject/OrderId.php, CustomerId.php, ProductId.php
│   ├── Domain/Event/OrderPlaced.php
│   ├── Application/Command/PlaceOrder.php
│   ├── Application/Handler/PlaceOrderHandler.php
│   ├── Application/Listener/PlaceOrderOnCartCheckedOut.php
│   └── Infrastructure/Http/PlaceOrderController.php
└── SharedKernel/Domain/{Money.php, Exception/DomainException.php}
:::

Cart is split into feature slices. Ordering keeps the Domain, Application, and Infrastructure layers
as in the rest of the book, so the command and the handler can be taken over from the Outbox chapter without changing
the namespace.

### The Cart aggregate {#cart-aggregate}

The `Cart` aggregate guards three rules: for the same `productId`, it increases the quantity of the existing
item instead of adding a new one, an empty cart never becomes an order, and a cart is checked out
only once. Both methods that carry invariants have a full body; the rest
stays a skeleton:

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
        // INVARIANT: one item per product – quantities add up, the line is not duplicated.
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
        // INVARIANT: an empty cart does not produce an order.
        if ($this->items->isEmpty()) {
            throw EmptyCartException::withId($this->id);
        }

        // INVARIANT: a cart is checked out once. Without this, a double click or
        // a retry would produce two events, and therefore two orders.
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
    public function totalAmount(): Money { /* sum over items */ }
    private function findItem(ProductId $productId): ?CartItem { /* ... */ }
}
:::

The full implementation, including the Doctrine mapping (`#[ORM\OneToMany]`, `cascade`, `orphanRemoval`,
an optimistic lock via `#[ORM\Version]`), is shown in [Aggregate Design](/navrh-agregatu) and
[Implementation in Symfony 8](/implementace-v-symfony).

### Command handler: AddItemToCart {#add-item-handler}

A thin application handler: it loads the aggregate, delegates the domain logic, and saves.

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

The `ProductRepository` interface exists in the Cart context only as a port. Its implementation is deliberately
absent from the structure: it comes from the Catalog context, which the example leaves out.

The full CQRS implementation with validation, authorization, and the outbox is shown in the [CQRS](/cqrs) and
[Outbox Pattern](/outbox-pattern) chapters.

### From cart to order {#cart-checkout-to-order}

Checkout is the only place where the two contexts meet. Cart knows nothing about orders;
it records an event, and for Cart the work ends there. The event carries a copy of the data, not the cart's
entities, because the contexts know each other only through identifiers and values.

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

On the other side of the boundary stands a listener of the Ordering context. It translates the foreign vocabulary into a command
of its own context: the cart's `UserId` becomes the order's `customerId`.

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
        // The listener itself saves nothing. event.bus has no doctrine_transaction,
        // so save() without a flush would write nothing and nobody would pick up
        // OrderPlaced. The command handler takes care of the transaction, confirmation, and outbox.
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

The `PlaceOrder` command is the same one as in the Outbox Pattern chapter, including the FQCN
`App\Ordering\Application\Command\PlaceOrder`. Messenger looks up the handler by class, so
a copy in a different namespace would end in `NoHandlerForMessageException`. The canonical
[handler](/outbox-pattern#place-order-handler-heading) creates the order via `placeWithItems()`,
confirms it, and stores the integration event in the outbox in the same transaction.

For brevity, the listener subscribes directly to the domain event of the Cart context. In production, Cart would
publish an integration event, the way Ordering does with `OrderPlacedIntegrationEvent`. At the latest
when the Ordering context becomes a separate service, it needs its own integration DTO populated
from the message payload. The reasons are covered in
[DDD and Microservices](/ddd-a-microservices). Reliable delivery between contexts is not
something the bus provides by itself; that is the job of the [Outbox Pattern](/outbox-pattern).

## 23.02 Example: a blog {#blog}

The blog is a single Bounded Context with a single aggregate, `Post`, and slices for creating a
post, adding a comment, the listing, and the detail page. `Comment` is an entity inside the aggregate.

:::diagram{fig="23.2-A" title="Blog: domain model and feature slices" src="images/diagrams/7_examples/blog/diagram.svg"}
:::

### Project structure {#blog-structure}

:::code{language="bash" filename="src/ structure"}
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

### The Post aggregate {#post-aggregate}

The `Post` aggregate comes into existence through the named constructor `create()`. It enforces the invariants
(a title of 3–255 characters, non-empty content), and the new instance records `PostCreated`. The constructor
stays private and does not record the event, otherwise reconstitution from the database would emit it again.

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
        // INVARIANT: the title has 3–255 characters and the content is not empty.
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
        // INVARIANT: no comment is added to a closed discussion.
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

`Comment` is an inner entity of the aggregate, not a separate aggregate root. It is created only through
`Post::addComment()`, so the “closed discussion” invariant cannot be bypassed. The aggregate boundary
and its consequences for concurrent writes are covered in [Aggregate Design](/navrh-agregatu).

### Command handler: CreatePost {#create-post-handler}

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

The handler returns nothing, and the post identifier arrives in the command. The controller
generates it via `PostId::generate()` before the dispatch. Returning the ID from the handler via
`HandledStamp` is the other option, but with an asynchronous transport the result never reaches the caller;
the two variants are compared in the [Should commands return a value?](/cqrs#command-navratova-hodnota-heading) section of CQRS.

The read model for the post listing belongs outside the write repository: pagination, sorting
by date, projections from events. It is covered in [ViewModels and read models](/cqrs#view-models)
and in [Read Models, Projections, and Performance](/vykonnostni-aspekty).

## 23.03 Example: user management {#user-management}

The **UserManagement** Bounded Context holds a single aggregate, `User`, and three slices: registration,
authentication, and profile. The aggregate integrates with Symfony Security (it implements `UserInterface`).

:::diagram{fig="23.3-A" title="User management: feature slices" src="images/diagrams/7_examples/users/diagram.svg"}
:::

### Project structure {#user-mgmt-structure}

:::code{language="bash" filename="src/ structure"}
src/
└── UserManagement/            # Bounded Context: User management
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

### The User aggregate {#user-aggregate}

The `User` aggregate implements Symfony's `UserInterface` for the Security component. The `Email` value
object validates the format in its constructor, and `HashedPassword` encapsulates the hashing logic.

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (skeleton, UserInterface variant)"}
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

    public function changeEmail(Email $newEmail): void { /* invariant: new != old */ }
    public function rename(UserName $newName): void { /* ... */ }

    // UserInterface – Symfony 8 removed eraseCredentials() from the interface
    public function getRoles(): array { return ['ROLE_USER']; }
    public function getUserIdentifier(): string { return $this->email->value; }
    public function getPassword(): ?string { return $this->hashedPassword->value; }
}
:::

This is a simplified variant of the reference implementation from
[Implementation in Symfony 8](/implementace-v-symfony#entities). The `register()` signature
and the `UserName`, `Email`, and `HashedPassword` value objects are the same, and the `UserRegistered` event
is recorded in the `register()` factory method, never in the constructor. The small example makes one compromise:
`UserInterface` is implemented directly by the aggregate, whereas in the full architecture it
belongs to an adapter in the infrastructure layer (see
[Authorization in DDD](/autorizace-v-ddd)). `final` on an entity mapped by Doctrine works here,
because with native lazy objects enabled (PHP 8.4, ORM 3.4+), Doctrine does not extend the entity.

The password hash should not travel into the session. The `PasswordAuthenticatedUserInterface` documentation
offers `__serialize()` on the entity for this: the hash can be left out of the serialization, or replaced with a
`crc32c` fingerprint. The second variant preserves the behavior that a password change invalidates logged-in sessions.

### Command handler: RegisterUser {#register-user-handler}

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
        // Input normalization (trim, lowercase) belongs in fromUserInput();
        // the Email constructor only validates.
        $email = Email::fromUserInput($command->email);

        $user = User::register(
            UserId::generate(),
            new UserName($command->name),
            $email,
            HashedPassword::fromPlainText($command->password),
        );

        try {
            $this->users->save($user);
            // Flush manually: the unique constraint is evaluated only here, and the translation
            // into a domain exception has to happen inside the try block.
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateEmailException::with($email, $e);
        }
    }
}
:::

Email uniqueness is guaranteed by a database constraint, not by a `findByEmail()` check
before the write, which concurrent registrations get around. The race condition
and both layers of protection are analyzed in
[The race condition in the naive variant with `findByEmail()`](/implementace-v-symfony#register-race-heading).

Authorization of the user after login is covered in [Authorization in DDD](/autorizace-v-ddd):
four layers of access, the Voter, and domain invariants.

## 23.04 Three projects side by side {#tri-projekty-vedle-sebe}

The examples differ in domain complexity and in the number of contexts. The comparison shows what each
variant requires and where its structure hits a ceiling:

| | Online store | Blog | User management |
|---|---|---|---|
| **Domain complexity** | Medium: invariants in the cart, the checkout → order state transition | Low: title and content validation, closing the discussion under a post | Low to medium: unique email, password hash, integration with Security |
| **Number of Bounded Contexts** | 2 (Cart, Ordering) | 1 | 1 |
| **Patterns used** | Aggregates, value objects, a domain event between contexts, CQRS, repository | An aggregate with an inner entity, named constructor, CQRS slices, repository | An aggregate with `UserInterface`, the `Email` and `HashedPassword` value objects, repository |
| **What changes as it grows** | Payment, Inventory, and Shipping contexts appear; checkout becomes a process run by a [saga](/sagy-a-process-managery); event publishing gets an [outbox](/outbox-pattern) | Moderation and content versioning call for a separate Comment context and a read model for listings | Roles, permissions, and SSO split Identity from Profile; authorization rules move into [voters](/autorizace-v-ddd) |
| **When the structure stops being enough** | When synchronous communication between contexts starts creating dependency chains – then fully asynchronous integration takes over | As soon as an editorial and approval workflow appears, a single context with a CRUD core is no longer enough | When the number of “who may do what” rules outgrows the aggregate – the rules belong in a separate authorization layer |

The decision about how deep the stack goes follows from the domain, not from the technology. Strategic
and tactical design at full scale (multiple contexts, CQRS, domain events, outbox) pays off where
the domain carries non-trivial invariants, several teams work on the system, and its individual parts
evolve at different speeds. The online store in this chapter heads that way: two contexts
and an event between them are the first step, and the rest comes with growth.

The middle path covers projects like the blog or user management: an aggregate with a repository,
no separate read models, and no multiple contexts. Domain rules exist
and deserve encapsulation, but reading stays trivial and the team small. There is one signal for the next
step: once listings start hydrating aggregates only to display them,
it is time for a separate read model.

Where there are no rules at all and the application only moves data between a form and a table,
DDD only costs time. Symfony forms, Doctrine entities, and generic
CRUD controllers handle such a case more cheaply. The boundary between the two worlds is covered in
[When Not to Use DDD](/kdy-nepouzivat-ddd).

## 23.05 Conclusion {#zaver}

All three examples follow the same chain: controller → command bus → handler → aggregate →
repository → event. Variations in the number of Bounded Contexts, the number of aggregates, and the integration with Symfony
Security do not change that skeleton. Domain invariants belong in the aggregate, the handler carries the application
orchestration, and the repository holds the infrastructure.

The samples occupy the middle of that chain. Controllers, Doctrine mapping, and repository implementations
stay in [Implementation in Symfony 8](/implementace-v-symfony), where they have room for detail.

The whole project, from Event Storming through the Context Map to read models with reconciliation,
is worked through in the following [Case Study](/pripadova-studie).

:::faq{}
- question: Why do all three examples combine vertical slices and CQRS?
  answer: 'A vertical slice determines how to organize code (by feature); CQRS separates reads from writes. They complement each other: each feature has its own command or query handler. A command works with an aggregate, and a query returns a ViewModel for the response. The combination repeats in the samples on purpose. The exception is the Ordering context in the online store, which keeps layers so that it matches the canonical code from the Outbox chapter; public reference projects such as <code>CodelyTV/php-ddd-example</code> also use a similar split by use case with a CQRS bus.'
- question: Can the structure from these examples be taken over directly into a production project?
  answer: 'The samples are deliberately simplified – they lack complete authentication and authorization, transactional coordination between aggregates, retry logic, and more complex domain rules. What can be taken over are the principles: separating the domain and infrastructure layers, splitting by feature, and the CQRS bus. The directory structure serves as a starting template and grows with the real needs of the project. The recommended long-term architecture is described in <a href="/implementace-v-symfony">Implementation in Symfony 8</a>.'
- question: Where can I find a full implementation of an aggregate with all its methods?
  answer: 'In the chapters <a href="/navrh-agregatu">Aggregate Design</a> (a complete Order aggregate with invariants, an optimistic lock, domain events, and Doctrine mapping) and <a href="/implementace-v-symfony">Implementation in Symfony 8</a> (a User aggregate with Symfony Security, custom types for value objects, a repository with the Outbox Pattern).'
- question: Why do the blog and user management have only one Bounded Context?
  answer: 'For a summary chapter, simpler cases with a single context are easier to follow. The online store has two contexts (Cart and Ordering) to illustrate communication between contexts through the domain event <code>CartCheckedOut</code>. In a real project, each of the three examples would probably have more contexts (Identity, Billing, Notifications), but that is material for the <a href="/pripadova-studie">Case Study</a>.'
:::
