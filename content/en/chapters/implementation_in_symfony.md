---
route: implementation_in_symfony
path: /en/implementation-in-symfony
title: Implementation in Symfony 8
page_title: "Implementing Domain-Driven Design in Symfony 8 | DDD Symfony"
meta_description: "Mapping DDD concepts onto Symfony 8: a directory structure by Bounded Context, Doctrine ORM, Messenger, services.yaml, and Doctrine custom types for value objects."
meta_keywords: "DDD in Symfony, DDD implementation, Symfony 8, bounded contexts, vertical slice architecture, entities in Symfony, value objects in PHP, aggregates, Doctrine repositories, domain services, PHP 8.4"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-11-22
breadcrumb_name: Implementation in Symfony
schema_type: TechArticle
schema_headline: "Implementing Domain-Driven Design in Symfony 8"
chapter_number: "10"
category: Architecture
deck: "DDD concepts translated into Symfony 8: project structure by Bounded Context, aggregate persistence through Doctrine, Messenger configuration, and Doctrine custom types for value objects."
reading_time: 42
difficulty: 3
github_examples: Chapter04_Implementation
---

:::callout{type="pattern"}
### How the examples evolve across the book

The code examples in this book deliberately grow in complexity. The chapter
[DDD Building Blocks](/zakladni-koncepty) cuts examples down to the minimum
so they illustrate the pure concept. This chapter adds the real-world aspects
of implementing in Symfony: Doctrine attributes with custom types for value objects,
optimistic locking, and recording domain events. The chapter
[Anti-Patterns and Common Mistakes](/anti-vzory) then shows production-quality code with custom
exceptions, factory methods, and full validation of invariants.
:::

:::callout{type="note"}
### Mapping choice: attributes as the default approach {#mapping-volba-heading}

This book uses **Doctrine attributes directly on domain classes**
(`#[ORM\Entity]`, `#[ORM\Column]`). The argument against them is a violation of
*Dependency Inversion*: the domain “knows” about Doctrine. Yet these are metadata,
not behavior: the class behaves the same and only carries a label for the mapper. The Symfony Best
Practices recommend attributes explicitly (“Use Attributes to Define the Doctrine
Entity Mapping”) [[1]](https://symfony.com/doc/current/best_practices.html),
and Symfony Maker generates no other format.

XML mapping does not separate the domain from the ORM; it only moves the metadata into another file.
Real separation comes with the **Persisted Object Pattern**: a separate persistence
class and a mapper to the domain aggregate. It is a minority choice with a documented cost,
which the [Persisted Object Pattern – a separate persistence model](#persisted-object-pattern) section analyzes.
:::

## 10.01 Where DDD ends and Symfony begins {#ddd-vs-symfony-boundary}

The diagram shows the boundary between pure DDD code (green area) and Symfony infrastructure
(orange area). Everything in the green area is plain PHP with no framework dependency, testable
in isolation, and portable between projects. The book deliberately allows the domain only `symfony/uid` for generating
identities and, from Doctrine, the mapping attributes and collections (`Doctrine\ORM\Mapping`, `Doctrine\Common\Collections`). The Symfony layer implements contracts
defined by the domain (repository interface, event dispatch) and provides HTTP, persistence, and messaging.

:::diagram{fig="10.1-A" title="The boundary between DDD and Symfony" src="images/diagrams/3_implementation_in_symfony/boundary.svg"}
:::

The direction of dependencies is unambiguous: Symfony depends on the domain (it implements its interfaces), never the other way around.
From Symfony, the domain layer imports only `Symfony\Component\Uid`. The only traces of infrastructure in it
are the Doctrine mapping attributes (see the [mapping choice](#mapping-volba-heading)). That is why
Doctrine can be replaced with another ORM, and Messenger with another bus system, without touching domain
logic; only the metadata gets rewritten. Hexagonal, onion, and clean architecture
all formalize this direction of dependencies. The [chapter on architectural styles](/architektonicke-styly) compares them.

## 10.02 Project structure {#project-structure}

The default Symfony structure (`src/Controller`, `src/Entity`, `src/Repository`) sorts files by technical role. A vertical slice sorts them by Bounded Context: each context keeps its domain, infrastructure, and feature folders together. Even the Symfony Best Practices allow the deviation: the recommendation of the default structure comes with the caveat “Unless your project follows a development practice that imposes a certain directory structure” [[1]](https://symfony.com/doc/current/best_practices.html). An example:

:::callout{type="pattern"}
### Example: a correct project structure for DDD with vertical slice architecture in Symfony 8

:::code{language="bash" filename="src/ (vertical slice structure)"}
src/
├── UserManagement/             # Bounded Context: user management
│   ├── Domain/                 # Domain layer for UserManagement
│   │   ├── Model/              # Domain models
│   │   │   └── User.php
│   │   ├── ValueObject/        # Value objects
│   │   │   ├── UserId.php
│   │   │   └── Email.php
│   │   ├── Event/              # Domain events
│   │   │   └── UserRegistered.php
│   │   └── Repository/         # Repositories (interfaces)
│   │       └── UserRepository.php
│   ├── Infrastructure/         # Infrastructure for UserManagement
│   │   └── Repository/         # Repository implementations
│   │       └── DoctrineUserRepository.php
│   ├── Registration/           # Feature: user registration
│   │   ├── Command/            # Commands
│   │   │   ├── RegisterUser.php
│   │   │   └── RegisterUserHandler.php
│   │   ├── Controller/         # Controllers
│   │   │   ├── RegistrationController.php      # HTML form
│   │   │   └── RegistrationApiController.php   # JSON endpoint
│   │   ├── Form/               # Forms
│   │   │   └── RegistrationFormType.php
│   │   └── View/               # Views
│   │       └── registration.html.twig
│   └── Profile/                # Feature: user profile
│       ├── Query/              # Queries
│       │   ├── GetUserProfile.php
│       │   └── GetUserProfileHandler.php
│       ├── Controller/         # Controllers
│       │   └── ProfileController.php
│       ├── Form/               # Forms
│       │   └── ProfileFormType.php
│       └── View/               # Views
│           └── profile.html.twig
├── Ordering/           # Bounded Context: order management
│   ├── Domain/                # Domain layer for Ordering
│   │   ├── Model/             # Domain models
│   │   │   ├── Order.php
│   │   │   └── OrderItem.php
│   │   ├── ValueObject/       # Value objects
│   │   │   ├── OrderId.php
│   │   │   └── OrderStatus.php
│   │   ├── Event/             # Domain events
│   │   │   └── OrderPlaced.php
│   │   └── Repository/        # Repositories (interfaces)
│   │       └── OrderRepository.php
│   ├── Application/           # Application layer for Ordering
│   │   ├── Command/           # Commands
│   │   │   └── PlaceOrder.php
│   │   ├── Handler/           # Command handlers
│   │   │   └── PlaceOrderHandler.php
│   │   └── Query/             # Queries
│   │       ├── GetOrderHistory.php
│   │       └── GetOrderHistoryHandler.php
│   └── Infrastructure/        # Infrastructure for Ordering
│       ├── Repository/        # Repository implementations
│       │   └── DoctrineOrderRepository.php
│       └── Http/              # Controllers
│           ├── CheckoutController.php
│           └── OrderHistoryController.php
└── SharedKernel/              # Truly shared components
    ├── Domain/                # Shared domain logic
    │   ├── AggregateRoot.php  # record() / releaseEvents()
    │   ├── Money.php          # Shared value object
    │   └── Currency.php       # Backed enum of currencies
    └── Infrastructure/        # Shared infrastructure
        └── Persistence/       # Shared persistence components
            └── Doctrine/
                └── Mapping/
                    └── MappingTrait.php
:::
:::

The tree shows both ways of organizing code that the book uses. `UserManagement` sorts application code into feature folders, while `Ordering` keeps the classic `Domain/Application/Infrastructure` layers. When each one pays off is covered in [Vertical Slice Architecture](/architektonicke-styly#vertical-slice). Identifiers have no shared ancestor: each context has its own `UserId` or `OrderId` (the reason is in [DDD Building Blocks](/zakladni-koncepty#entity-identity)).

Dependencies between contexts go through the Application layer or through events, never through a direct import of another context's domain classes. The only exception is identifiers such as `ShipmentId`, which carry no behavior of the foreign model.

:::diagram{fig="10.2-A" title="Project structure with Bounded Contexts" src="images/diagrams/3_implementation_in_symfony/diagram.svg"}
:::

:::callout{type="note"}
### Main principles of the structure

The tree rests on four rules. Each context has its own model that reflects its needs and its language: no shared `User` across contexts. The context's language shows up in the names of classes, directories, and commits. A reader recognizes the boundary from the file path, not from documentation.

The fourth rule is the hardest: contexts keep their models apart, so a change in one does not force you to touch the other.
:::

:::callout{type="warn"}
### Common mistakes when implementing DDD

- **Domain models in a shared folder** – a model in `SharedKernel/` loses its tie to the context it belongs to.
- **Sharing domain models between contexts** – direct access to another context's data bypasses both the Anti-Corruption Layer and domain events.
- **Too many dependencies between contexts** – a cross-context import of domain classes signals
  a missing Anti-Corruption Layer. Identity is the exception: `ShipmentId` in `Ordering` carries
  no behavior of the foreign model, only a reference. Importing an aggregate, its entities, or a domain service,
  on the other hand, is always suspicious.
- **Ignoring the Ubiquitous Language** – code, documentation, and team conversation drift apart in their terms.
:::

## 10.03 Implementing entities {#entities}

You enter an aggregate through the **aggregate root**. The class extends the base `AggregateRoot`,
the constructor is `private`, and creation goes through a named factory method
(`User::register()`, `Order::place()`). That way the aggregate cannot be created
in an inconsistent state. The definition of an entity is in the chapter
[DDD Building Blocks](/zakladni-koncepty); here the topic is what it looks like in Symfony.

:::callout{type="pattern"}
### Example: the User aggregate root {#entity-example-heading}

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

    // The security layer reads the hash when it creates the login record.
    // The aggregate does not know the password in readable form, and must not.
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

Implementation details:

- **`final class User extends AggregateRoot`.** The base class provides `record()`
  and `releaseEvents()`, behavior shared by all aggregates instead of
  a copy in every entity. `final` does not get in the way of a mapped entity: native lazy objects in PHP 8.4
  work on the original class and create no subclass
  [[2]](https://www.php.net/manual/en/language.oop5.lazy-objects.php), and DoctrineBundle 3
  no longer lets you turn them off (analysis in the chapter [Aggregate Design](/navrh-agregatu)).
- **Private constructor + `register()` factory.** The only permitted way to create the aggregate.
  If another category appeared (a user imported from LDAP), another
  factory would be added, not a switch inside the constructor. The `UserRegistered` event is recorded
  in the factory, not in the constructor. Reconstituting a stored aggregate must not raise
  any event. Doctrine bypasses the constructor during hydration, but a custom mapper
  ([Persisted Object Pattern](#persisted-object-pattern)) does call it, through `reconstitute()`.
- **VOs stored directly, not as primitives.** `UserId`, `Email`, `UserName`,
  and `HashedPassword` are property types. Doctrine hydrates them through custom types
  (`user_id`, `email_vo`) or `#[ORM\Embedded]`. No re-validation in getters.
- **`#[ORM\Version]` for optimistic locking.** A concurrent modification of the aggregate
  ends with an `OptimisticLockException`, which the application layer translates into a retry.
- **Method names from the Ubiquitous Language.** `rename()` instead of `setName()`,
  `changeEmail()` instead of `updateEmail()`. Domain language, not a CRUD vocabulary.

:::callout{type="note"}
### Why VOs are stored directly, not as primitives {#doctrine-hydration-heading}

It is tempting to store a VO in the entity as a string and return `new UserId($this->id)` in the getter.
The reason is usually hydration: when reading from the DB, Doctrine sets properties directly, without the
constructor, so a property of type `UserId` would end in a TypeError without further configuration.

The solution is **custom DBAL types** (`UserIdType`, `EmailType`) and `#[ORM\Embedded]`.
On load, Doctrine itself calls the custom type, which builds the VO instance, and the property
gets the correct object type. The aggregate code then works exclusively with typed values,
and the getter rebuilds nothing.

Details and registration are in the [Doctrine custom types for Value Objects](#doctrine-custom-types) section.
:::

## 10.04 Implementing value objects {#value-objects}

In Symfony 8, a value object is written as a `final readonly` PHP class.
Validation belongs in the constructor, and equality is computed from values, not from identity.
A detailed analysis of VO semantics is in the chapter [DDD Building Blocks](/zakladni-koncepty):

:::callout{type="pattern"}
### Example: the Email value object {#value-object-example-heading}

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
        // Form input is normalized here (lowercase, trim).
        // The constructor only validates the value and never changes it, which protects
        // the invariant “two instances with the same value are equivalent.”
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

`HashedPassword` has a similar structure and a different invariant – its value is a hash, not a password:

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/HashedPassword.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;

// Mapped through #[ORM\Embedded], so it needs attributes,
// just like UserName a bit further down.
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

    /** Restore from a stored hash (e.g. in a mapper) – the hash is not hashed again. */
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

The constructor is private on purpose. `new HashedPassword($plain)` would store the password
in plain form and nothing would complain. Two named factories rule out that mistake.
:::

:::callout{type="warn"}
### Limits of `FILTER_VALIDATE_EMAIL` {#email-validate-limits-heading}

PHP's `FILTER_VALIDATE_EMAIL` checks the `addr-spec` syntax from RFC 822, without comments
and whitespace folding.
A few details worth knowing:

- **It also rejects some technically valid addresses** – `a@b` (a domain without a dot,
  e.g. `user@localhost`) does not pass, even though the RFC allows it.
- **It does not accept IDN domains** (`uživatel@české-domény.cz`)
  without an explicit conversion through `idn_to_ascii()`.
- **It does not verify that the mailbox exists.** Valid syntax ≠ a deliverable address.

The domain layer therefore validates only the **syntax**. Whether the address is real is confirmed
only by an email with a verification link (an out-of-band process), which the domain models
as an `EmailVerification` aggregate or an `EmailVerificationRequested` event.
For more thorough syntax validation there is the
[`egulias/email-validator`](https://github.com/egulias/EmailValidator) library,
which the Symfony Validator's `Assert\Email` constraint relies on in `strict` mode.
:::

:::callout{type="pattern"}
### Example: the UserName value object with its own invariants {#user-name-vo-heading}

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

`UserName` shows what a value object brings: the type enforces the invariant “a name is not empty
and has a reasonable length.” Calling code has no way to pass in an empty
string. If it tried, it would get an exception in the constructor, not later in the repository.
`#[ORM\Embeddable]` tells Doctrine that the VO is stored in the columns of the owner's table
(no separate table for the VO).

The third kind of value object is the aggregate's identity. It is generated in the application,
not in the database, so the handler knows the ID before the aggregate is saved:

:::callout{type="pattern"}
### Example: UserId generated through symfony/uid {#user-id-vo-heading}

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

    // Doctrine builds the identity map key with implode() over the identifier.
    // Without __toString(), persist() already fails.
    public function __toString(): string
    {
        return $this->value;
    }
}
:::
:::

`Uuid::v7()` from the `symfony/uid` package returns a time-ordered UUID, suitable
as a primary key (sequential writes do not fragment the B-tree index). The same pattern applies
to `OrderId` or `PaymentId`; the value is always exposed by the public readonly
property `$value`, never by a `value()` method.

### Property hooks and asymmetric visibility {#php84-vo-zapis}

Symfony 8 requires PHP 8.4, so a value object can also be written without
`readonly`. The book still sticks with it, for two reasons.

Asymmetric visibility (`public private(set) string $value`) replaces the pair of
a private property plus a getter. It suits objects with wither methods that need to
overwrite a value inside the class after `clone`. For a value object,
`readonly` is stricter: after initialization it forbids any write, even from inside the class,
so immutability does not depend on the author's discipline. That is why VOs stay `final readonly` throughout the book.

Property hooks tempt you to move validation from the constructor into a `set` hook.
For a value object, that does not pay off. A hook cannot be combined with `readonly` (PHP
reports “Hooked properties cannot be readonly”), so the VO would lose its immutability.
During hydration, Doctrine writes the raw value through `ReflectionProperty::setRawValue()`
and bypasses the hook just as it bypasses the constructor. Validation in a hook therefore protects nothing that
the constructor would not.

:::callout{type="warn"}
### Property hooks and Doctrine ORM {#property-hooks-orm-heading}

Doctrine ORM supports hooked properties since version 3.4, with two limitations:
the property must have a backing property and must not be virtual
[[3]](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/basic-mapping.html).
A querying trap remains: both DQL and `findBy()` work with the value stored in the
column, not with the output of the `get` hook. A query therefore has to use the form that
actually sits in the database. ORM 3.0 still rejected hooks entirely, so on an older
minor version the same code will not run.
:::

## 10.05 Implementing repositories {#repositories}

In Symfony 8, a repository is split into a pair: an interface in the domain + a Doctrine implementation in the infrastructure. Domain code relies only on the interface, so swapping persistence happens in a single file:

:::callout{type="pattern"}
### Example: implementing a repository in Symfony 8 {#repository-example-heading}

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
        // Only persist. Flush and commit belong to the command bus's doctrine_transaction
        // middleware – the repository does not control the transaction. Domain events
        // (releaseEvents()) are collected by the application layer after flush(); whatever
        // leaves the process goes through the Outbox Pattern (see the callouts below).
        $this->em->persist($user);
    }

    public function findById(UserId $id): ?User
    {
        // The identifier is passed as a value object, not as a string:
        // the custom type converts only a UserId instance and throws
        // InvalidType for a string (see UserIdType in the custom types section).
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

`DoctrineUserRepository` implements the domain interface `UserRepository` through Doctrine ORM.
`save()` only queues the aggregate for storage through `persist()`; flush and commit are done by
the transaction middleware on the command bus, so one use case corresponds to one transaction.
The application layer publishes domain events as a separate step, only after `flush()`,
so that listeners see the written state.

:::callout{type="warn"}
### The limit of naive event publishing {#event-dispatch-heading}

It is tempting to emit the events right after the aggregate is saved: `releaseEvents()` and a synchronous
`dispatch()` in the handler. For listeners in the same process that is enough; they run inside the same
transaction. The trouble starts once an event leaves the process. A dispatch before the commit announces
to the outside world a registration that a rollback can still undo. A dispatch after the commit, in turn, loses the event
if the process crashes between the two steps: an OOM kill, a deploy restart, a broker outage.
The aggregate is then in the database, but from the point of view of other contexts the registration never happened. For development and less
important events that is acceptable. Once another Bounded Context or a payment flow depends on the event,
the production solution is the Outbox Pattern. The event is written in the same
DB transaction as the aggregate, and a separate worker delivers it with retries. Details are in the chapter
[Outbox Pattern](/outbox-pattern).
:::

:::callout{type="warn"}
### Double transaction: repository vs. middleware {#double-transaction-heading}

It is tempting to wrap the body of `save()` in its own transaction as well, through
`wrapInTransaction()`. But if the command bus
uses the `doctrine_transaction` middleware (see [application services](#application-services)),
you end up with two layers of transactions: the middleware opens the outer one, the repository the inner one
through a savepoint. The commit point stops being obvious, and a rollback of the inner layer
does not undo the outer writes. A single layer should control the transaction. The recommended choice
is the middleware on the command bus, which wraps the whole handler, calls `flush()`,
and commits. The repository then only calls `persist()` and controls neither the transaction nor the flush.

The middleware also changes the moment of the commit: `flush()` writes the SQL, and the commit happens
only in the middleware after the handler finishes. A synchronous dispatch in the handler therefore runs
inside an open transaction. Listeners in the same process do not mind; a rollback reverts
their writes too. Side effects outside the process (email, broker), however, would react to
an event that never happened. They belong in the [Outbox](/outbox-pattern), where the
event is committed together with the aggregate.

The `DispatchAfterCurrentBusStamp` stamp moves delivery past the commit, provided the
`dispatch_after_current_bus` middleware stands before `doctrine_transaction`
([analysis](/zakladni-koncepty#aggregate-root-lifecycle)). That does not remove the risk of losing the event
when the process crashes, though.
:::

## 10.06 Persisted Object Pattern – a separate persistence model {#persisted-object-pattern}

A domain layer without a single piece of persistence metadata requires a second object
model. The domain class stays a POPO without attributes; next to it, in the infrastructure layer, lives
a separate persistence class with all the Doctrine attributes, and a mapper between them
translates in both directions. The book calls this construction the **Persisted
Object Pattern**; in the literature the name *persistence model* has taken hold,
and its general parent pattern is Fowler's *Data Mapper* (*PoEAA*, 2002)
[[4]](https://martinfowler.com/eaaCatalog/dataMapper.html).

Yet the two most frequently cited advocates of a pure domain are against it. Vladimir Khorikov
calls a full-fledged persistence model too expensive. The complexity grows with every
one-to-many and many-to-many association. On top of that, you lose the ORM change tracking that
reliable domain events depend on
[[5]](https://enterprisecraftsmanship.com/posts/having-the-domain-model-separate-from-the-persistence-model/).
Matthias Noback calls separate entities an “expensive and unnecessary form of
decoupling” and recommends instead an ORM entity enriched with domain methods,
invariants, and custom exceptions
[[6]](https://matthiasnoback.nl/2022/04/ddd-entities-and-orm-entities/). The only
scenario he accepts is evolving the aggregate design independently of the database schema.
By his own account, he has no experience with it himself, and the projects with separate entities he
had heard of had no such need.

The section stays in the book because it shows what such a separation costs. The example is
complete, so you can calculate that cost yourself.

:::callout{type="pattern"}
### Example: POPO domain + persistence model + mapper {#persisted-object-example-heading}

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (POPO – no attributes)"}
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
        // A dedicated factory for the mapper – it restores the aggregate from persisted state
        // and records no domain event.
        return new self($id, $name, $email, $hashedPassword, $createdAt);
    }

    // domain operations ...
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
### The cost of the pure variant {#persisted-object-tradeoffs-heading}

The Persisted Object Pattern keeps the domain entirely outside the ORM: it has no attribute and no
`use Doctrine\…`. The cost:

- **2× the code.** Domain class + persistence model + mapper. For every aggregate.
- **Mapping VOs by hand.** The custom types from the main path are not used here; the mapper
  handles the conversion. With 5+ VOs, the mapper code keeps growing.
- **Risk of drift.** When a field is added to the domain, it must also be added to the persistence model
  and to the mapper. The compiler does not check this.
- **Optimistic locking is an extra problem to solve.** `#[ORM\Version]` lives in the persistence model;
  the domain `User` has to accept `version` as a parameter of `reconstitute()`, or
  rely on the infrastructure to track the version on its own.
- **An update requires find-and-copy.** `toPersistence()` above creates a new instance
  with `version = 1`, which is enough for an insert. For an update, the repository first has to load
  the existing `UserPersistenceModel` and overwrite its fields; a new instance would
  collide with the primary key and reset the optimistic lock.

The Persisted Object Pattern pays off **only in contexts where the separation really
matters** (a high-value Core Domain, long-term maintenance, a plan
to replace persistence). For most Bounded Contexts, attributes are an acceptable compromise.
:::

The hand-written mapper is the biggest cost item of the pattern, and since Symfony 7.4 there has been
a stable `symfony/object-mapper` component for it
[[7]](https://symfony.com/doc/current/object_mapper.html). The attribute
`#[Map(target: UserPersistenceModel::class)]` describes the conversion declaratively, and
`ObjectMapperInterface::map()` performs it. Hand-written code then remains only where the
shapes of the two models diverge, typically with value objects composed of several
columns. The risk of drift does not go away, though: the component maps what you describe to it
and does not report a missing field.

The remaining examples in the book stay with attributes directly on aggregates and do not develop the Persisted Object
Pattern further. The principles are the same; the only difference is that each aggregate needs its own mapper.

## 10.07 Doctrine custom types for Value Objects {#doctrine-custom-types}

The [Implementing entities](#entities) section declares properties directly of type `Email`
or `UserId`. Their hydration is handled by a **Doctrine custom type**, a converter
between a database primitive and a value object.

:::callout{type="pattern"}
### Example: a Doctrine custom type for Email {#custom-type-example-heading}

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

`UserIdType` is registered in the same configuration. The listing is complete because of a detail
that is often overlooked: unlike the tolerant `EmailType`, the identifier conversion must
**fail loudly**. If it returned `null` for unexpected input, a query
would silently find nothing:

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
### Registering a custom type in Symfony {#custom-type-registration-heading}

:::code{language="yaml" filename="config/packages/doctrine.yaml (excerpt)"}
# The keys are merged into `types:` from the aggregate chapter, which already holds
# order_id, customer_id, and product_id. The forms `name: Class` and
# `name: { class: Class }` mean the same thing; mixing them in one file
# is fine, but replacing one block with the other means losing half the types.
doctrine:
    dbal:
        types:
            email_vo: App\UserManagement\Infrastructure\Doctrine\Type\EmailType
            user_id:  App\UserManagement\Infrastructure\Doctrine\Type\UserIdType
:::

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (using the type)"}
// The attribute refers to the registered type by name:
#[ORM\Column(type: 'email_vo', unique: true)]
private Email $email;
:::
:::

Why neither type has a `getName()` method is explained in [Aggregate Design](/navrh-agregatu#symfony-doctrine).
The `NAME` constant is only a named reference that can be used in the `#[ORM\Column]` attribute
instead of a string. Without `getSQLDeclaration()`, the column length
would be dictated by the parent `StringType`.

XML mapping (`User.orm.xml`) can do the same without attributes in the class, but it does not
separate the domain from the ORM; it only moves the metadata into another format. With the annotation
and YAML drivers removed in ORM 3, the only options left besides attributes are XML and the rarely used PHP mapping
[[8]](https://github.com/doctrine/orm/blob/3.7.x/UPGRADE.md). Tooling around
Doctrine supports both variants worse than attributes. If you want strict separation, the solution is
in the [Persisted Object Pattern – a separate persistence model](#persisted-object-pattern) section.

:::callout{type="note"}
### When you can do without a custom type

In this book, a custom type is the default path: the entity works directly with VOs,
without reconstruction in getters. Primitive storage (a string property, a getter
returning `new Email($this->email)`) saves one class per type. It suits a prototype
or a first encounter with DDD; as the number of VOs grows, switching to custom types pays off.
:::

## 10.08 Enums for state types {#php-enums}

Order status, user role, task priority. Finite sets of values that used to be modeled with class constants
have a native type: the enum. Static analysis catches a typo in a case name, and the runtime type check rejects an unknown value.

:::callout{type="pattern"}
### Example: a backed enum for order status {#enum-example-heading}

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
     * Returns the states the current state can transition to.
     *
     * @return self[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Paid, self::Cancelled],
            self::Paid => [self::Shipped, self::Cancelled],
            // A cancellation cannot bring back a shipped parcel; from this point on, the situation
            // is handled by compensation in a saga, not by an aggregate transition.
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
### Example: using an enum in a domain entity {#enum-usage-heading}

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (alternative: transitionTo)"}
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

    // A getter keeps the excerpt short; the canonical Order reads the status through
    // public private(set), see the chapter Aggregate Design.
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

`transitionTo()` is an **alternative** to named transitions, not an addition to them. The canonical aggregate
from [Aggregate Design](/navrh-agregatu#references-by-id) uses `markPaid()`, `ship()`,
and `cancel()`, because each operation carries its own invariant and its own event.
`OrderPaid` says more than `OrderStatusChanged(Confirmed, Paid)`. If you keep both,
you get two paths into the same state that record different events: `markPaid()`
emits `OrderPaid`, `transitionTo()` emits `OrderStatusChanged`. A projection that
listens to only one of them then sees the change on one path and misses it on the other.

A generic transition pays off where there are many states, the transitions are uniform,
and distinct events would bring nothing: a ticket workflow, document states in an approval process.
An order is not one of those cases.

:::callout{type="note"}
### When to use an enum and when a full value object?

- **Enum** – for simple finite states, where the value is one of a fixed set of variants: `OrderStatus`, `UserRole`, `TaskPriority`, `Currency`. Enums support methods, so they can encapsulate transition logic as well (see `allowedTransitions()`).
- **Full value object (Value Object)** – for types with their own validation, formatting, or arithmetic. For example `Money` (amount, currency, rounding), `Email` (format validation), `Address` (several fields), or `DateRange` (an interval with overlap logic).

The general rule: a type with a finite, known-in-advance number of values and no complex internal logic is an enum. Arbitrary values, validation, or calculations lead to a value object.
:::

:::callout{type="warn"}
### Doctrine and PHP enums

Doctrine ORM supports PHP enums natively. The attribute
`#[ORM\Column(enumType: OrderStatus::class)]` on the property is enough, and the ORM then converts the value
between the enum and the database column on its own. For a backed enum, the backing
value (`string` or `int`) is stored.
:::

:::callout{type="note"}
### When to reach for symfony/workflow {#workflow-note-heading}

A hand-written state machine in an enum is not the only option. Symfony offers the Workflow component.
It adds visualization of the state graph (`workflow:dump` → Graphviz), guard events
wired to services (Voter, feature flag), and an audit trail of transitions. It pays off
for processes with many states that non-developers also need to see. In a domain model,
a hand-written state machine tends to be cleaner: the component introduces a framework dependency into the domain
and moves the transition rules from the aggregate into YAML configuration. An enum with `match`
keeps the rules in domain code, next to the aggregate that enforces them.
:::

## 10.09 Domain services (and when *not* to use them) {#domain-services}

A domain service encapsulates a rule that **naturally belongs to no aggregate
or value object**. Typically it is an operation over two or more aggregates
(`MoneyTransferService` between two accounts) or a stateless calculation with external
input: a currency conversion, a tax calculation by jurisdiction.

**Before reaching for a domain service, one question always comes first: doesn't this belong in the aggregate?**
The rule “only a confirmed order can be paid” is a pure invariant of the `Order` aggregate.
Only `Order` knows its status, and only it may change it. A domain service in the same place
is an anti-pattern: it weakens the aggregate and leads to an anemic model.

:::callout{type="anti"}
### Anti-pattern: a domain service for the invariant of a single aggregate {#anti-payment-service-heading}

:::code{language="php" filename="src/Ordering/Domain/Service/PaymentService.php (ANTI-PATTERN)"}
<?php

// ANTI-PATTERN: the rule “only a confirmed order can be paid” is an invariant
// of the Order aggregate, not the responsibility of an external service.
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

What went wrong here:

- **The invariant leaks out of the aggregate.** `Order` does not know that someone checks its status
  from the outside. If a `Refunded` status is added, the fix goes into the service, not the aggregate.
- **Anemic model.** The `status()` getter does not serve a reader here, but a foreign class
  that decides on behalf of `Order` about its own transition.
- **An open path to inconsistency.** Nothing stops a second service from
  bypassing the rule and creating a `Payment` directly.
:::

:::callout{type="pattern"}
### Correct: the invariant inside the aggregate, a factory method for the result {#payment-aggregate-heading}

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (alternative: recordPayment)"}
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
    // ... id, status, items, factory method `place()`, see above ...

    public function recordPayment(Money $amount, PaymentMethod $method): Payment
    {
        if ($this->status !== OrderStatus::Confirmed) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Paid->value,
            );
        }

        if (!$amount->equals($this->totalAmount())) {
            // Acknowledged shortcut – the full model throws a named exception here.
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

`Order::recordPayment()` encapsulates **both the rule and the state transition** inside the aggregate.
The only way to create a `Payment` for an order goes through this method.

The example is an illustrative variant of `markPaid()` from [Aggregate Design](/navrh-agregatu#references-by-id),
and it rests on four classes that the book does not develop further: `Payment`, `PaymentId`,
`PaymentMethod`, and `PaymentRecorded`. The canonical model does not model payment as a separate aggregate;
it keeps it in the `Payment` context across the boundary, where a command is sent. A project
following the book should therefore use `markPaid()`; this listing only shows an alternative in which the payment
is created inside the order. The invariant “only a confirmed order can be paid” is then enforced by
the aggregate itself, not by the hope that someone calls the right service. The application handler then has only
a coordinating role. The terms command and handler are explained in the
[section on application services](#application-services), and in detail in the chapter [CQRS](/cqrs):

:::callout{type="pattern"}
### An application handler over the aggregate {#payment-handler-heading}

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

The handler writes two aggregates in one transaction. That is a deviation from the rule of thumb
[one aggregate per transaction](/navrh-agregatu#transactional-consistency), and none
of Vernon's [exceptions](/navrh-agregatu#breaking-the-rule) covers it. Splitting it into two
transactions would allow a paid order without a payment. But according to Khononov, an invariant shared
by two aggregates is a signal that the boundary between `Order` and `Payment` lies
somewhere else. The example keeps the deviation for simplicity. The canonical model heeds that signal: it leaves payment
in the `Payment` context and sends the order only `markPaid()`. An alternative within
a single context is eventual consistency: `Order` records
`PaymentRecorded`, and `Payment` is created only in reaction to the event. The cost is a window during which the
payment does not exist yet, plus the need for compensation on failure.

:::callout{type="note"}
### When a domain service *really* makes sense {#kdy-domain-service-heading}

A domain service is the right choice in three precisely defined cases:

- **An operation over 2+ aggregates.** The classic `MoneyTransferService::transfer($from, $to, $amount)`.
  The rule “the sum of balances stays constant” concerns two accounts and belongs to neither
  one. The service changes both accounts. Saving them in one transaction is a deliberate violation of
  the rule of thumb [one aggregate per transaction](/navrh-agregatu#transactional-consistency);
  without an [exception](/navrh-agregatu#breaking-the-rule), the transfer is split up by a saga (see
  [Supporting Tactical Patterns](/mene-zname-vzory#ds-priklad)).
- **A stateless calculation with external knowledge.** A tax rate by jurisdiction and type
  of goods, a currency conversion at the current exchange rate. The logic is purely domain logic, but
  the inputs come from outside.
- **A generic domain operation without a natural owner.** “Clean up expired
  reservations older than X days.” An action over a set of aggregates, where none of them
  is the natural owner of the rule.

In all other cases, the rule belongs in an aggregate, a value object, or a
specification ([Specification Pattern](#specification-pattern)).
:::

## 10.10 Specification Pattern {#specification-pattern}

The Specification Pattern (Eric Evans, *DDD*, ch. 9) encapsulates a domain rule
in a separate object with an `isSatisfiedBy()` method. The rule “an order
is eligible for shipping” then exists in one place. The same specification serves
validation in the aggregate, filtering of collections, and selection in the repository. Small rules
are composed with the `and()`, `or()`, and `not()` combinators into more complex ones, without copying
conditions around the code.

The full treatment, including the PHP implementation, the combinators, and the integration with Doctrine,
is in the [Specification Pattern](/mene-zname-vzory#specification) section
of the Supporting Tactical Patterns chapter.

## 10.11 Implementing domain events {#domain-events}

A domain event is a fact in the past tense: the registration took place, the payment was recorded. In Symfony 8, code models it as an immutable PHP class that the aggregate records when its state changes:

:::callout{type="pattern"}
### Example: implementing a domain event in Symfony 8 {#domain-event-example-heading}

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
        // The event carries primitives – it serializes without depending on the VO classes.
        $this->userId = $userId->value;
        $this->email = $email->value;
    }
}
:::
:::

`UserRegistered` carries the minimum needed to restore context: the user ID, the email, and the time of registration.
Unlike the order events, which carry value objects (see
[Aggregate Design](/navrh-agregatu#references-by-id)), these are primitives. The Identity context
([Authorization in DDD](/autorizace-v-ddd)) also subscribes to the event, which is why it has the shape
of an integration event.
Listeners and external consumers assemble their reaction from these three values without reaching back into `UserRepository`.
The constructor matches the call `record(new UserRegistered(...))` in the
`User::register()` factory in the [Implementing entities](#entities) section.

:::callout{type="note"}
### Symfony EventDispatcher vs. Messenger for domain events {#dispatcher-vs-messenger-heading}

Symfony offers two mechanisms for “something happened”:

- **EventDispatcher** (`EventDispatcherInterface`) – synchronous,
  in-process. Listeners run immediately in the same PHP request, in a shared
  memory space. No serialization, no network round trip.
- **Messenger** (`MessageBusInterface`) – can be synchronous or asynchronous.
  It supports transports (RabbitMQ, Redis, the database through Doctrine), a retry strategy,
  and message serialization. The receiver can run in another process or on another server.
  The transport can be set with the `#[AsMessage(transport: 'async_events')]` attribute directly on the message
  class; the `framework.messenger.routing` configuration takes precedence over the attribute,
  so a per-environment override remains possible
  [[9]](https://symfony.com/doc/current/messenger.html).

**The choice follows the receiver's role:**

- **Listeners inside the context** (a read model of the same context, an audit log,
  cache invalidation) → a synchronous `event.bus` in Messenger. The listener runs
  in the same request and, under the `doctrine_transaction` middleware, in the same transaction as well.
  This is how the [registration handler](#command-handler-example-heading) sends events.
- **Communication across a context boundary** (another context or
  service processes the event) → Messenger with an asynchronous transport. The message reaches the broker,
  and the other context consumes it. In production, reliable delivery is provided by the
  [Outbox Pattern](/outbox-pattern).
- **Framework technical hooks** (kernel events, Security and form events)
  belong to the EventDispatcher. Domain events do not pass through it.

A single bus for domain events has a practical reason. Moving a listener
from synchronous to asynchronous processing then becomes a routing change in configuration,
not a code rewrite. An asynchronous transport has a cost, though: serializing every message,
losing the shared transaction, and managing extra transports. The transport is therefore decided by
the boundary the event crosses, not by a hypothetical future need.
:::

:::callout{type="warn"}
### Why not a Doctrine lifecycle listener {#doctrine-listener-heading}

A third approach you will often meet in Symfony projects: a Doctrine listener
(`#[AsDoctrineListener]`) on `onFlush` or `postFlush` that picks out the
aggregates itself and emits their events. It looks like a saving: the application layer does not have to know about publishing.
Both events, however, have limitations that only show up in production.

In `onFlush`, Doctrine has already computed the changesets, so a plain `persist()` of a new
object does not make it into the flush in progress; you have to call
`UnitOfWork::computeChangeSet()` or, for a changed entity, `recomputeSingleEntityChangeSet()`.
In `postFlush`, on the other hand, you cannot safely call `flush()`; recursing into a flush that has just
finished ends in undefined behavior. Event publishing thus ends up
in code with the tightest coupling to ORM internals, which is also the hardest to test.
Both limitations are described in the Doctrine documentation
[[10]](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/events.html).
That is why an explicit dispatch in the application layer (or an Outbox) is the default choice
in this book.
:::

## 10.12 Error handling strategy in DDD {#error-handling}

In DDD, exceptions differ by the layer in which they arise. Each layer
has different responsibilities and a different kind of error:

:::callout{type="note"}
### Exception types by layer {#exception-types-heading}

- **Domain exceptions** – violations of domain rules and invariants.
  The domain model (entities, aggregates, value objects) throws them.
  Examples: `InvalidOrderStateTransitionException`,
  `InsufficientFundsException`, `DuplicateEmailException`.
  `OrderNotFoundException` belongs here too: a missing aggregate is an error in the language
  of the domain, so the exception lives in `Domain\Exception`, and the repository throws it from `get()`.
- **Application exceptions** – use case errors that do not violate a domain rule:
  invalid command input or a missing permission. They arise in handlers
  and in bus middleware.
  Example: `ValidationFailedException` from the `validation` middleware.
- **Infrastructure exceptions** – technical errors (database, network, file system).
  They arise in the infrastructure layer, and the application layer catches them.
  Examples: `ConnectionException`, `TimeoutException`.
:::

:::callout{type="pattern"}
### Example: a custom domain exception {#custom-exception-heading}

:::code{language="php" filename="src/Ordering/Domain/Exception/InvalidOrderStateTransitionException.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Exception;

/**
 * Thrown when the order state transition rules are violated.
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

    /** Not every violation is a transition – adding an item outside Draft is not one either. */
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

The other domain exceptions the book uses follow the same approach. All of them extend
`\DomainException`, and a named factory carries the wording of the error, so the message text
is not repeated at every `throw`:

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

`UserManagement` has its own family with the same structure. `DuplicateEmailException`
with the `with(Email $email)` factory is defined
[next to the registration handler](#duplicate-email-exception-heading). The remaining two protect
account activation, and both have a `forUser(UserId $id)` factory:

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

The canonical `User` from this chapter has no activation. Both exceptions come into use only with the extended
activation model with `VerificationToken` in the chapters
[Migrating from CRUD to DDD](/migrace-z-crud) and [Anti-Patterns and Common Mistakes](/anti-vzory).
:::

:::callout{type="warn"}
### Recommendations for exceptions in DDD

- **A custom base class or marker interface per context** (`UserManagementException`) lets you catch “all domain errors of this context” with a single `catch`. SPL's `\DomainException` is a child of `\LogicException`, which by SPL semantics means a programmer error, not an expected runtime state; the examples in this book extend it as an acknowledged shortcut.
- **Static factory methods** (`cannotTransition()`) keep exception creation readable and consistent.
- **Infrastructure exceptions do not propagate into the domain layer.** The repository catches them and translates them into domain exceptions.
- Translating a domain exception into an HTTP response (400, 404, 409) belongs in one place. A controller can handle it for a single use case; across the application, an `ExceptionListener` or the `#[WithHttpStatus]` attribute on the domain exception pays off. Analysis in the [section on controllers](#controllers).
:::

## 10.13 Implementing application services {#application-services}

The trio of command, handler, and bus appears here for the first time, so a brief word on the terms.
A **command** is an immutable object describing an intent:
“register a user with this name and email.” It has no behavior and carries only the use case
data. A **handler** is the class that carries out the command: it loads the aggregates, calls
the domain method, and saves the result.

The **command bus** connects the two. The caller hands the command to the bus (`MessageBusInterface`
from Symfony Messenger), and the bus finds the matching handler by message type. Between
the dispatch and the handler, middleware is inserted as well: `validation` runs the Symfony
Validator over the command, and `doctrine_transaction` wraps the handler in a database
transaction.

The book uses the bus this early because it is the idiomatic Symfony path: the controller
does not know the handler, only a description of the intent. The same command can later be processed asynchronously
without touching the calling code. The full treatment, including separate buses for commands
and queries, is in the chapter [CQRS](/cqrs).

In Symfony 8, then, an application service takes the form of a command or query handler. It loads aggregates through the repository,
calls a domain method, and writes the result; no domain rules live in it:

:::callout{type="pattern"}
### Example: implementing a command handler in Symfony 8 {#command-handler-example-heading}

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUser.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Command;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RegisterUser
{
    public function __construct(
        // The trim is here on purpose: UserName trims its input, so without it
        // "  a  " would pass the length check and fail only in the value
        // object, as a 500. An HTML form hides this, because TextType
        // trims on its own – a JSON endpoint does not.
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
            // An explicit flush because of the unique constraint: the
            // doctrine_transaction middleware flushes only after the handler returns, and a
            // constraint violation would bubble up outside this try/catch. The commit is still
            // controlled by the middleware.
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            // We rely on the DB unique constraint on the `email` column. An application check
            // through findByEmail() is not enough against concurrent registrations (a TOCTOU
            // race – two parallel calls both pass the check and both save).
            throw DuplicateEmailException::with($email, $e);
        }

        // Without this step, UserRegistered stays inside the aggregate and nobody
        // learns about the registration – not even the listener that creates the login
        // record. The user then cannot log in, and nothing fails along the way.
        foreach ($user->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::
:::

:::callout{type="warn"}
### The race condition in the naive variant with `findByEmail()` {#register-race-heading}

A naive handler checks uniqueness through `findByEmail()` before `save()`.
That is a **TOCTOU race**: two parallel registrations with the same email both pass the check (neither of them sees
the other one's write yet), and both are saved successfully. You end up with two users with the same email.

A safe solution has two layers:

- **A DB unique constraint** on the `email` column. The second INSERT
  throws a `UniqueConstraintViolationException`. It is the only layer that
  guarantees uniqueness even under concurrent requests.
- **Translation into a domain exception** in the command handler, so the controller does not
  have to know infrastructure types. The repository cannot do it in this form, because its `save()`
  only calls `persist()`. The handler therefore deliberately imports `EntityManagerInterface`
  and the DBAL exception. It is a pragmatic departure from the
  [Dependency Rule](/architektonicke-styly#clean), forced by the explicit flush.

The explicit `flush()` in the handler has a concrete reason: the database constraint is
evaluated only at flush time (see [double transaction](#double-transaction-heading)). If the infrastructure exception is to be translated
into a domain exception while still in the handler, the flush has to happen inside its `try` block.
At commit time, the middleware then only confirms the SQL already written.

You can keep the application check through `findByEmail()` *in addition*, for a nicer
error message in the common (non-concurrent) case, but **never as the only protection**.
:::

:::callout{type="pattern"}
### Example: a domain exception with a factory method {#duplicate-email-exception-heading}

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
### Example: implementing a query handler in Symfony 8 {#query-handler-example-heading}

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

// Its own file – PSR-4 would not find a second class in GetUserProfile.php.
// The query response: we let neither value objects nor the aggregate out;
// neither the template nor the API could do anything useful with them.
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

:::code{language="php" filename="src/UserManagement/Profile/Query/GetUserProfileHandler.php (version over the aggregate)"}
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

`RegisterUserHandler` and `GetUserProfileHandler` are application services (command and query handlers).
They coordinate the use case and delegate domain logic to the entity or a domain service.

Reading here goes through the aggregate's repository, that is, through the write model. For four fields that is enough,
and it adds no unnecessary layer. As soon as the profile starts showing the number of orders or
the membership level, it stops working out: the data lives in other contexts, and the aggregate has nowhere
to get it from. That boundary is the subject of the [chapter on CQRS](/cqrs#query-handler-example-heading),
where `GetUserProfileHandler` reads from its own read repository and returns a richer
`UserProfileViewModel`.

:::callout{type="note"}
### Where to validate: Symfony Validator vs. domain validation {#validace-kde-heading}

DDD has two kinds of validation, each in a different layer:

- **Symfony Validator (application layer)** – validation of input data
  at the level of Commands and Queries: email format, name length, required fields.
  The `#[Assert\Email]` and `#[Assert\NotBlank]` attributes belong directly
  on the command classes. This validation protects the domain layer from invalid input.
- **Domain validation (domain layer)** – domain rules enforced by
  entities, aggregates, and value objects: “a user with this email already exists,”
  “an order cannot be confirmed without items.” It is part of the domain model
  and must not depend on the Symfony Validator.

**The rule:** the value object always enforces the format; it is its invariant.
The Symfony Validator repeats the same check at the edge of the application, so that invalid input
ends with an understandable error message, not a domain exception. The order of the two checks
has a visible consequence: the validator runs on the raw string from the request, that is, **before**
`Email::fromUserInput()`. An address with leading or trailing spaces therefore ends in a 422, not a 409; normalization
never gets to it. Semantic
rules (“a user with this email already exists”) belong exclusively to the domain layer.

The double format check is not free redundancy: both sides have to agree.
`Assert\Email` defaults to the `html5` mode, which is looser than `strict`; the
`strict` mode requires the `egulias/email-validator` package. A command with `html5` and a VO
with `FILTER_VALIDATE_EMAIL` therefore let through different sets of addresses, and the difference shows up
only as a domain exception instead of a validation message. That is exactly why the `RegisterUser` command above chooses
`strict`.

How much validation belongs at the edge of the application is also an open dispute. Advocates
of the always-valid model argue that an aggregate must never exist in an invalid state
and that validation at the edge is only better UX. The other camp allows a temporarily invalid
model and concentrates validation in a single step before saving. The book holds
the first position.
:::

## 10.14 Implementing controllers {#controllers}

A controller is an adapter between HTTP and the application layer. It may validate the input format,
transform it into a command/query, dispatch it, and translate a domain exception
into an HTTP response. It may not carry domain rules, call repositories directly,
or manipulate aggregates.

For this, Symfony offers `#[MapRequestPayload]`: it deserializes and validates a JSON
request directly into a typed command. For classic HTML forms there is the
`#[MapRequestPayload(acceptFormat: 'form')]` variant, or Symfony Form.

:::callout{type="pattern"}
### Example: a controller with MapRequestPayload (JSON API) {#controller-example-heading}

The controller is the JSON counterpart of the HTML form from the [chapter on CQRS](/cqrs#buses-example-heading). Both send the same command and differ only in how they read input and what they return. That is why they have different names and can exist side by side in a project.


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

`MapRequestPayload` takes over deserialization, validation through the Symfony Validator
(the `#[Assert\…]` attributes on the command), and the translation of a validation error into HTTP 422.
The controller thus has only three responsibilities: the dispatch, mapping domain exceptions
to HTTP, and returning the response.

:::callout{type="warn"}
### Messenger wraps exceptions {#handler-failed-exception-heading}

A common trap: `catch (DuplicateEmailException)` around `dispatch()` never catches
anything. Synchronous Messenger wraps every exception from a handler in a
`HandlerFailedException`, so the original type never reaches the catch block. The wrapped
exceptions are available through `getWrappedExceptions()`; it returns an array, because one
message can have several handlers. The controller therefore catches the envelope, walks through the wrapped
exceptions, and responds to known domain types with an HTTP response. Everything else it rethrows. Silence after an unknown error
would mask a real failure. If you do not want to repeat the iteration
in every controller, write a command bus decorator that unwraps the first
wrapped exception and throws it again. `HandleTrait` does not unwrap exceptions
either. It does return the handler's return value (from `HandledStamp`),
but it lets `HandlerFailedException` through wrapped, just like a direct dispatch.
:::

:::callout{type="note"}
### Symfony Form belongs on top of a command, not an entity {#form-nad-commandem-heading}

The `Form/` directories in the [project structure](#project-structure) hold the FormTypes
for HTML forms. The value of `data_class` is what matters: the form binds
to the command (DTO), never to a domain entity. The Form component sets
properties directly and bypasses the aggregate's factory methods and invariants. A half-filled
form would hold `User` in an inconsistent state. The flow is the same as with the JSON
API: the Form fills `RegisterUser`, the controller dispatches it, and only the handler
creates the aggregate. With a readonly command whose constructor has required parameters,
`data_class` does not work. Without data passed in, the Form tries to call `new RegisterUser()`
without arguments and ends in an `ArgumentCountError`. With a prefilled instance, in turn,
PropertyAccess cannot write into promoted `readonly` properties and throws a
`NoSuchPropertyException`. The form therefore returns an array, and the controller assembles the command
from it.

This has one consequence that is often overlooked: **without `data_class`, the form does not pick up the command's
constraints.** Validation runs only on the bus, that is, after the command is assembled. An empty
field, which `TextType` maps to `null`, therefore breaks the constructor before validation
is ever reached. In the browser, HTML5 `required` masks this, but a client without client-side validation
gets a 500. The form therefore needs its own `NotBlank` on every field, even though the command carries the same
rule.
:::

:::callout{type="note"}
### Symfony idioms: `#[AsAlias]` for repositories {#symfony-idiomy-asalias}

Instead of aliasing in `services.yaml`, you can put the
`#[AsAlias]` attribute directly on the implementation:

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php (with AsAlias)"}
<?php

use App\UserManagement\Domain\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(id: UserRepository::class)]
final class DoctrineUserRepository implements UserRepository
{
    // ...
}
:::

The DI Container automatically registers the `UserRepository` interface as an alias
for `DoctrineUserRepository`. `services.yaml` stays clean, and the binding lives in the same
file as the implementation. For most projects, this is the preferred path.
:::

The controller is thin, so the weight of testing sits below it. Aggregates are tested as
plain PHP without a kernel. Application handlers are covered by a unit test with an in-memory fake
repository. The fake does not verify the unique constraint, its translation into a domain exception, or the transactional
behavior; those belong in an integration test against a test database.
The chapter [Testing DDD](/testovani-ddd) goes through concrete tests layer by layer.

Authorization stays outside the controller as well; it has its own chapter,
[Authorization in DDD](/autorizace-v-ddd). In brief:
the question “may this user perform this use case on this object” is answered by
the use case layer through a Symfony Voter, while domain invariants stay
in the aggregate. The chapter introduces a four-layer framework, from the HTTP firewall to rules
at the field level, and shows why domain rules do not belong in a Voter.

## 10.15 Dependency Injection and autowiring {#dependency-injection}

In Symfony 8, the DI Container binds interfaces from the domain layer to concrete implementations in the infrastructure.
The configuration determines which class autowiring injects when a handler type-hints `UserRepository`:

:::callout{type="pattern"}
### Example: service configuration in Symfony 8 {#dependency-injection-example-heading}

:::code{language="yaml" filename="config/services.yaml (excerpt: domain services)"}
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    # Register all services in the src/ directory
    App\:
        resource: '../src/'
        exclude:
            - '../src/Kernel.php'
            - '../src/*/Domain/Model/'
            - '../src/*/Domain/ValueObject/'
            - '../src/*/Domain/Event/'

    # Interface → implementation alias. The key is the interface FQN, the value is an @ reference
    # to an existing service (DoctrineUserRepository is already registered by the App\: block
    # above). The result is a single instance that both names refer to.
    App\UserManagement\Domain\Repository\UserRepository: '@App\UserManagement\Infrastructure\Repository\DoctrineUserRepository'
    App\Ordering\Domain\Repository\OrderRepository: '@App\Ordering\Infrastructure\Repository\DoctrineOrderRepository'

    # Messenger buses are configured in config/packages/messenger.yaml, not here.
    # With two or more buses, default_bus is mandatory; otherwise FrameworkBundle
    # refuses to compile the container:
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
### Watch out: an `@...` alias vs. a new `class: ...` service {#alias-vs-class-heading}

Two similar notations in `services.yaml` behave differently:

- `App\…\UserRepository: '@App\…\DoctrineUserRepository'` – an **alias**.
  The container uses the existing service under a second name. One instance, two names.
- `App\…\UserRepository: { class: App\…\DoctrineUserRepository }` – a **new service**
  under the interface key. A *second* instance of `DoctrineUserRepository` is created. Both get
  the same EntityManager, but any state the repository holds exists twice, and a decorator
  or tag set on one instance does not apply to the other. With autowiring, it is then not
  obvious at first glance which instance the container injects into dependent services.

The more idiomatic form is the `#[AsAlias]` attribute directly on the implementation; see
[Symfony idioms: `#[AsAlias]` for repositories](#symfony-idiomy-asalias). YAML configuration
fits when the implementation belongs to another package that you cannot modify.
:::

The alias ensures that the Symfony DI Container injects the same instance of `DoctrineUserRepository`
everywhere a dependency type-hints `UserRepository`. Domain models, value objects,
and events are excluded from auto-registration; they are not services but data. If you do not want
to maintain glob patterns in `services.yaml`, mark such a class with the
`#[Exclude]` attribute from `Symfony\Component\DependencyInjection\Attribute`; the container
then skips it regardless of `resource:`.

### Autowiring with separate Bounded Contexts {#autowiring-bounded-contexts}

In larger projects with several Bounded Contexts, autowiring is configured for each context separately.
Each context gets its own block in `services.yaml`, so the boundary shows up in the service container too.
The following configuration **replaces** the `App\:` block from the previous example; it does not add to it. The difference
is noticeable: the catch-all `App\:` also registers whatever was forgotten, while a per-context list has nothing
of the kind. A class in a directory missing from the list is not a service at all. If nothing depends on it
(a handler, a controller), the error is reported not by `lint:container` but only at runtime.

:::callout{type="pattern"}
### Example: separate autowiring for each Bounded Context {#autowiring-bc-example-heading}

:::code{language="yaml" filename="config/services.yaml (the book's canonical configuration)"}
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
    # SharedKernel: components shared across contexts
    # ──────────────────────────────────────────────────
    App\SharedKernel\:
        resource: '../src/SharedKernel/'
        exclude:
            # The whole Domain/, not just Domain/ValueObject/: Money and Currency
            # sit directly in Domain/ and would otherwise be registered as services.
            - '../src/SharedKernel/Domain/'

    # ──────────────────────────────────────────────────
    # Contexts from the chapters on authorization, the Outbox, and sagas
    #
    # WARNING: these directories appear only in chapters 11, 14, and 15. If you read
    # in order, add each line with its chapter – otherwise container
    # compilation fails with “The file ../src/Reporting/ does not exist.”
    # ──────────────────────────────────────────────────
    App\Identity\: { resource: '../src/Identity/', exclude: ['../src/Identity/Domain/'] }
    App\Outbox\:    { resource: '../src/Outbox/' }
    App\Inbox\:     { resource: '../src/Inbox/' }
    App\Reporting\: { resource: '../src/Reporting/' }
    # The bus middleware from 12.15 sits outside the contexts. Add this line
    # only together with it – a nonexistent directory breaks container compilation with
    # “The file ../src/Infrastructure/ does not exist.”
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

The last eight lines are aliases from interfaces to implementations. Autowiring would create most of them
on its own, because the interface and its only implementation sit in the same `resource` block
(see the [chapter on architectural styles](/architektonicke-styly#hexagonal-symfony-di-heading)).
An explicit line, however, documents the choice of the default adapter, and it survives even when a real payment gateway
appears next to `InMemoryPaymentGateway` and the automatic alias disappears.

:::callout{type="note"}
### Benefits of separate autowiring for Bounded Contexts

Each context has its own configuration block, so the boundaries are readable at the infrastructure level as well. Exclude rules can be set for each context separately: one has domain services, another does not. When a context moves into a separate package or microservice, removing its block from `services.yaml` is enough.
:::

:::callout{type="note"}
### What belongs in the shared folder (SharedKernel)? {#shared-folder-heading}

The shared folder holds only components that are not tied to a single context:

- the `AggregateRoot` base class,
- value objects with the same meaning in all contexts (`Money`, `Currency`),
- utilities for working with dates and times, and generic exceptions,
- infrastructure components used by several contexts.

The domain models, repositories, and value objects of a specific context (including identifiers such as `UserId`) belong in their own Bounded Context, not in `SharedKernel/`.
:::

## 10.16 Further reading and citations {#further-reading}

1. Symfony – [*The Symfony Framework Best Practices*](https://symfony.com/doc/current/best_practices.html). The recommendation of attribute-based Doctrine mapping, and the caveat that allows a deviation from the default directory structure.
2. PHP Manual – [*Lazy Objects*](https://www.php.net/manual/en/language.oop5.lazy-objects.php) (PHP 8.4). Native lazy ghosts and lazy proxies without a generated subclass.
3. Doctrine ORM – [*Basic Mapping*](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/basic-mapping.html). Support for property hooks since ORM 3.4, and the behavior of DQL over the value stored in the column.
4. Martin Fowler – [*Data Mapper*](https://martinfowler.com/eaaCatalog/dataMapper.html), *Patterns of Enterprise Application Architecture* (2002). The parent pattern of a separate persistence model.
5. Vladimir Khorikov – [*Having the domain model separate from the persistence model*](https://enterprisecraftsmanship.com/posts/having-the-domain-model-separate-from-the-persistence-model/) (2016). The argument against a full-fledged persistence model.
6. Matthias Noback – [*DDD entities and ORM entities*](https://matthiasnoback.nl/2022/04/ddd-entities-and-orm-entities/) (2022). “80% decoupling” as an alternative to a separate model; follows up on [*DDD and your database*](https://matthiasnoback.nl/2020/05/ddd-and-your-database/) (2020).
7. Symfony – [*Object Mapper*](https://symfony.com/doc/current/object_mapper.html). Declarative object-to-object mapping through the `#[Map]` attribute.
8. Doctrine ORM – [*UPGRADE.md*](https://github.com/doctrine/orm/blob/3.7.x/UPGRADE.md). Removal of the annotation and YAML drivers in ORM 3, and the status of native lazy objects.
9. Symfony – [*Messenger*](https://symfony.com/doc/current/messenger.html). Message routing, the `#[AsMessage]` attribute, and the precedence of the `framework.messenger.routing` configuration.
10. Doctrine ORM – [*Events*](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/events.html). The limitations of `onFlush` and `postFlush` that make a lifecycle listener unsuitable for publishing domain events.
11. Matthias Noback – [*Does it belong in the application or domain layer?*](https://matthiasnoback.nl/2021/02/does-it-belong-in-the-application-or-domain-layer/) (2021). A heuristic for dividing work between the application and domain layers.
12. Vladimir Khorikov – [*Domain events: simple and reliable solution*](https://enterprisecraftsmanship.com/posts/domain-events-simple-reliable-solution/) (2017). Collecting events in the aggregate and publishing them only after the commit.
13. In this book, the follow-up chapters are [Aggregate Design](/navrh-agregatu), [CQRS](/cqrs), [Outbox Pattern](/outbox-pattern), and [Testing DDD](/testovani-ddd).

:::faq{}
- question: Where does the domain layer belong in a Symfony project, and why keep it separate?
  answer: 'The domain layer belongs in its own directory, separate from controllers, Doctrine mapping, and infrastructure. In this book, that is <code>src/&lt;BoundedContext&gt;/Domain/</code>, for example <code>src/UserManagement/Domain/</code>. The isolation lets you test and refactor the model without depending on the Symfony lifecycle, and it allows you to move the domain to another technology stack. See the <a href="#project-structure">Project structure section</a>.'
- question: How do you map an aggregate in Doctrine without the domain depending on the ORM?
  answer: 'This book uses Doctrine attributes directly on the aggregate as the pragmatic default choice: they are metadata, not behavior. A domain without a single trace of the ORM requires a separate persistence model, which this book calls the <strong>Persisted Object Pattern</strong>. The domain class stays a POPO; next to it, in the infrastructure, sits a separate persistence class with attributes and a mapper between the two. The parent pattern is Fowler''s <em>Data Mapper</em>. Both Khorikov and Noback call this separation expensive and, in most projects, unnecessary, so it is a minority choice, not the default recommendation. Details in the <a href="#persisted-object-pattern">Persisted Object Pattern – a separate persistence model section</a>.'
- question: How do you tell an Application Service from a Domain Service?
  answer: 'A Domain Service holds pure domain logic that naturally belongs to no aggregate or value object; it is stateless and does not talk to the infrastructure. An Application Service, by contrast, orchestrates a use case: it takes input from the controller, loads aggregates through the repository, calls the domain logic, and hands the result over for persistence. An Application Service never contains domain rules, only a sequence of steps. A detailed analysis is in the <a href="#application-services">Implementing application services section</a> and the <a href="#domain-services">Domain services (and when not to use them) section</a>.'
- question: Should domain operations throw exceptions or return a Result type?
  answer: 'In the PHP and Symfony ecosystem, exceptions are the dominant approach. When an invariant is violated, the aggregate throws a specific domain exception (for example, <code>InsufficientFundsException</code>). The application layer translates it into an HTTP response or a message for the user. A Result/Either type is possible in PHP, but it adds complexity without a matching benefit. Controllers react only to domain subtypes (with Messenger, unwrapped from <code>HandlerFailedException</code>) and never catch a generic <code>Exception</code>. The variants are analyzed in the <a href="#error-handling">Error handling strategy in DDD section</a>.'
- question: When should you use a Doctrine Custom Type for a Value Object?
  answer: 'A Doctrine Custom Type fits where a value object is stored as a simple value in a single column: an email, a URL, a custom identifier. The Custom Type translates the value object into a primitive on write and reconstructs it on read. Domain code then always works with a typed object. For value objects composed of several columns, such as <code>Money</code> with an amount and a currency, <code>embeddable</code> mapping is a better fit (see <a href="/navrh-agregatu#symfony-doctrine">Mapping in Doctrine</a>). A detailed analysis is in the <a href="#doctrine-custom-types">Doctrine custom types for Value Objects section</a>.'
:::
