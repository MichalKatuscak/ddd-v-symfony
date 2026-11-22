---
route: basic_concepts
path: /en/basic-concepts
title: DDD Building Blocks
page_title: "DDD Building Blocks: Core Concepts of Domain-Driven Design | DDD Symfony"
meta_description: "The building blocks of tactical DDD: entities, value objects, aggregates, repositories, domain events, and domain services, with examples in PHP 8.4+ and Symfony 8."
meta_keywords: "DDD concepts, entities, value objects, aggregates, aggregate roots, domain services, repositories, domain events, Symfony implementation"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-28
breadcrumb_name: DDD Building Blocks
schema_type: TechArticle
schema_headline: "DDD Building Blocks: The Core Concepts of Domain-Driven Design"
chapter_number: "06"
category: Tactics
deck: "Entities, Value Objects, aggregates, repositories, and domain events. For each building block, the chapter shows which problem it solves and what it looks like in PHP 8.4 and Symfony 8."
reading_time: 19
difficulty: 2
github_examples: Chapter03_BasicConcepts
---

## 06.01 Bounded Contexts {#bounded-contexts}

The word “customer” means something different in marketing than in billing. A team
that merges both meanings into one class ends up with a model full of fields, half of
which mean nothing in any given use. A Bounded Context is an explicitly delimited area
inside which one consistent model and one vocabulary apply
[[1]](https://martinfowler.com/bliki/BoundedContext.html). Different contexts therefore
have deliberately different models. The topic is strategic: the overall frame is given
in [What Is Domain-Driven Design](/co-je-ddd), and the relationships and integration
between contexts are covered in
[Bounded Context and Context Mapping](/context-mapping). The
[Case Study](/pripadova-studie#discovery) shows a real system split into five contexts.
Here, a context serves only as the boundary inside which the tactical building blocks
live.

:::diagram{fig="06.1-A" title="Bounded Contexts" src="images/diagrams/5_bounded_contexts/diagram.svg"}
:::

## 06.02 Ubiquitous Language {#ubiquitous-language}

When the code talks about `Customer` and the product team about a “user,” every
conversation about requirements starts with a translation. Meanings get lost in it.
Ubiquitous Language is a single vocabulary that developers agree on with domain experts
and that then applies consistently in code, documentation, and everyday conversation
[[2]](https://martinfowler.com/bliki/UbiquitousLanguage.html).
Why the language emerges and how it is built is described in
[What Is Domain-Driven Design](/co-je-ddd). Where one language ends and another begins
is set by the Bounded Context boundary; the relationships between contexts are covered in
[Bounded Context and Context Mapping](/context-mapping).

:::diagram{fig="06.2-A" title="Ubiquitous Language" src="images/diagrams/4_ubiquitous_language/diagram.svg"}
:::

## 06.03 Entities {#entities}

What tells two users with the same name and email apart is identity. An entity is a
domain object that carries its own identifier and keeps it for its whole life.
In the *DDD Reference*, Evans writes that such an object is defined by a thread of
continuity and identity, not by its attributes [[3]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf).
The name, address, and email can all change – the identity stays.

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (without persistence)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\Model;

use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\UserId;

class User
{
    public readonly \DateTimeImmutable $createdAt;

    public function __construct(
        // The identity is a public readonly property, just like in the canonical
        // User from the Implementation in Symfony chapter. The rest of the book
        // reads it as `$user->id`, not through a getter.
        public readonly UserId $id,
        private string $name,
        private Email $email,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function changeName(string $name): void
    {
        $this->name = $name;
    }

    public function changeEmail(Email $email): void
    {
        $this->email = $email;
    }

    public function equals(self $other): bool
    {
        return $this->id->equals($other->id);
    }
}
:::

### Entity equality {#entity-equality}

Two entities are the same exactly when they have the same ID. That is why `equals()`
compares identifiers only. The `==` operator does not fit, because it compares all
properties at once. The same user loaded twice from the database passes, but as soon as
one of the instances changes its email, `==` marks it as a different entity, even though
the identity has not changed. The `===` operator, in turn, compares instances in memory.
Within one EntityManager, Doctrine returns the same instance for the same ID thanks to
the Identity Map. An entity obtained twice independently (once by deserializing a
message, once from the database, or reloaded after `$em->clear()`) exists as two
instances, though, and `===` returns `false` even when both are the same domain entity.

### Where identity comes from {#entity-identity}

The `User` example receives its `UserId` through the constructor and does not care where
it came from. In *Implementing Domain-Driven Design* (2013), Vernon lists four ways an
identity can come into being. The user provides the value (User Provides Identity), the
application generates it (Application Generates Identity), the persistence mechanism
generates it (Persistence Mechanism Generates Identity), or another Bounded Context
assigns it (Another Bounded Context Assigns Identity) [[4]](https://www.informit.com/store/implementing-domain-driven-design-9780321834577).

The book chooses the second one. An aggregate that gets its identifier only from the
database does not have one when it is created. It therefore cannot record an event about
its own creation, and no other aggregate can refer to it. Matthias Noback reaches the
same conclusion and recommends creating the ID before the object comes into existence
[[5]](https://matthiasnoback.nl/2018/05/when-and-where-to-determine-the-id-of-an-entity/).
Identifiers in this book are therefore created with `Uuid::v7()` from the `symfony/uid`
package. The documentation recommends this version over versions 1 and 6 for its better
entropy and stricter chronological ordering [[6]](https://symfony.com/doc/current/components/uid.html).

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/UserId.php (basic form)"}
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
            throw new \InvalidArgumentException('UserId must be a valid UUID');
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

    // Doctrine converts the identity to a string on every persist().
    // Without __toString(), saving fails right away – see the implementation chapter.
    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
:::

The other identifiers in the book have the same shape and differ only in name and error
message. Because they appear throughout, they are collected here:

:::code{language="php" filename="src/Ordering/Domain/ValueObject/OrderId.php + CustomerId.php + ProductId.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

// Identity of the canonical Order aggregate. Doctrine converts it to a string
// on every persist(), so __toString() is not cosmetic here - without it,
// saving ends with the message "could not be converted to string".
final readonly class OrderId
{
    public function __construct(public string $value)
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('OrderId must be a valid UUID');
        }
    }

    public static function generate(): self { return new self((string) Uuid::v7()); }

    public static function fromString(string $value): self { return new self($value); }

    public function equals(self $other): bool { return $this->value === $other->value; }

    public function __toString(): string { return $this->value; }
}

final readonly class CustomerId
{
    public function __construct(public string $value)
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('CustomerId must be a valid UUID');
        }
    }

    public static function generate(): self { return new self((string) Uuid::v7()); }

    public static function fromString(string $value): self { return new self($value); }

    public function equals(self $other): bool { return $this->value === $other->value; }

    public function __toString(): string { return $this->value; }
}

final readonly class ProductId
{
    public function __construct(public string $value)
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('ProductId must be a valid UUID');
        }
    }

    public static function generate(): self { return new self((string) Uuid::v7()); }

    public static function fromString(string $value): self { return new self($value); }

    public function equals(self $other): bool { return $this->value === $other->value; }

    public function __toString(): string { return $this->value; }
}
:::

The repetition is deliberate. A shared parent would save lines, but it would weaken type
checking. An `equals(self $other)` method inherited from the parent accepts any
subclass, so comparing a `CustomerId` with a `ProductId` passes without an error. The
same holds for every signature that accepts the parent. Preventing exactly that is what
typed identifiers are for. The [Aggregate Design](/navrh-agregatu#references-by-id)
chapter also shows `OrderId` written out in full.

A natural identifier is acceptable too. Evans explicitly allows both options: the
identity can come from outside, or it is an artificial value the system creates for
itself [[3]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf).
Even a national ID number, an ISBN, or a company registration number is less stable than
it looks, though: they change, and they are sometimes assigned incorrectly or issued twice. Whoever uses
one as an aggregate's primary identity inherits all of its exceptions. The safer route
is to keep an artificial ID and carry the natural key as an ordinary attribute with a
unique index.

## 06.04 Value Objects {#value-objects}

Two emails with the same text are not “two addresses” but one value.
A value object has no identity; only its attributes matter. Because it has no identity,
nothing prevents keeping it immutable, and Evans recommends doing so
[[3]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf).
It is compared by value, not by reference.
There is a practical argument for value objects too. Scattered primitives such as
`string $email`, `int $priceInCents`, and `string $currency` are a code smell Fowler
named Primitive Obsession
[[7]](https://martinfowler.com/books/refactoring.html); before-and-after examples are in
[Anti-Patterns and Common Mistakes](/anti-vzory#primitive-obsession).

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/Email.php (basic form)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\ValueObject;

final readonly class Email
{
    public function __construct(
        public string $value,
    ) {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email address');
        }
    }

    public static function fromUserInput(string $raw): self
    {
        // Input normalization (lowercase, trim) belongs here, not in the constructor.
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

`Email` holds a single string as a `public readonly` property; a getter would only add
noise. The constructor guards the format, and the named factory `fromUserInput()`
normalizes input from forms. The class has no ID and no setters, and two emails are
equal exactly when they hold the same value. The class is `final readonly`, so nobody
can extend it or change it after creation.

:::callout{type="note"}
### What `readonly` costs {#readonly-cost-heading}

A `readonly` property accepts a value only once and only from inside the class (since
PHP 8.4, also from a subclass).
For `Email` with a single field, that is no problem. For an object with five fields, it
means every method like `withCurrency()` has to spell out `new self(...)` with all the
fields. PHP 8.3 allowed reinitialization inside `__clone()`
[[8]](https://wiki.php.net/rfc/readonly_amendments), and PHP 8.5 added `clone with`.
The book targets PHP 8.4, so `clone with` stays a side note. A harder limit is
elsewhere: property hooks are incompatible with `readonly`, as the manual states
directly [[9]](https://www.php.net/manual/en/language.oop5.property-hooks.php).
Validation in a hook and `readonly` therefore exclude each other, and the book chooses
`readonly`.
:::

### Money and Currency {#money}

The second value object the book keeps coming back to combines several values.
`Money` joins an amount and a currency into a concept that cannot be split apart.

:::code{language="php" filename="src/SharedKernel/Domain/Money.php + Currency.php"}
<?php

declare(strict_types=1);

// Money is used by Ordering, Billing, and Pricing – hence the Shared Kernel,
// just like AggregateRoot, not the domain folder of a single context.
namespace App\SharedKernel\Domain;

enum Currency: string
{
    case CZK = 'CZK';
    case EUR = 'EUR';
    case USD = 'USD';
}

final readonly class Money
{
    public function __construct(
        public int $amountInCents,
        public Currency $currency,
    ) {
        if ($amountInCents < 0) {
            throw new \InvalidArgumentException('Money cannot be negative');
        }
    }

    public static function zero(Currency $currency): self
    {
        return new self(0, $currency);
    }

    public function add(self $other): self
    {
        if ($this->currency !== $other->currency) {
            // A deliberate shortcut: in the Shared Kernel, a named exception would
            // mean another shared type. Inside a context, a named class belongs here.
            throw new \DomainException(
                "Cannot add {$this->currency->value} and {$other->currency->value}"
            );
        }

        return new self($this->amountInCents + $other->amountInCents, $this->currency);
    }

    public function subtract(self $other): self
    {
        if ($this->currency !== $other->currency) {
            // The same shortcut as in add().
            throw new \DomainException(
                "Cannot subtract {$other->currency->value} from {$this->currency->value}"
            );
        }

        return new self($this->amountInCents - $other->amountInCents, $this->currency);
    }

    public function multiply(int $factor): self
    {
        return new self($this->amountInCents * $factor, $this->currency);
    }

    /** Percentage share. Rates are whole percent; division rounds up. */
    public function percentage(int $percent): self
    {
        return new self(intdiv($this->amountInCents * $percent + 99, 100), $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->amountInCents === $other->amountInCents
            && $this->currency === $other->currency;
    }
}
:::

The amount is an integer in the currency's smallest units (cents, or hellers for CZK).
A `float` would bring rounding errors into money, and they would surface only on the
invoice. The currency is held by a string-backed enum, so mixing up `'czk'` and `'CZK'`
is ruled out. Adding two different currencies ends with an exception. That is a domain
rule, not a caller's mistake. Subtracting below zero ends with the constructor's exception;
a context that needs negative amounts (credit notes) introduces a type of its own. As soon
as several contexts need the same concept, `Money` belongs in the Shared Kernel (this
variant is shown in [Bounded Context and Context Mapping](/context-mapping#shared-kernel)).

### Validation: which exception where {#vo-validation}

The book distinguishes two levels of validation. A violation of a value's *format*
(an invalid email, a negative amount, a string that is not a UUID) is reported by the
value object's constructor with an `\InvalidArgumentException`. Such a violation is a
programmer error or invalid input that the input layer should have caught already.
A violation of a *business rule* (confirming an empty order, paying for an unconfirmed
order) is reported by the aggregate with a domain exception extending
`\DomainException`, typically a named class such as `InvalidOrderStateTransitionException`.
The exception hierarchy across layers is covered in
[Implementation in Symfony 8](/implementace-v-symfony#error-handling).

Both rules rest on one assumption: an object must never be in an invalid state, not
even for a moment. Vladimir Khorikov calls this the always-valid domain model
[[10]](https://enterprisecraftsmanship.com/posts/always-valid-domain-model/).
It is a choice. The opposite approach moves validation into the input layer and leaves
the domain object “dumb.” The book keeps the first variant, because only then is the
constructor a guarantee of validity.

## 06.05 Aggregates {#aggregates}

An order has items, a delivery address, a status, and a total amount. Changing an item
requires recalculating the amount; a cancellation requires a status check. When no single
place guards these rules, they scatter across services. An aggregate is a group of
objects that change as one unit and share one invariant boundary
[[3]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf).
Access to the aggregate goes exclusively through its root, the Aggregate Root. Equating this
boundary with the transaction boundary is Evans's recommendation, not part of the
definition. Inside the aggregate, rules are enforced synchronously; across the boundary,
changes propagate asynchronously. The rule of thumb “one aggregate per transaction” is
derived from this in [Aggregate Design](/navrh-agregatu#transactional-consistency).
A badly chosen size is among the most common mistakes in DDD; oversized “God
Aggregates” are covered in [Anti-Patterns and Common Mistakes](/anti-vzory).

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (without persistence)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

// Both exceptions are listed in the Implementation in Symfony 8 chapter (10.12);
// here, their names and named factories are enough.
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\SharedKernel\Domain\Money;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Ordering\Domain\ValueObject\OrderStatus;

final class Order
{
    /** @var list<OrderItem> */
    private array $items = [];

    private OrderStatus $status;
    private readonly \DateTimeImmutable $createdAt;

    private function __construct(
        // The identity and the owner are public readonly properties, just like
        // in the canonical aggregate from the Aggregate Design chapter. The rest
        // of the book reads them as `$order->id`, not through a getter.
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
    ) {
        $this->status = OrderStatus::Draft;
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function place(OrderId $id, CustomerId $customerId): self
    {
        return new self($id, $customerId);
    }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::notAllowedInState(
                'addItem',
                $this->status->value,
            );
        }

        $this->items[] = new OrderItem($productId, $quantity, $unitPrice);
    }

    public function removeItem(ProductId $productId): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::notAllowedInState(
                'removeItem',
                $this->status->value,
            );
        }

        $this->items = array_values(array_filter(
            $this->items,
            static fn (OrderItem $item): bool => !$item->productId->equals($productId),
        ));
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
    }

    // The reason and time of the cancellation are carried by the OrderCancelled
    // event (see Aggregate Design); this event-free form only accepts them.
    public function cancel(string $reason, \DateTimeImmutable $when): void
    {
        // A cancellation cannot undo a shipped or delivered parcel; a paid order it can.
        if (in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Cancelled->value,
            );
        }

        $this->status = OrderStatus::Cancelled;
    }

    public function totalAmount(): Money
    {
        if ($this->items === []) {
            throw EmptyOrderException::cannotBePlaced();
        }

        $total = $this->items[0]->unitPrice->multiply($this->items[0]->quantity);

        foreach (array_slice($this->items, 1) as $item) {
            $total = $total->add($item->unitPrice->multiply($item->quantity));
        }

        return $total;
    }

    /** @return list<OrderItem> */
    public function items(): array
    {
        return $this->items;
    }

    public function itemCount(): int
    {
        return count($this->items);
    }

    // The basic form with a getter. Since PHP 8.4, it is replaced by asymmetric
    // visibility public private(set); see the Aggregate Design chapter.
    public function status(): OrderStatus
    {
        return $this->status;
    }

    public function isConfirmed(): bool
    {
        return $this->status === OrderStatus::Confirmed;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
:::

:::code{language="php" filename="src/Ordering/Domain/Model/OrderItem.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\SharedKernel\Domain\Money;
use App\Ordering\Domain\ValueObject\ProductId;

class OrderItem
{
    // Public readonly properties, not getters - just like the canonical
    // OrderItem in the Aggregate Design chapter. The rest of the book reads them directly.
    public function __construct(
        public readonly ProductId $productId,
        public readonly int $quantity,
        public readonly Money $unitPrice,
    ) {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be positive');
        }
    }
}
:::

`Order` is the aggregate root and holds a collection of `OrderItem`. The constructor is
private and an instance comes from the named factory `Order::place()`, so nobody can
create an order without a customer and without an initial status. Outside calls go
exclusively through methods on `Order`; nobody instantiates or modifies an `OrderItem`
from outside.
Every violated rule is reported by a named exception – `InvalidOrderStateTransitionException`
for a disallowed status transition, `EmptyOrderException` for an empty order. The caller
can then decide by type, not by the message text. Both classes, together with
`OrderNotFoundException` from the repository below, are listed in
[Implementation in Symfony 8](/implementace-v-symfony#custom-exception-heading); they
extend `\DomainException`, and a named factory carries the error message. The
`totalAmount()` calculation takes the currency from the items. The sum starts with the
first item, and `Money::add()` throws an exception on a mismatch. An order that mixes two
currencies therefore does not slip through silently.
The aggregate does not record events yet. The `AggregateRoot` parent and the `record()`
calls are added in the [lifecycle section](#aggregate-root-lifecycle). `OrderItem` is
deliberately simplified here to an immutable record without a reference back to the
order; inside the aggregate, the product is enough to identify it. The full version is
in [Aggregate Design](/navrh-agregatu#references-by-id), including the
`increaseQuantity()` method for the “one item per product” invariant.

This form of `Order` has no persistence: the items live in a plain array, and the class
carries not a single Doctrine attribute. The model can be read without knowing the ORM.
The version to copy into your project is the one from
[Aggregate Design](/navrh-agregatu#references-by-id). It adds further status transitions
(`markPaid()`, `ship()`), a `Collection` instead of an array, the mapping, and an
`OrderItem` with a reference back to the order. Without that reference, Doctrine would
have nothing to write into the foreign key.

:::callout{type="note"}
### Enums for status types {#enum-poznamka-heading}

For a finite set of states such as `OrderStatus`, a native `enum` is usually chosen
instead of a full value object:

:::code{language="php" filename="src/Ordering/Domain/ValueObject/OrderStatus.php (basic form)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\ValueObject;

enum OrderStatus: string
{
    case Draft     = 'draft';
    case Confirmed = 'confirmed';
    case Paid      = 'paid';
    case Shipped   = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
}
:::

**When an enum, when a full Value Object?** An enum is enough for a closed set of states
without further logic. A dedicated class is better where the type carries validation,
calculations, or a composition of several values, as `Money`, `Email`, and `DateRange` do.
:::

## 06.06 Repositories {#repositories}

The domain layer should not know whether an aggregate lives in PostgreSQL, MongoDB, or
memory. The repository keeps the domain ignorant of it: to the domain, it looks like an
in-memory collection of aggregates, while the actual storage is handled by an
implementation in the infrastructure layer.
The pattern comes from the *Patterns of Enterprise Application Architecture* catalog.
Edward Hieatt and Rob Mee describe it there as a mediator between the domain and the
data mapping that presents itself as a collection
[[11]](https://martinfowler.com/eaaCatalog/repository.html).

:::code{language="php" filename="src/Ordering/Domain/Repository/OrderRepository.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Repository;

use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;

interface OrderRepository
{
    public function save(Order $order): void;

    /** @throws OrderNotFoundException when the order does not exist */
    public function get(OrderId $id): Order;
}
:::

`OrderRepository` is deliberately narrow: save an aggregate and load it by identity.
A missing order is the caller's error, not an empty result, which is why `get()` returns
`Order` and throws an exception instead of returning `null`. The infrastructure chooses
the implementation – most often Doctrine ORM, but an in-memory variant for tests works
just as well. The Doctrine variant is worked out in
[Implementation in Symfony 8](/implementace-v-symfony).

Three rules separate a repository from an ordinary service class over a database:

1. One repository per aggregate root, not per entity. `OrderItem` has no repository of
   its own; it is loaded and saved as part of the order.
2. The interface returns assembled aggregates, not rows or associative arrays. This is
   what sets a repository apart from a DAO, which speaks in terms of tables and offers
   CRUD over them.
3. Queries for screens, such as “all orders of a customer,” do not belong here. They are
   served by a read model, covered in [CQRS](/cqrs).

The `save()` method knowingly departs from the original idea of a repository as a
collection. Vernon distinguishes two forms.
A collection-oriented repository behaves like a collection (`add()`, `remove()`) and
relies on the persistence mechanism to track changes itself. The persistence-oriented
variant with a `save()` method fits where the storage does not track changes
[[4]](https://www.informit.com/store/implementing-domain-driven-design-9780321834577).
Doctrine does track changes, so the first form would hold up. An explicit `save()` is
still more readable: the code shows where the write happens.

## 06.07 Domain Services {#domain-services}

Some rules belong to neither a single aggregate nor a single value object.
They coordinate several objects or capture a process without an owner. Such logic goes
into a domain service: it holds no state, has no lifecycle, and works with the entities
and value objects it receives.

:::code{language="php" filename="src/Ordering/Domain/Service/ShippingFeeService.php + Model/Customer.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Service;

use App\Ordering\Domain\Model\Customer;
use App\Ordering\Domain\Model\Order;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;

final class ShippingFeeService
{
    // Order lines are counted, not individual pieces of goods.
    private const int FREE_SHIPPING_FROM_LINES = 5;
    private const int FLAT_FEE_CENTS = 99_00;

    public function feeFor(Order $order, Customer $customer): Money
    {
        $freeShipping = $customer->isVip()
            || count($order->items()) >= self::FREE_SHIPPING_FROM_LINES;

        return $freeShipping
            ? Money::zero(Currency::CZK)
            : new Money(self::FLAT_FEE_CENTS, Currency::CZK);
    }
}

// --- src/Ordering/Domain/Model/Customer.php ---
namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\CustomerId;

// An illustrative excerpt: the book does not develop the Customer aggregate further;
// the service only needs the loyalty status. A real model would derive it from purchase history.
final class Customer
{
    public function __construct(
        public readonly CustomerId $id,
        private bool $vip = false,
    ) {}

    public function isVip(): bool
    {
        return $this->vip;
    }
}
:::

The rule “free shipping for VIP customers and large orders” reads data from two
aggregates: `Customer` and `Order`. It belongs to neither of them – `Customer` knows
nothing about shipping fees, and `Order` does not know the customer's loyalty status.
`ShippingFeeService` therefore brings both pieces of knowledge together in one place,
with no state and no dependency on a repository or database.

Evans describes a service as an operation the model offers through a standalone
interface. The example does not turn it into a PHP `interface`, because there is a single
implementation, and a premature abstraction would only add another file.
If a second way of calculating appears, or a test needs to replace the service, a
`ShippingFeeCalculator` interface can be added at any time.

:::callout{type="note"}
### Domain service or aggregate method? {#service-vs-aggregate-heading}

The total amount calculation (`totalAmount()`) is a method directly on the `Order`
aggregate, because it works exclusively with the aggregate's own data. A domain service
fits when the logic:

- Crosses the boundary of one aggregate and coordinates several of them.
- Requires knowledge that belongs to no particular entity or aggregate.
- Represents a domain process, not state.
:::

:::callout{type="anti"}
### A common misuse: “PaymentService” {#payment-service-anti-heading}

A widespread mistake is a `PaymentService` domain service that checks the order status
and creates a `Payment`. Neither of those responsibilities belongs to the service.
The check “only a confirmed order can be paid” is an invariant of the `Order` aggregate
(analyzed in [Implementation in Symfony 8](/implementace-v-symfony#domain-services)).
And creating a `Payment` from order data is a Factory – most often a static factory
method. It takes the identifier and the amount, not the whole `Order` aggregate.
Identifiers and value objects travel between aggregates, never references to another
aggregate.

:::code{language="php" filename="src/Ordering/Domain/Model/Payment.php (excerpt)"}
public static function forOrder(OrderId $orderId, Money $amount, PaymentMethod $method): self
{
    return new self(PaymentId::generate(), $orderId, $amount, $method);
}
:::

The identifier is created by `PaymentId::generate()`, built internally on `Uuid::v7()`
from the `symfony/uid` package. The Factory pattern is covered in detail in
[Supporting Tactical Patterns](/mene-zname-vzory#factories).
:::

## 06.08 Domain Events {#domain-events}

“The order was confirmed.” “The payment was received.” A domain event is an immutable
record of something that happened in the domain and that domain experts care about.
Evans adds that an event usually carries a timestamp and the identity of the entities
involved [[3]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf).
The name is therefore always in the past tense – it describes a finished fact, not a
command.

:::code{language="php" filename="src/Ordering/Domain/Event/OrderPlaced.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;

final readonly class OrderPlaced
{
    public \DateTimeImmutable $occurredAt;

    public function __construct(
        public OrderId $orderId,
        public CustomerId $customerId,
    ) {
        $this->occurredAt = new \DateTimeImmutable();
    }
}
:::

`OrderPlaced` carries three pieces of information: which order it concerns, which
customer, and when the event occurred. The properties are public and `readonly`, because
an event is an immutable record and its recipients only read it.

How much data belongs in an event is a decision, not a rule. A thin event carries
identifiers, and the recipient fetches the rest itself; a fat one ships the whole state,
so the recipient has nothing left to ask. Fowler named the second form Event-Carried
State Transfer and lists it alongside plain notification, Event Sourcing, and CQRS as
one of four variants of event-driven architecture
[[12]](https://martinfowler.com/articles/201701-event-driven.html). Inside a single
context, the thin variant shown by `OrderPlaced` works well: the recipient has access to
the aggregate, and duplicated data would drift apart sooner or later.

The context boundary divides events into domain events and integration events. A domain
event speaks the language of `Ordering` and stays inside. An integration event is a
contract for other contexts and changes only as fast as its recipients can tolerate
[[13]](https://devblogs.microsoft.com/cesardelatorre/domain-events-vs-integration-events-in-domain-driven-design-and-microservices-architectures/).
Sending `OrderPlaced` outside therefore means publishing the internal model, with
everything that follows from it. Translation into a stable contract is handled by
[Published Language](/context-mapping#published-language). Reliable delivery and
idempotency on the recipient's side are covered in
[Outbox Pattern](/outbox-pattern#inbox), because Messenger delivers at-least-once.

Domain Events form the basis of two architectural techniques: separating reads and
writes in [CQRS](/cqrs) and storing state as a sequence of events in
[Event Sourcing](/event-sourcing).

## 06.09 Aggregates and domain events: the lifecycle {#aggregate-root-lifecycle}

An event reaches its recipients in two steps. The aggregate *records* it at the moment
the change happens – inside a domain method.
The application layer *publishes* it only after the change has been saved. Between the
two steps, the events are held by the aggregate root's base class:

:::code{language="php" filename="src/SharedKernel/Domain/AggregateRoot.php (basic form)"}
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

The `Order` aggregate from the [aggregates section](#aggregates) extends this class.
The excerpt shows its `place()`, `addItem()`, and `confirm()` with the `record()` calls
added:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (excerpt)"}
final class Order extends AggregateRoot
{
    // ... properties and methods from section 06.05 ...

    public static function place(OrderId $id, CustomerId $customerId): self
    {
        $order = new self($id, $customerId);
        $order->record(new OrderPlaced($id, $customerId));

        return $order;
    }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        // ... status check from section 06.05 ...
        $this->items[] = new OrderItem($productId, $quantity, $unitPrice);
        $this->record(new OrderItemAdded($this->id, $productId, $quantity));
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
}
:::

`OrderItemAdded` and `OrderConfirmed` are counterparts of `OrderPlaced` from the previous
section; their definitions are listed in [Aggregate Design](/navrh-agregatu#references-by-id).
The `record()` call sits in the named factory and in domain methods, never in
`__construct`. The reason is reconstitution, the assembly of an aggregate from stored
data. Doctrine bypasses the constructor when hydrating, but a hand-written
`Order::reconstitute()` does call it – and if `record()` were in there, every load of an
order would announce its creation again.
Reconstitution as a special kind of factory is covered in
[Supporting Tactical Patterns](/mene-zname-vzory#fac-reconstitute).

The second half of the lifecycle is handled by the command handler. It saves the
aggregate and only then collects the recorded events through `releaseEvents()`:

:::code{language="php" filename="src/Ordering/Application/Handler/PlaceOrderHandler.php (excerpt)"}
$order = Order::place(OrderId::generate(), $customerId);

$this->orders->save($order); // only persists the aggregate
$this->em->flush();          // writes the SQL; the commit is driven by the doctrine_transaction middleware

foreach ($order->releaseEvents() as $event) {
    $this->eventBus->dispatch($event);
}
:::

The `doctrine_transaction` middleware opens a transaction before the handler and commits
it only after the handler returns. So `flush()` by itself commits nothing, and the
dispatch runs inside the open transaction. For synchronous listeners in the same process,
that is fine: if the transaction fails, their writes disappear too. Anything that leaves
the process (a broker, an email, an external service) goes through the
[Outbox](/outbox-pattern#anti-publish-before-commit-heading).

The order “save first, then publish” is the book's choice, not the only option.
Publishing before the flush would announce to recipients a change the database might
have rejected. Without the middleware, when `flush()` itself commits, the opposite risk
appears: if the process crashes between saving and publishing, the event is lost.
Neither variant comes for free.

Jimmy Bogard also argues for dispatching inside the transaction. In his view, side
effects belong in the same logical transaction as the change that triggered them
[[14]](https://lostechies.com/jimmybogard/2014/05/13/a-better-domain-events-pattern/).
If you want to defer delivery instead, Symfony offers the `dispatch_after_current_bus`
middleware and the `DispatchAfterCurrentBusStamp` stamp, which releases the message only
after the current handler finishes successfully [[15]](https://symfony.com/doc/current/messenger/dispatch_after_current_bus.html).
Only a transactional outbox removes the risk of a lost event: the event and the aggregate
change are written in one transaction. Full wiring into Symfony (the repository, the
event bus over Messenger) is described in
[Implementation in Symfony 8](/implementace-v-symfony#domain-events), and the outbox in
[Outbox Pattern](/outbox-pattern).

:::faq{}
- question: What is the difference between an Entity and a Value Object?
  answer: 'An Entity has a unique identity (ID) that distinguishes it from other instances even when they share the same attributes. Two users with the same name and email are still two different entities. A Value Object has no identity and is compared by the values of all its attributes – typical examples are <code>Money</code>, <code>Address</code>, and <code>Email</code>. An Entity can change over time, while a Value Object is usually immutable. Both concepts are compared in the <a href="#entities">Entities section</a> and the <a href="#value-objects">Value Objects section</a>.'
- question: What is a Value Object for?
  answer: 'A Value Object encapsulates a domain concept defined only by its values, not by identity – for example, an amount of money with a currency, a range of calendar days, or an email address. It moves validity rules and domain behavior close to the data they describe, and it eliminates so-called Primitive Obsession (using primitive types where a domain concept belongs). The immutability of a Value Object makes it easier to reason about the code and about concurrent access. More in the <a href="#value-objects">Value Objects section</a>.'
- question: What is an Aggregate, and why does its boundary matter?
  answer: 'An Aggregate is a group of domain objects that change as one unit. Access to its internal parts goes exclusively through the root entity (Aggregate Root). The aggregate boundary is usually also the boundary of transactional consistency: whatever is inside must be in a valid state after every operation. A well-defined aggregate prevents violations of domain invariants and makes it easier to decide what can change concurrently. A detailed analysis is in the <a href="#aggregates">Aggregates section</a>.'
- question: What is a Repository for in DDD?
  answer: 'A Repository gives the domain layer a collection-like interface for saving and loading aggregates, without the domain having to know the specific persistence technology. The actual storage in the database is handled by the infrastructure layer, which implements the interface. This lets you test the domain against an in-memory repository and replace the storage without touching domain rules. More in the <a href="#repositories">Repositories section</a>.'
- question: When should you use a Domain Service instead of a method on an Entity?
  answer: 'A Domain Service fits where an operation naturally belongs to no Entity or Value Object. It coordinates several aggregates or calculates over the data it receives. Input from an external system is supplied by the caller, or by a domain interface implemented in the infrastructure. When the behavior naturally belongs in an entity method, the method takes precedence. A Domain Service is not an application coordinator; it holds stateless domain logic. An analysis and typical use cases are in the <a href="#domain-services">Domain Services section</a>.'
- question: What is a Domain Event, and what is it for?
  answer: 'A Domain Event is an immutable record that something significant happened in the domain – for example, “the order was confirmed” or “the payment was received.” Events let you decouple the parts of the system that react to changes from the parts that cause them: instead of a direct call, an event is published and interested parties process it. In DDD, events are also the basis of Event Sourcing. Between Bounded Contexts, they travel only after translation into integration events. A detailed analysis is in the <a href="#domain-events">Domain Events section</a>.'
:::
