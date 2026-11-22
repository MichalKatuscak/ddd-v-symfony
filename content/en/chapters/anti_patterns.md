---
route: anti_patterns
path: /en/anti-patterns
title: Anti-Patterns and Common Mistakes
page_title: "Anti-Patterns and Common Mistakes in DDD | DDD Symfony"
meta_description: "The most common anti-patterns in Domain-Driven Design and how to avoid them: anemic model, Primitive Obsession, God Aggregate, and a database shared across contexts."
meta_keywords: "DDD anti-patterns, anemic domain model, Primitive Obsession, God Aggregate, shared database, Bounded Context, domain events, immutable events, over-engineering, Ubiquitous Language, DDD mistakes, Symfony DDD"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Anti-Patterns
schema_type: TechArticle
schema_headline: "Anti-Patterns and Common Mistakes in DDD"
chapter_number: "21"
category: Practice
deck: "Anemic model, Primitive Obsession, oversized aggregate, a database shared between Bounded Contexts, mutable events, and over-engineering. For each anti-pattern, the chapter shows how to spot it in code and how to get rid of it."
reading_time: 27
difficulty: 2
github_examples: null
---

## 21.01 Introduction: why anti-patterns are worth knowing {#uvodem}

What follows is a catalog of code and modeling anti-patterns in DDD. Operational and infrastructure
friction (Doctrine, Messenger, ACL to external APIs, Symfony Form vs. Command) is covered in
[DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli); the decision whether to use DDD at all
belongs to [When Not to Use DDD](/kdy-nepouzivat-ddd).

Teams starting with DDD keep running into the same mistakes, even when they understand the theory. The terms used here (entity, value object, aggregate, Bounded Context) are defined in [DDD Building Blocks](/zakladni-koncepty).

An anti-pattern is an approach developers slide into naturally. It looks right, but it violates DDD principles and, over time, undermines maintainability, testability, and performance. That is why each section below carries two things. The telltale sign is a sentence that tells you whether the problem affects your code. The boundary then marks where the criticized practice stops being a mistake.

The best-known DDD anti-pattern is not here. Big Ball of Mud, an area with no recognizable boundaries, belongs to Context Mapping, because it can be deliberately fenced off and left alone; it is covered in [Anti-pattern: Big Ball of Mud](/context-mapping#big-ball-of-mud).

:::callout{type="note"}
### Classifying common DDD mistakes {#klasifikace-heading}

Mistakes in implementing DDD fall into three categories, depending on where they arise and how much it costs to fix them.

- **Strategic mistakes** – poorly defined Bounded Contexts, ignoring the Ubiquitous Language, a database shared between contexts (21.05, 21.09). They have the most serious impact, because they reach into the architecture of the whole system.
- **Tactical mistakes** – the anemic domain model (21.02), Primitive Obsession (21.03), aggregates that are too large (21.04). They show up at the level of the domain model and break object-oriented principles.
- **Implementation mistakes** – mutable events (21.06), domain logic in the infrastructure layer (21.07), over-engineering (21.08). They arise in a specific implementation and are usually the easiest to fix.
:::

## 21.02 Anti-pattern: anemic domain model {#anemicky-domenovy-model}

The anemic model is one of the most common anti-patterns in object-oriented development, and in DDD it hurts in particular. Martin Fowler popularized the term in a 2003 article [[1]](https://martinfowler.com/bliki/AnemicDomainModel.html). Domain classes (entities, aggregates) serve only as data containers. They contain nothing but getters and setters, and all domain logic sits in the service layer.

To the argument from OOP principles, Fowler added a second one, about cost: the anemic model carries all the costs of a domain model without delivering its benefits. You pay for database mapping, wrapping values, and splitting code into layers, and you get a data structure a plain `SELECT` could have served. The problem is this bill with nothing in return, not a broken rule of OOP.

**Telltale sign.** In *Implementing Domain-Driven Design* (2013), Vaughn Vernon offers a diagnostic test of two questions. Paraphrased: does your entity have only getters and setters, and does the rule that works with its data live in some other class? Two “yes” answers mean anemia. The test is more useful than the definition, because you can apply it directly to a specific file.

:::diagram{fig="21.2-A" title="Anemic vs. rich domain model – where the logic lives" src="images/diagrams/22_anti_patterns/anemic_vs_rich.svg"}
:::

:::callout{type="note"}
### Why is the anemic model a problem? {#anemicky-definice-heading}

- **Broken encapsulation** – according to OOP, data and the behavior that works with it belong together. In an anemic model, the data is in the entity and the logic is elsewhere.
- **The model stops being an abstraction of the domain** – entities with nothing but data do not express the behavior of the domain, only the data schema rewritten as classes. A domain expert recognizes neither processes nor rules in them, and the model loses its value as communication and documentation.
- **Duplicated logic** – rules scattered across service classes get copied, because there is no single clear place for them.
- **Tests need more scaffolding** – a rule moved into a service is tested through that whole service and everything in its constructor. An entity without dependencies is tested with one `new` and one call. The advantage is not unconditional, though: a well-designed application service can be tested without trouble, and an aggregate that needs collaborators for its decision loses the advantage too.
:::

The service layer as such is not the anti-pattern. In the same article, Fowler explicitly defends the Service Layer and rejects only the idea that *all* domain logic should live in it. Under the name “service,” projects therefore hide three different things:

1. An **application service** orchestrates: it loads an aggregate, calls one method on it, saves the result, and dispatches events. It contains no domain rule of its own, and it is fine.
2. A **domain service** carries a rule that does not belong to a single aggregate. Such a rule is a calculation across several aggregates or a policy with external input. It is a legitimate building block; see [domain services](/zakladni-koncepty#domain-services).
3. A **“God service”** holds rules that belong to entities, which themselves have no behavior. Only that is the anemic model.

:::callout{type="warn"}
### Wrong: an anemic User entity and a service layer with the logic {#anemicky-spatny-heading}

The `User` entity carries only getters and setters; all domain logic sits in `UserService`.
:::

:::callout{type="anti"}
### Example: an anemic User entity (wrong)

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (anti-pattern)"}
<?php

declare(strict_types=1);

// WRONG: The entity is only a data container

namespace App\UserManagement\Domain\Model;

class User
{
    private string $id;
    private string $email;
    private string $status;
    private ?string $verificationToken;
    private \DateTimeImmutable $createdAt;

    public function getId(): string { return $this->id; }
    public function setId(string $id): void { $this->id = $id; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): void { $this->email = $email; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }

    public function getVerificationToken(): ?string { return $this->verificationToken; }
    public function setVerificationToken(?string $token): void { $this->verificationToken = $token; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $dt): void { $this->createdAt = $dt; }
}

// WRONG: All domain logic in a service class
class UserService
{
    public function activateUser(User $user, string $token): void
    {
        if ($user->getStatus() !== 'pending') {
            throw new \DomainException('User is not pending activation.');
        }
        if ($user->getVerificationToken() !== $token) {
            throw new \DomainException('Invalid verification token.');
        }
        $user->setStatus('active');
        $user->setVerificationToken(null);
    }

    public function deactivateUser(User $user): void
    {
        if ($user->getStatus() !== 'active') {
            throw new \DomainException('User is not active.');
        }
        $user->setStatus('inactive');
    }
}
:::
:::

:::callout{type="note"}
### Right: a User entity with rich domain logic {#anemicky-spravny-heading}

Domain logic belongs directly in the entity. The entity guards its own invariants and, instead of bare setters, exposes methods with domain names.
:::

:::callout{type="pattern"}
### Example: a rich User entity (right)

The `UserStatus` enum, the `VerificationToken` value object, and the `UserActivated` event
are defined in the chapter [Migrating from CRUD to DDD](/migrace-z-crud#before-after-heading);
here they are used unchanged.

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (excerpt of the target model from Migrating from CRUD to DDD)"}
<?php

declare(strict_types=1);

// RIGHT: The entity contains domain logic. This is the target model
// from Migrating from CRUD to DDD, without Doctrine mapping and without reconstitute(),
// not a replacement for the canonical User from Implementation in Symfony 8.
// UserDeactivated(UserId, \DateTimeImmutable) and UserNotActiveException::forUser(UserId)
// have the same structure as UserActivated and UserAlreadyActivatedException;
// the book does not list them.

namespace App\UserManagement\Domain\Model;

use App\SharedKernel\Domain\AggregateRoot;
use App\UserManagement\Domain\Event\UserActivated;
use App\UserManagement\Domain\Event\UserDeactivated;
use App\UserManagement\Domain\Event\UserRegistered;
use App\UserManagement\Domain\Exception\InvalidVerificationTokenException;
use App\UserManagement\Domain\Exception\UserAlreadyActivatedException;
use App\UserManagement\Domain\Exception\UserNotActiveException;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\UserName;
use App\UserManagement\Domain\ValueObject\UserStatus;
use App\UserManagement\Domain\ValueObject\VerificationToken;

final class User extends AggregateRoot
{
    public readonly UserId $id;
    private UserName $name;
    private Email $email;
    private readonly HashedPassword $hashedPassword;
    private UserStatus $status;
    private ?VerificationToken $verificationToken;
    public readonly \DateTimeImmutable $createdAt;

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
        $this->status = UserStatus::PendingVerification;
        $this->verificationToken = VerificationToken::generate();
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

    public function activate(VerificationToken $token): void
    {
        if (!$this->status->isPendingVerification()) {
            throw UserAlreadyActivatedException::forUser($this->id);
        }
        if (!$this->verificationToken->equals($token)) {
            throw InvalidVerificationTokenException::forUser($this->id);
        }
        $this->status = UserStatus::Active;
        $this->verificationToken = null;
        $this->record(new UserActivated($this->id, new \DateTimeImmutable()));
    }

    public function deactivate(): void
    {
        if (!$this->status->isActive()) {
            throw UserNotActiveException::forUser($this->id);
        }
        $this->status = UserStatus::Inactive;
        $this->record(new UserDeactivated($this->id, new \DateTimeImmutable()));
    }

    public function name(): UserName { return $this->name; }
    public function email(): Email { return $this->email; }
    public function hashedPassword(): HashedPassword { return $this->hashedPassword; }
    public function status(): UserStatus { return $this->status; }
    public function verificationToken(): ?VerificationToken { return $this->verificationToken; }
}
:::
:::

The `activate()`, `deactivate()`, and `register()` methods replace generic setters. Because the entity guards its invariants itself, nobody from outside can push it into an inconsistent state.

:::callout{type="note"}
### Getters and setters are no longer a reliable symptom {#php84-priznaky-heading}

Fowler's 2003 diagnosis relied on the shape of the code. A `getX()` / `setX()` pair meant a data container. PHP 8.4 weakens that signal. Asymmetric visibility, `public private(set) UserStatus $status` [[4]](https://wiki.php.net/rfc/asymmetric-visibility-v2), exposes a property for reading and keeps writes inside the class; property hooks [[5]](https://www.php.net/manual/en/language.oop5.property-hooks.php) remove most hand-written accessor methods. An entity without a single getter can therefore be as anemic as one with twenty.

The symptom that remains is **public writes to state without a domain name**. The line `$user->status = UserStatus::Active;` in the application layer is the same thing as `setStatus('active')`, only shorter. The value objects in this book do not use hooks, because hooks cannot be combined with `readonly` properties [[5]](https://www.php.net/manual/en/language.oop5.property-hooks.php).
:::

### When the anemic model is not a mistake {#anemicky-kdy-nevadi}

Fowler himself admits that a domain model is not always the best tool and points to Transaction Script [[2]](https://martinfowler.com/eaaCatalog/transactionScript.html). It is a legitimate pattern from *Patterns of Enterprise Application Architecture* that organizes logic by procedures, one per request. In a domain with five rules, a procedure tends to read better than the six classes around it. The choice between the patterns is part of the decision about the subdomain type; see [When Not to Use DDD](/kdy-nepouzivat-ddd#hybrid-subdomain).

The second objection comes from the functional school. Mark Seemann shows that encapsulation is not the same as a method on an object. The same guarantee comes from a type that cannot be constructed into an invalid state, plus a module of functions over it [[3]](https://blog.ploeh.dk/2022/10/24/encapsulation-in-functional-programming/). Data can be separated from behavior. What cannot be separated is validation from data. A record with public fields that anyone can fill with anything is anemic in the harmful sense, however well the functions over it are written.

**Where the rule stops.** The anemic model is a mistake when you pay the price of a domain model without its benefit. Once you choose a domain model, the rules belong in it. With Transaction Script, there is no anemia to fear; the decision for it has to be stated explicitly, though, and a `Domain/` directory should not pose as a domain model.

## 21.03 Anti-pattern: Primitive Obsession {#primitive-obsession}

Primitive Obsession occurs when developers use primitive data types (`string`, `int`, `float`) where value objects belong. Primitives seem straightforward until validation starts repeating and values get mixed up.

**Telltale sign.** Find the email validation in your project and count how many places it appears in. Three occurrences of the same `filter_var()` over the same value mean the value wants its own type.

:::callout{type="note"}
### Problems caused by Primitive Obsession {#primitive-problemy-heading}

A primitive `string` can hold any value; an `Email` value object guarantees a valid email address. Primitives also lack semantics. The type `string` says nothing about what the value represents, while `Email`, `PhoneNumber`, or `PostalCode` carry that meaning. A single `int` type for all IDs leads to mix-ups: neither PHP's type system nor the IDE catches swapped `$orderId` and `$userId`, since both are just `int`. And without value objects, validation repeats in every place that works with the value.
:::

:::callout{type="warn"}
### Wrong: primitives instead of value objects {#primitive-spatny-heading}

The code below uses primitive types for the email, the amount of money, and the identifiers.
:::

:::callout{type="anti"}
### Example: Primitive Obsession (wrong)

:::code{language="php" filename="src/Order.php"}
<?php

declare(strict_types=1);

// WRONG: Primitives instead of value objects

class Order
{
    private int $id;
    private int $userId;      // int, the same type as $id - a mix-up is possible!
    private string $email;    // any string, no validation
    private float $amount;    // float for money - dangerous because of rounding
    private string $currency; // string "CZK", "EUR"... no constraints

    public function __construct(
        int $id,
        int $userId,
        string $email,
        float $amount,
        string $currency
    ) {
        // Validation (if there is any) is scattered into the constructor
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email');
        }
        if ($amount < 0) {
            throw new \InvalidArgumentException('Amount cannot be negative');
        }
        // ... and it repeats in every other place that works with these values
        $this->id = $id;
        $this->userId = $userId;
        $this->email = $email;
        $this->amount = $amount;
        $this->currency = $currency;
    }
}

/*
 * PHP's type system does not catch the mix-up:
 *
 * function processOrder(int $orderId, int $userId): void { … }
 *
 * $orderId = 42;
 * $userId  = 17;
 *
 * processOrder($userId, $orderId); // passes, both are int
 */
:::
:::

:::callout{type="note"}
### Right: value objects carrying semantics and validation {#primitive-spravny-heading}

Value objects encapsulate validation, prevent mixing up the IDs of different entities, and carry domain semantics.
:::

:::callout{type="pattern"}
### Example: value objects (right)

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/Email.php + Ordering/Domain/ValueObject/OrderId.php + UserManagement/Domain/ValueObject/UserId.php"}
<?php

declare(strict_types=1);

// RIGHT: Value objects with validation and semantics

// --- src/UserManagement/Domain/ValueObject/Email.php ---
namespace App\UserManagement\Domain\ValueObject;

final readonly class Email
{
    public function __construct(public string $value)
    {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(
                sprintf('"%s" is not a valid email address.', $value)
            );
        }
    }

    public static function fromUserInput(string $raw): self
    {
        // Normalization (lowercase, trim) belongs here, not in the constructor.
        return new self(mb_strtolower(trim($raw)));
    }

    public function equals(self $other): bool { return $this->value === $other->value; }
    public function __toString(): string { return $this->value; }
}

// The amount of money is App\SharedKernel\Domain\Money with the Currency enum
// from DDD Building Blocks: an integer in minor units instead of a float, the currency
// as an enum instead of an arbitrary string. It is not defined a second time here.

// --- src/Ordering/Domain/ValueObject/OrderId.php ---
namespace App\Ordering\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

// Strongly typed identifiers - the type system catches a mix-up
final readonly class OrderId
{
    public function __construct(public string $value)
    {
        // Uuid::isValid from symfony/uid accepts all UUID versions -
        // identifiers in this book are created via Uuid::v7(), which
        // a regex restricted to version 4 would reject.
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('Invalid UUID format for OrderId.');
        }
    }
    public function equals(self $other): bool { return $this->value === $other->value; }
}

// --- src/UserManagement/Domain/ValueObject/UserId.php ---
namespace App\UserManagement\Domain\ValueObject;

final readonly class UserId
{
    public function __construct(public string $value) { /* the same validation */ }
}

/*
 * Now PHP's type system catches the mix-up. The snippet belongs in calling code;
 * at file level, PHP would execute it during autoloading and crash the application.
 *
 * function processOrder(OrderId $orderId, UserId $userId): void { … }
 *
 * $orderId = new OrderId('018f4d2e-7a31-7c9e-b4d0-6f2a1c8e5b03');
 * $userId  = new UserId('02b5e8c1-9d44-7f10-a8b7-3e5c9d21f746');
 *
 * processOrder($userId, $orderId);
 * // PHP TypeError: Argument #1 ($orderId) must be of type OrderId, UserId given
 */
:::
:::

`Money` rejects a negative amount on purpose. The direction of the movement is carried by the domain operation, not by the amount: a credit note is a `refund()` call, not a negative sum, so the sign cannot get lost along the way. The definition is in the [Value Objects](/zakladni-koncepty#value-objects) section; the example above therefore does not repeat it.

A value object has its cost too. It pays off where the value meets at least one of three conditions. It carries its own validity rules (`Email`, `BirthNumber`), it has its own operations (`Money::add()`), or it risks being mixed up with another value of the same primitive type (`OrderId` vs. `UserId`). Evans states the criterion from the other side: a value object is an element of the model where you care only about its attributes and logic [[6]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf).

**Where the rule stops.** A `note`, `description`, or `internalComment` field meets none of the conditions. A `Note` class wrapping a `string` without a single rule is exactly the ceremony that [Anti-pattern: over-engineering in simple applications](#over-engineering) warns against. The criterion, then, is not the number of primitives in the code, but duplicated validation and the risk of a mix-up.

## 21.04 Anti-pattern: oversized aggregate (God Aggregate) {#prilis-velky-agregat}

An aggregate boundary is drawn around transactional consistency, that is, around the smallest group of objects that change together in one transaction. An oversized aggregate (“God Aggregate”) gathers under one root entities and logic that do not belong together transactionally, and in doing so it violates the single responsibility principle. Vernon uses the more sober name *large-cluster aggregate* for the same thing; the community sticks with the more dramatic “God.”

**Telltale sign.** Look at the last time an item was added to a collection inside the aggregate. If adding one new row means loading a thousand existing ones, the aggregate boundary follows associations, not invariants.

:::diagram{fig="21.4-A" title="God Aggregate vs. properly split aggregates connected by ID" src="images/diagrams/22_anti_patterns/god_aggregate.svg"}
:::

:::callout{type="note"}
### Problems caused by an oversized aggregate {#agregat-problemy-heading}

- **Performance problems** – loading the whole aggregate from the database is slow when it contains hundreds or thousands of child entities (e.g., all of a customer's orders for an entire year).
- **A silently broken invariant instead of a conflict** – locking works differently than expected. `#[ORM\Version]` on the root is incremented only when properties of the **root** change; adding a child to a `OneToMany` collection leaves it alone. Two concurrent transactions each check the invariant “at most three orders.” Both see two existing orders, both add one, and both succeed, so four remain in the database – with no exception and no log entry. Protection comes only from bumping the root's version manually or from `LockMode::PESSIMISTIC_WRITE`.
- **Tight coupling** – too many entities inside one aggregate make independent development and testing harder.

A God Aggregate also tends to be a symptom of badly defined context boundaries: one unit ends up holding more than a single Bounded Context covers.
:::

:::callout{type="warn"}
### Wrong: a God Aggregate containing too many entities {#agregat-spatny-heading}

The `Customer` aggregate below gathers orders, addresses, payment cards, and reviews. Everything hangs directly under one root.
:::

:::callout{type="anti"}
### Example: an oversized aggregate (wrong)

:::code{language="php" filename="src/Customer.php"}
<?php

declare(strict_types=1);

// WRONG: God Aggregate - too many responsibilities

class Customer
{
    private CustomerId $id;
    private string $name;
    private Email $email;

    /** @var Order[] */
    private array $orders = [];        // The entire order history

    /** @var Address[] */
    private array $addresses = [];     // All of the customer's addresses

    /** @var CreditCard[] */
    private array $creditCards = [];   // Payment cards

    /** @var ProductReview[] */
    private array $reviews = [];       // Product reviews by the customer

    /** @var WishlistItem[] */
    private array $wishlistItems = []; // The customer's wishlist

    // Loading the customer from the DB means loading everything - thousands of records!
    // Updating the customer locks this entire structure.
    // Adding a new order requires the whole aggregate in memory.
}
:::
:::

:::callout{type="note"}
### Right: small aggregates with a clear transactional boundary {#agregat-spravny-heading}

An aggregate is designed around a real transactional need. The customer and their orders are therefore separate aggregates. An order can be created without loading the customer's entire history.
:::

:::callout{type="pattern"}
### Example: properly split aggregates

:::code{language="php" filename="src/Ordering/Domain/Model/Customer.php"}
<?php

declare(strict_types=1);

// RIGHT: Small aggregates with a single, clear responsibility.
// Customer is an illustrative excerpt for this section; DDD Building Blocks
// shows a class of the same name with a loyalty status. Importing Email from the
// UserManagement context is a shortcut of the excerpt: Ordering would keep the contact detail
// in its own value object.

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\SharedKernel\Domain\Money;
use App\UserManagement\Domain\ValueObject\Email;
use App\Ordering\Domain\ValueObject\WishlistId;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\SharedKernel\Domain\AggregateRoot;

// Aggregate 1: Customer - identity and contact details only
final class Customer
{
    // The customer contains only what is part of its identity.
    // The delivery address does not belong to it; the shipment in the Shipping context carries it.
    public function __construct(
        public readonly CustomerId $id,
        private string $name,
        private Email $email,
    ) {
    }

    public function changeEmail(Email $newEmail): void
    {
        if ($this->email->equals($newEmail)) {
            return; // Idempotent change, no state transition
        }
        $this->email = $newEmail;
    }
}

// Aggregate 2: Order - the transactional boundary for one order
final class Order extends AggregateRoot
{
    private OrderStatus $status;

    /** @var OrderItem[] */
    private array $items = [];
    // Creation time. The canonical model has placedAt = confirmation time instead.
    private readonly \DateTimeImmutable $createdAt;

    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId, // Only a reference - not the whole Customer object!
    ) {
        $this->status = OrderStatus::Draft;
        $this->createdAt = new \DateTimeImmutable();
    }

    // A factory with the signature of the canonical Order from Aggregate Design;
    // without it, the private constructor would be unreachable. The canonical version also
    // records OrderPlaced; the excerpt focuses on aggregate boundaries.
    public static function place(OrderId $id, CustomerId $customerId): self
    {
        return new self($id, $customerId);
    }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::notAllowedInState('addItem', $this->status->value);
        }
        $this->items[] = new OrderItem($this, $productId, $quantity, $unitPrice);
    }

    public function confirm(): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Confirmed->value,
            );
        }
        if ($this->items === []) {
            throw EmptyOrderException::cannotConfirm();
        }
        $this->status = OrderStatus::Confirmed;
        $this->record(new OrderConfirmed($this->id, $this->customerId, new \DateTimeImmutable()));
    }

    public function totalAmount(): Money
    {
        // The currency comes from the order items, not from a constant written in the aggregate.
        // If the items disagree on currency, Money::add() reports it.
        $rest = $this->items;
        $first = array_shift($rest);
        if ($first === null) {
            throw EmptyOrderException::cannotBePlaced();
        }

        return array_reduce(
            $rest,
            fn(Money $carry, OrderItem $item) => $carry->add($item->subtotal()),
            $first->subtotal(),
        );
    }
}

// Aggregate 3: Wishlist - an entirely separate domain responsibility
final class Wishlist
{
    /** @var WishlistItem[] */
    private array $items = [];

    public function __construct(
        public readonly WishlistId $id,
        public readonly CustomerId $customerId, // Again, only a reference by ID
    ) {
    }

    public function add(ProductId $productId): void
    {
        foreach ($this->items as $item) {
            if ($item->productId()->equals($productId)) {
                return; // Invariant: each product is on the list at most once
            }
        }
        $this->items[] = new WishlistItem($productId);
    }
}
:::
:::

The rule comes from Vernon's *Effective Aggregate Design* series [[7]](https://www.dddcommunity.org/wp-content/uploads/files/pdf_articles/Vernon_2011_1.pdf). An aggregate holds the root and the necessary minimum of attributes and value-typed properties, nothing more. Vernon adds a point that anti-pattern catalogs usually leave out: aggregates are consistency boundaries, not the result of an effort to design an object graph. If changing one object does not require a consistent change of another in the same transaction, they belong to different aggregates.

**Where the rule stops.** You can also shrink too far. Vernon names both failures: an aggregate assembled for compositional convenience is too large, while an aggregate broken down into individual entities stops protecting the real invariants. The second mistake is harder to find, because it does not show in performance, only later in inconsistent data.

In Doctrine, the most common cause of a large aggregate is the mapping itself. A `OneToMany` association describes a relationship in the database, not a transactional boundary. The fact that a customer *has* orders does not mean the customer's aggregate must contain them. The guide is the invariant that must hold after every commit, not the shape of the schema.

## 21.05 Anti-pattern: a database shared across Bounded Contexts {#sdilena-databaze}

A shared database is one of the most serious strategic anti-patterns. Different contexts share the same tables or reach directly into another context's data. At first it looks pragmatic, but the tight coupling later blocks independent development and deployment.

**Telltale sign.** Go through the migrations of one context and look for a table that belongs to another team. The second symptom is operational: context A cannot be deployed without coordinating with the team of context B, even though their code never meets.

**Where the rule stops.** The mistake is not a single database instance, but a shared schema and a query that crosses the boundary. A modular monolith commonly runs on one database in which each module has its own schema and its own tables. A Shared Kernel with an agreed owner, a read-only replica for reporting, or an analytical context that reads data outside the domain model are not mistakes either. The anti-pattern starts the moment one context reads another context's write model and relies on its shape.

:::callout{type="warn"}
### Wrong: direct access to shared tables {#sdilena-db-spatne-heading}

The *Ordering* and *Billing* contexts access the same `users` table directly. A change to the table's schema in one context immediately affects the other.
:::

:::callout{type="anti"}
### Example: a shared database (wrong)

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/DoctrineOrderRepository.php (anti-pattern: shared database)"}
<?php

declare(strict_types=1);

// WRONG: The Ordering context queries the users table of the UserManagement context directly

namespace App\Ordering\Infrastructure\Repository;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\DBAL\Connection;

class DoctrineOrderRepository
{
    public function __construct(private Connection $connection) {}

    public function findOrdersWithUserDetails(CustomerId $customerId): array
    {
        // A direct JOIN on a table from another Bounded Context!
        return $this->connection->executeQuery(
            'SELECT o.*, u.email, u.billing_address, u.vat_number
             FROM orders o
             JOIN users u ON o.customer_id = u.id   -- the table belongs to the UserManagement context!
             WHERE o.customer_id = :id',
            ['id' => $customerId->value]
        )->fetchAllAssociative();
    }
}

// The Billing context does the same:
namespace App\Billing\Infrastructure;

use Doctrine\DBAL\Connection;
use App\Ordering\Domain\ValueObject\OrderId;

class InvoiceGenerator
{
    public function __construct(private Connection $db) {}

    public function generate(OrderId $orderId): Invoice
    {
        // Again, direct access to the orders table of the Ordering context!
        $data = $this->db->executeQuery(
            'SELECT o.total, u.billing_address, u.vat_number
             FROM orders o JOIN users u ON o.customer_id = u.id
             WHERE o.id = :id',
            ['id' => $orderId->value]
        )->fetchAssociative();
        // ...
    }
}
:::
:::

:::callout{type="note"}
### Right: isolated data with an Anti-Corruption Layer {#sdilena-db-spravne-heading}

Each Bounded Context owns its data. Contexts talk to each other through a defined interface (an Anti-Corruption Layer, integration events, or a public API), not through direct database access.
:::

:::callout{type="pattern"}
### Example: isolated contexts with an ACL (right)

:::code{language="php" filename="src/Billing/Domain/Port/CustomerDataProvider.php"}
<?php

declare(strict_types=1);

// RIGHT: Each context owns its data and communicates through a defined interface

// The Ordering context stores only what it needs for its own logic.
// Billing obtains the customer's data through an Anti-Corruption Layer.

namespace App\Billing\Domain\Port;

use App\Billing\Domain\ValueObject\Address;
use App\Billing\Domain\ValueObject\CustomerId;
use App\Billing\Domain\ValueObject\VatNumber;

// Port (interface) - the Billing context defines what it needs to know about the customer
interface CustomerDataProvider
{
    public function getBillingDataForCustomer(CustomerId $customerId): CustomerBillingData;
}

// CustomerBillingData is a DTO specific to the Billing context - not the User entity!
final class CustomerBillingData
{
    public function __construct(
        public readonly string $fullName,
        public readonly Address $billingAddress,
        public readonly ?VatNumber $vatNumber,
    ) {}
}

// Infrastructure adapter - implemented in the Billing context, calls UserManagement via its API
namespace App\Billing\Infrastructure\Adapter;

use App\Billing\Domain\Port\CustomerBillingData;
use App\Billing\Domain\Port\CustomerDataProvider;
use App\Billing\Domain\ValueObject\Address;
use App\Billing\Domain\ValueObject\CustomerId;
use App\Billing\Domain\ValueObject\VatNumber;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class HttpUserManagementAdapter implements CustomerDataProvider
{
    public function __construct(private readonly HttpClientInterface $httpClient) {}

    public function getBillingDataForCustomer(CustomerId $customerId): CustomerBillingData
    {
        $response = $this->httpClient->request(
            'GET',
            "/internal/users/{$customerId->value}/billing"
        );
        $data = $response->toArray();

        return new CustomerBillingData(
            fullName: $data['full_name'],
            billingAddress: Address::fromArray($data['billing_address']),
            vatNumber: isset($data['vat_number']) ? new VatNumber($data['vat_number']) : null,
        );
    }
}
:::
:::

The synchronous HTTP adapter from the example above is not the only option, and for a [modular monolith](/ddd-a-microservices) it tends to be the most expensive one. Three paths are worth considering, and each has its price.

1. **Calls through an in-process interface.** Context B exposes a port, and context A calls it directly, without a network. The boundary stays intact and no latency is added. The price is a shared deployment and the discipline to keep the port from becoming a passage into the other model.
2. **Synchronous HTTP or gRPC.** A necessity as soon as the contexts run separately. You pay with latency, with upstream outages that spill into your own operation, and with extra work on timeouts and fallback behavior.
3. **Asynchronous replication via events.** Billing listens to the `CustomerBillingDataUpdated` event and keeps a local copy of the data it needs (*read model projection*). The synchronous dependency disappears, and reads have the lowest latency of all three variants. The price is eventual consistency and code to backfill data for a consumer that joins later. Reliable publishing is handled by the [Outbox Pattern](/outbox-pattern).

## 21.06 Anti-pattern: mutable domain events {#mutovatelne-udalosti}

A domain event describes a fact that happened in the past. That is why Evans describes it as ordinarily **immutable** [[6]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf). The “ordinarily” is well placed: adding metadata when the message is published is common, while changing the amount in `OrderPlaced` is a conceptual contradiction. An event that can be overwritten after creation loses its value as a historical record.

Mutable events also do practical harm: in Event Sourcing, in audit logs, and between Bounded Contexts, where the receiving context counts on data that will not change anymore.

**Telltale sign.** Open the event class and look for a setter or a `\DateTime` without `Immutable`. Either one means the past can be rewritten in this system.

In practice, events work with two timestamps. `occurredAt` says when the thing happened in the domain; `recordedAt` says when the system wrote it down. For an event created by a user action, the two values coincide; for an import of historical data or a retroactive cancellation, they can be weeks apart. A single timestamp generated in the constructor is not enough for such a case.

:::callout{type="warn"}
### Wrong: a mutable event with public setters {#udalosti-spatne-heading}

Public setters and a missing `readonly` let the event be changed even after it was created, which breaks the integrity of the historical record.
:::

:::callout{type="anti"}
### Example: a mutable event (wrong)

:::code{language="php" filename="src/OrderPlaced.php"}
<?php

declare(strict_types=1);

// WRONG: A mutable domain event

class OrderPlaced
{
    private string $orderId;
    private string $customerId;
    private float $totalAmount;
    private \DateTime $occurredAt; // A mutable DateTime!

    // Public setters - the event can be changed at will after creation
    public function setOrderId(string $orderId): void
    {
        $this->orderId = $orderId;
    }

    public function setTotalAmount(float $amount): void
    {
        $this->totalAmount = $amount; // Change the total amount of an event? Nonsense!
    }

    public function setOccurredAt(\DateTime $dt): void
    {
        $this->occurredAt = $dt; // The time the event occurred should be fixed
    }

    public function getOrderId(): string { return $this->orderId; }
    public function getTotalAmount(): float { return $this->totalAmount; }
    public function getOccurredAt(): \DateTime { return $this->occurredAt; }
}
:::
:::

:::callout{type="note"}
### Right: an immutable event with readonly properties {#udalosti-spravne-heading}

A domain event is created once and receives its values in the constructor; after that, none of its properties can change. That is exactly what `readonly` properties are for.
:::

:::callout{type="pattern"}
### Example: an immutable domain event (right)

:::code{language="php" filename="src/Ordering/Domain/Event/OrderPlaced.php (variant with two timestamps)"}
<?php

declare(strict_types=1);

// RIGHT: An immutable domain event with readonly properties.
// The canonical shape from DDD Building Blocks (OrderId, CustomerId, occurredAt);
// the only additions are an optional occurredAt in the constructor and recordedAt. The call
// new OrderPlaced($id, $customerId) from Order::place() works unchanged.

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;

final readonly class OrderPlaced
{
    public \DateTimeImmutable $recordedAt;

    public function __construct(
        public OrderId $orderId,
        public CustomerId $customerId,
        // When it happened in the domain. For a regular action, that is now; for a history import, it is not.
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
        // When the system recorded it - infrastructure data, set here for brevity.
        $this->recordedAt = new \DateTimeImmutable();
        // All values are set once in the constructor.
        // There are no setters - the event is immutable.
        // It is read directly through readonly properties ($event->orderId); no accessors are needed.
    }
}
:::
:::

Immutability of the instance does not solve schema versioning, though. As soon as an event outlives a deployment that adds a field to it, you need upcasting or a versioned type name; both are covered in [Event Sourcing](/event-sourcing).

**A related anti-pattern: the event as an application hook.** Names like `CacheShouldBeInvalidated` or `EmailNeedsToBeSent` do not describe a fact; they are a command dressed up as an event. Verraes sorts messages into commands, queries, and information [[8]](https://verraes.net/2015/01/messaging-flavours/); such a name confuses the first category with the third. A domain event says what happened in the domain and does not care who reacts to it. Once its name contains an instruction for the infrastructure, it is a command, not an event.

## 21.07 Anti-pattern: domain logic in the infrastructure layer {#logika-v-infrastrukture}

The infrastructure layer (Doctrine repositories, Symfony Forms, controllers, event listeners) should be thin and delegate all domain logic to the domain. A domain rule in an infrastructure class breaks the layer boundaries and hides where no test will find it.

**Telltale sign.** Open any class in the `Infrastructure/` directory and look for a condition that asks about domain state. The line `if ($user->getStatus() !== 'pending')` in a repository is a rule, not persistence.

:::callout{type="warn"}
### Wrong: domain logic in a Doctrine repository {#infra-spatne-heading}

A repository should only save and load aggregates. Any domain logic in it (calculations, domain rules, state transitions) is an anti-pattern. The example below starts from the class MakerBundle generates. `ServiceEntityRepository` is the default choice in Symfony, so that is where rules stray most often. Doctrine ORM 3 also requires a repository registered via `repositoryClass` to extend `EntityRepository`. All the more reason to separate the domain interface from Doctrine, as the following pair shows.
:::

:::callout{type="anti"}
### Example: domain logic in a repository and a controller (wrong)

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php (anti-pattern)"}
<?php

declare(strict_types=1);

// WRONG: Domain logic in a Doctrine repository

namespace App\UserManagement\Infrastructure\Repository;

use App\UserManagement\Domain\Model\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class DoctrineUserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function activateUser(string $userId, string $token): void
    {
        $user = $this->find($userId);

        // Domain logic directly in the repository - WRONG!
        if ($user->getStatus() !== 'pending') {
            throw new \RuntimeException('User is not pending.');
        }
        if ($user->getToken() !== $token) {
            throw new \RuntimeException('Invalid token.');
        }
        $user->setStatus('active');
        $user->setToken(null);
        $user->setActivatedAt(new \DateTime());

        // The repository calls flush - the application layer should control that
        $this->getEntityManager()->flush();
    }
}

// WRONG: Domain logic in a Symfony controller
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController extends AbstractController
{
    public function activate(Request $request, string $userId): Response
    {
        $user = $this->userRepository->find($userId);
        $token = $request->query->get('token');

        // Domain logic in the controller!
        if (empty($token) || strlen($token) !== 32) {
            return $this->json(['error' => 'Invalid token format'], 400);
        }
        if ($user->getCreatedAt() < new \DateTime('-24 hours')) {
            // Token expiration - a domain rule belongs in the domain, not in the controller!
            $user->setStatus('expired');
            $this->entityManager->flush();
            return $this->json(['error' => 'Token expired'], 400);
        }
        // ...
    }
}
:::
:::

:::callout{type="note"}
### Right: thin infrastructure, a rich domain layer {#infra-spravne-heading}

The controller and the repository are thin orchestrators. Domain logic lives in a domain entity or a domain service.
:::

:::callout{type="pattern"}
### Example: proper layering – logic in the domain (right)

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php (right)"}
<?php

declare(strict_types=1);

// RIGHT: Domain logic in the domain entity (see the section on the anemic model)
// The repository is only a thin persistence adapter

namespace App\UserManagement\Infrastructure\Repository;

use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

class DoctrineUserRepository implements UserRepository
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function save(User $user): void
    {
        $this->em->persist($user);
        // Flush is controlled by the application layer (Unit of Work), not by the repository
    }

    public function findById(UserId $id): ?User
    {
        return $this->em->find(User::class, $id->value);
    }
}

// RIGHT: The application layer (command handler) orchestrates, the domain decides.
// UserManagement is organized by feature; activation belongs to registration.
namespace App\UserManagement\Registration\Command;

use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\Exception\UserNotFoundException;
use App\UserManagement\Domain\ValueObject\VerificationToken;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class ActivateUserHandler
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $eventBus
    ) {}

    public function __invoke(ActivateUser $command): void
    {
        $user = $this->users->findById(new UserId($command->userId));
        if ($user === null) {
            throw new UserNotFoundException($command->userId);
        }

        // The domain logic is in the entity - the handler only orchestrates
        $user->activate(VerificationToken::fromString($command->token));

        $this->em->flush(); // Flush belongs in the application layer

        foreach ($user->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}

// RIGHT: A thin Symfony controller
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController extends AbstractController
{
    public function __construct(private readonly MessageBusInterface $commandBus) {}

    public function activate(Request $request, string $userId): Response
    {
        $this->commandBus->dispatch(new ActivateUser(
            userId: $userId,
            token: $request->query->getString('token'),
        ));

        return $this->json(['status' => 'activated']);
    }
}
:::
:::

The handler dispatches domain events straight to `MessageBusInterface`. This is where a boundary runs that is easy to overlook, and it is not the bus that forms it. The book sends domain and integration events over a single `event.bus`. The difference lies in the class and its contract: a domain event is an internal matter of the context, while an integration event is a public contract toward the outside. When another context hooks a handler directly onto a domain event, the event's shape becomes a public API that can no longer change. Separating the two kinds of events and publishing them reliably to the outside is covered in [Outbox Pattern](/outbox-pattern).

Layer boundaries can also be enforced by a tool, not only by agreement in code review. `deptrac` [[9]](https://packagist.org/packages/deptrac/deptrac) and PHPArkitect [[10]](https://packagist.org/packages/phparkitect/phparkitect) read the static structure of the code and stop a CI build that violates it. A useful minimum is a single rule: `App\*\Domain` must not reference `Symfony\*` or the Doctrine runtime (`EntityManager`, `QueryBuilder`). The rule has deliberate exceptions. The domain needs `Symfony\Component\Uid` for `Uuid::v7()` in identifiers. The book allows the `Doctrine\ORM\Mapping` attributes and `Doctrine\Common\Collections` in the domain (see [Mapping choice: attributes as the default approach](/implementace-v-symfony#mapping-volba-heading)). If the rule also guards dependencies between contexts, it additionally lets through the identifiers of other contexts (`App\*\Domain\ValueObject\*Id`), because aggregates refer to each other by ID. One line of configuration replaces the same discussion repeated on every pull request. Watch out for the package name: the original `qossmic/deptrac` has been abandoned in favor of `deptrac/deptrac`.

## 21.08 Anti-pattern: over-engineering in simple applications {#over-engineering}

The anti-pattern here is not DDD itself, but its ceremony without a complex domain. Aggregates, value objects, and domain events wrap plain database rows that a form and a table would handle.

**Telltale sign.** A trivial change passes through dozens of files in every layer, and the team spends more time on architecture than on the features the business needs.

The less costly path starts with a minimal approach and adds DDD elements only once domain complexity actually shows up. The full decision framework is in [When Not to Use DDD](/kdy-nepouzivat-ddd): seven situations in which to skip DDD, the alternatives to it, and a decision tree.

**Where the rule stops.** Ceremony in itself is not a mistake. In a Core Subdomain, it is an investment that pays back with every change of the rules. The mistake is the same ceremony in a Supporting Subdomain, where nothing changes in a year except the VAT rate.

## 21.09 Anti-pattern: ignoring the Ubiquitous Language {#missing-ubiquitous-language}

When the Ubiquitous Language is ignored, the same domain entity carries different names in different places. The language shared with domain experts stops applying, and developers spend more time translating between layers than modeling. Misunderstandings and bugs follow, and the code stops telling you anything about the domain.

**Telltale sign.** Have a domain expert describe one ordinary case and note every word you cannot find in the code, or that means something else there. The length of the list measures the drift.

:::callout{type="warn"}
### Wrong: different names for the same concept {#ubiq-spatne-heading}

The domain expert talks about the *Policyholder*, the database has a `clients` table, the backend code uses `User`, the frontend says *Account*, and the API endpoint is `/customers`. Every layer speaks a different language.
:::

:::callout{type="anti"}
### Example: inconsistent naming (wrong)

:::code{language="php" filename="src/User.php"}
<?php

declare(strict_types=1);

// WRONG: The same domain entity has different names in different places
// Note: a collage of snippets from different parts of the project, not one real file

// Database table: "clients"
// Domain expert: "Policyholder" (PolicyHolder)
// Backend code:
class User { /* ... */ }         // Why User? The system is for an insurance company!
class Customer { /* ... */ }     // A different name in the same project
class Account { /* ... */ }      // A third name in another module

// API endpoint: GET /api/customers/{id}

// Doctrine entity:
#[ORM\Entity]
#[ORM\Table(name: 'clients')]
class User { /* ... */ }  // Class "User", table "clients" - confusion

// Methods in the code:
function getCustomerById(int $id): User { /* ... */ }   // Returns User, takes a customer
function findUser(int $clientId): Customer { /* ... */ } // Takes a client, returns Customer

// Result: developers constantly translate between layers instead of working on domain logic
:::
:::

:::callout{type="note"}
### Right: a consistent language across all layers {#ubiq-spravne-heading}

The Ubiquitous Language requires investment. Developers have to listen to domain experts, understand their terminology, and carry it consistently into the code. The result is something the domain expert understands too.
:::

:::callout{type="pattern"}
### Example: a consistent Ubiquitous Language (right)

:::code{language="php" filename="src/Insurance/Domain/Model/PolicyHolder.php"}
<?php

declare(strict_types=1);

// RIGHT: One language of the insurance domain across all layers

// Domain expert: "Policyholder" → code: PolicyHolder
// Domain expert: "Insurance policy" → code: InsurancePolicy
// Domain expert: "Insurance claim" → code: Claim
// Domain expert: "Insured event" → code: InsuredEvent

namespace App\Insurance\Domain\Model;

use App\Insurance\Domain\ValueObject\BirthNumber;
use App\Insurance\Domain\ValueObject\ContactDetails;
// The Insurance context's own Money (it has adjustFor()), not App\SharedKernel\Domain\Money.
use App\Insurance\Domain\ValueObject\Money;
use App\Insurance\Domain\ValueObject\PersonName;
use App\Insurance\Domain\ValueObject\PolicyHolderId;
use App\Insurance\Domain\ValueObject\RiskProfile;

// Classes named exactly after the domain vocabulary:
class PolicyHolder
{
    public function __construct(
        private readonly PolicyHolderId $id,
        private PersonName $fullName,
        private BirthNumber $birthNumber, // National personal identification number
        private ContactDetails $contactDetails,
    ) {
    }

    public function fileClaimFor(InsuredEvent $event): Claim
    {
        // A method named in the language of the domain - the domain expert understands it!
        return Claim::open($this->id, $event);
    }
}

class InsurancePolicy
{
    public function __construct(
        private readonly Money $basePremium,
        private readonly \DateTimeImmutable $validFrom,
        private readonly \DateTimeImmutable $validTo,
    ) {
    }

    public function calculatePremium(RiskProfile $riskProfile): Money
    {
        // The method name comes straight from the insurer's domain vocabulary
        return $this->basePremium->adjustFor($riskProfile);
    }

    public function isValidForEvent(InsuredEvent $event): bool
    {
        // The domain expert immediately understands what this method does
        return $this->validFrom <= $event->occurredAt()
            && $this->validTo >= $event->occurredAt();
    }
}

// Database table: policy_holders (not "users" or "clients")
// API endpoint: POST /api/policy-holders/{id}/claims
// Tests: "When a policy holder files a claim for an insured event..."
:::
:::

:::callout{type="note"}
### The domain vocabulary as a living artifact {#ubiq-mapa-heading}

A glossary maps terms of the domain language to classes, methods, and database structures. In the insurance domain, it looks like this: **Policyholder** → `PolicyHolder` and the `policy_holders` table, **Insurance policy** → `InsurancePolicy` and `insurance_policies`, **Insured event** → `InsuredEvent` and the `InsuredEventOccurred` event, **Insurance claim** → `Claim` and `claims`.

The language does not end with class names. It also covers methods, database columns, API endpoints, error messages, and test names. How to keep such a vocabulary alive and which other practices prevent language drift is covered in the section [Ubiquitous Language drift](/ddd-v-praxi-kde-to-boli#c4-language).
:::

## 21.10 Summary: anti-pattern, sign, alternative {#shrnuti}

| Anti-pattern | How you recognize it | A realistic alternative | More in the book |
|---|---|---|---|
| Anemic model | The entity has only getters and setters; the rule over them lives in another class | Rules into the entity, or an acknowledged Transaction Script in a simple subdomain | [Hybrid by subdomain type – DDD where it makes sense](/kdy-nepouzivat-ddd#hybrid-subdomain) |
| Primitive Obsession | The same validation of the same value in three places | A value object where the value has rules or operations, or where a mix-up is a risk | [Value Objects](/zakladni-koncepty#value-objects) |
| Oversized aggregate | You load a collection only to add one item | Split by invariants, references by ID | [Aggregate size and its consequences](/navrh-agregatu#aggregate-size) |
| Shared database | A migration of one context touches another team's table | Port and adapter, replication via events, separate schemas in a monolith | [Bounded Context and Context Mapping](/context-mapping) |
| Mutable event | The event has a setter or a mutable `DateTime` | `readonly` properties, both `occurredAt` and `recordedAt` | [Domain Events](/zakladni-koncepty#domain-events) |
| Logic in infrastructure | A condition over domain state in the `Infrastructure/` directory | Rule into the entity, orchestration into the handler, boundaries into CI | [Doctrine vs. the domain model](/ddd-v-praxi-kde-to-boli#doctrine) |
| Over-engineering | A trivial change passes through dozens of files | Choose the extent of DDD by subdomain type | [When Not to Use DDD](/kdy-nepouzivat-ddd) |
| Language drift | The expert uses a word that is not in the code | A glossary in the repository, a review of names with every new feature | [Ubiquitous Language drift](/ddd-v-praxi-kde-to-boli#c4-language) |

None of these anti-patterns comes from not knowing the patterns; they come from convenience. Each one saves work in a given week, and the bill arrives a year later. That is why knowing the telltale sign is more useful than knowing the definition.

Vaughn Vernon covers the anemic domain model at length in *Implementing Domain-Driven Design* (2013), which is also the source of the two-question test from the [opening of section 21.02](#anemicky-domenovy-model). Further titles are listed in [Resources](/zdroje).

:::faq{}
- question: What is an anemic domain model, and how do you recognize it?
  answer: 'At first glance, an anemic model looks like DDD. It contains classes named after aggregates, entities, and value objects. All the logic, however, has been moved into services. The typical signs are getters and setters as the only methods, and classes without a single rule inside. Domain logic ends up in “Service” classes that manipulate the data from outside. The result is procedural code wrapped in object facades. A detailed analysis is in the <a href="#anemicky-domenovy-model">Anti-pattern: anemic domain model section</a>.'
- question: Is the anemic model always a mistake?
  answer: 'No. In his article on the anemic model, Fowler himself writes that a domain model is not always the best tool, and he points to Transaction Script. In a domain with only a handful of rules, one procedure per use case reads better than a layer of classes around it. The anemic model is a mistake when you pay the price of a domain model (mapping, wrapping values, splitting into layers) and get no benefit for it. Both sides of the argument are discussed in the <a href="#anemicky-kdy-nevadi">When the anemic model is not a mistake section</a>.'
- question: Why is Primitive Obsession a problem?
  answer: 'Primitive Obsession means using primitive types (<code>string</code>, <code>int</code>, <code>float</code>) where a domain concept belongs. Instead of an <code>Email</code> type, a <code>string</code> is passed around; instead of <code>Money</code>, a <code>float</code> and <code>string</code> pair. As a result, validation and rules are repeated at every call site, or they are forgotten. A value object with a single place of validation removes these duplicates, and the type gives context about what the value represents. Analysis and examples are in the <a href="#primitive-obsession">Anti-pattern: Primitive Obsession section</a>.'
- question: How do you tell that an aggregate is too large?
  answer: 'A God Aggregate typically shows three symptoms. The aggregate contains dozens of inner entities. Loading it hydrates thousands of rows into memory, even when the operation does not need them. Or concurrent operations on different parts silently break an invariant, because the root version does not catch the change in a collection. If two methods of an aggregate deal with mutually independent rules and share no invariant, they are probably two separate aggregates. The aggregate boundary should follow the boundary of transactional consistency – nothing more. A practical refactoring example is in the <a href="#prilis-velky-agregat">Anti-pattern: oversized aggregate (God Aggregate) section</a>.'
- question: Why is a shared database between Bounded Contexts a problem?
  answer: 'A shared database formally keeps the data together, but in fact it erases the boundaries between Bounded Contexts. A schema change in one context can break another, concepts get mixed, and one team''s model starts to depend on another''s. The right solution is for each Bounded Context to own its data and for communication to go through a defined interface (an API, events), not through a shared table. A detailed analysis is in the <a href="#sdilena-databaze">Anti-pattern: a database shared across Bounded Contexts section</a>.'
- question: Does a domain event have to be immutable?
  answer: 'Yes, as far as its content goes; adding technical metadata at publication is common. A domain event describes something that has already happened: <code>OrderPlaced</code>, <code>PaymentSucceeded</code>. And the past cannot be changed. An event without setters, with immutable attributes and a timestamp created at construction, is safe to share between handlers, persist in an event store, and use for reconstructing state after the fact. A mutable event leads to race conditions, nondeterministic processing, and an inconsistent audit trail. See the <a href="#mutovatelne-udalosti">Anti-pattern: mutable domain events section</a>.'
:::
