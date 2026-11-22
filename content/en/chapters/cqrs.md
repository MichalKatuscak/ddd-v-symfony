---
route: cqrs
path: /en/cqrs
title: CQRS
page_title: "CQRS in Symfony 8 | DDD Symfony"
meta_description: "CQRS in Symfony 8: separating the command and query sides with Messenger, read models, eventual consistency, and a practical bus alias configuration."
meta_keywords: "CQRS, Command Query Responsibility Segregation, Symfony Messenger, bounded contexts, domain models, commands, queries, command handlers, query handlers, asynchronous processing, Event Sourcing, DDD, Symfony 8, read model, eventual consistency, ViewModel, projections, dead letter queue"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-11-22
breadcrumb_name: CQRS
schema_type: TechArticle
schema_headline: "CQRS in Symfony 8"
chapter_number: "12"
category: Patterns
deck: "CQRS in Symfony 8: a separate model for writing and for reading, a command bus and a query bus in Messenger, read models, and eventual consistency. Plus the cases where CQRS does not pay off."
reading_time: 40
difficulty: 3
github_examples: Chapter05_CQRS
---

## 12.01 What is CQRS? {#what-is-cqrs}

CQRS starts from a plain observation: **the model that serves for writing data does not have to be
the same model that serves for reading it**. CQRS (Command Query Responsibility Segregation) carries
the separation of reads and writes from a single method over to the whole model. Greg Young described it
[[1]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf).
Its roots go back to Bertrand Meyer's Command-Query Separation (CQS)
[[2]](https://martinfowler.com/bliki/CommandQuerySeparation.html). In *CQRS Documents*, Young
adds that in the first years people talked about the pattern as an extension of CQS at a higher level,
and he himself calls that formulation inaccurate. After years of the two terms being confused, CQRS settled
as a pattern in its own right, not as a variant of the older rule.

A traditional application uses one entity for both (typically a Doctrine ORM entity):
it creates an order and also shows it in a list through the same `Order` object.
CQRS splits this responsibility into two models, each with its own job
and its own optimization profile.

:::callout{type="note"}
### Core principles of CQRS {#zakladni-principy-heading}

- **Commands** – Messages that change the state of the system. In strict CQS they return no data; in practice, CQRS commands often return at least the identifier of the created record.
- **Queries** – Messages that return data but do not change the state of the system.
- **Separate models** – A write model (a rich domain model with domain logic) and a read model (a simple denormalized data structure optimized for queries).
- **Separate databases** – Advanced implementations can split reads and writes into separate databases and scale them independently.
:::

CQRS is often combined with [Event Sourcing](/event-sourcing), which stores the history of changes
as a sequence of events instead of the current state. The two patterns are **independent**, though.
A full CQRS implementation can stand on classic Doctrine ORM persistence on the write side
and denormalized tables on the read side, without Event Sourcing.

:::callout{type="note"}
### Three myths about CQRS {#cqrs-myty-heading}

- **“CQRS requires Event Sourcing.”** It does not; see the paragraph above.
- **“CQRS requires two databases.”** Young describes the read side as a thin layer that
  reads from the **same** database as the write side and projects rows straight into DTOs. A separate store
  is one of the options, not part of the pattern's definition.
- **“CQRS requires a queue.”** The Azure Architecture Center puts it directly: messaging
  is not a prerequisite for CQRS
  [[3]](https://learn.microsoft.com/en-us/azure/architecture/patterns/cqrs).
  Udi Dahan adds that the way commands are processed is an implementation detail
  [[4]](https://udidahan.com/2009/12/09/clarified-cqrs/). In this chapter the message bus is
  the chosen tool, not a precondition of the pattern.
:::

## 12.02 CQS vs. CQRS – where is the line? {#cqs-vs-cqrs}

Bertrand Meyer formulated **Command-Query Separation (CQS)** as a rule
at the method level: every method either changes state (a command) or returns a value (a query),
never both. CQS is a design rule for class interfaces.

Greg Young moved the same idea from the method to the **model**: CQRS splits one domain
model into two, each with its own set of classes and its own optimization profile. A separate
store is optional (see [Three myths about CQRS](#cqrs-myty-heading)).
Young stresses that CQRS **is not an architecture** but an architectural
pattern. It describes something inside a single system or component, not the arrangement of the whole application
[[5]](https://gregfyoung.wordpress.com/2012/09/09/cqrs-is-not-an-architecture/).

:::callout{type="pattern"}
### CQS vs. CQRS – overview {#cqs-vs-cqrs-tabulka-heading}

| Aspect | CQS | CQRS |
|---|---|---|
| Level | Method / class | Domain model inside a system |
| Rule | A method either changes state or returns data | A separate write model and read model |
| Number of models | One shared model | Two (or more) separate models |
| Database | Shared | Can be separate (write DB + read DB) |
| Complexity | Low – it is a convention | Medium to high – it reaches into classes and infrastructure |
| Example | `getBalance()` does not modify the account | `RegisterUserHandler` and `GetUserProfileHandler` work with different data structures |
:::

CQS is the natural starting point for CQRS. Teams that follow CQS at the method level soon find
that the methods changing state need markedly different data than the methods reading it.
CQRS draws the conclusion: two separate models.

:::callout{type="note"}
### Levels of adopting CQRS {#cqrs-urovne-heading}

CQRS can be introduced at several levels of depth:

1. **Separate handlers** – Command and query handlers as separate classes over a shared database and ORM entities. The simplest form of CQRS, suitable for most applications.
2. **Separate models** – The write model builds on domain entities (Doctrine ORM); the read side uses its own DTOs/ViewModels filled by direct SQL through Doctrine DBAL. The database stays shared; the PHP classes are separate.
3. **Separate stores** – A write database (PostgreSQL) and a read store (Elasticsearch, Redis, denormalized tables). Changes propagate asynchronously through events.
4. **CQRS + Event Sourcing** – The write side stores events in an [Event Store](/event-sourcing); the read side builds projections from the event stream. The highest complexity, but also the most freedom.

The sensible path goes through level 1 or 2. Levels 3 and 4 come in only when specific
scaling or domain requirements call for them. The procedure for an existing CRUD application is described
in the chapter [Migrating from CRUD to DDD](/migrace-z-crud).

In DDD, CQRS is usually applied **per Bounded Context**, not globally across the whole application.
A Core Domain with complex logic can benefit from full CQRS (levels 3–4), while supporting and generic
contexts (administration, notifications) do fine with plain CRUD – see [Bounded Contexts](/zakladni-koncepty#bounded-contexts).
:::

## 12.03 Benefits of CQRS {#benefits}

The benefits show mainly in applications with non-trivial domain logic and different requirements
for reading and writing.

The first is separation of responsibilities. The write model carries the domain logic, invariants,
and data consistency; the read side is left with a single job – to deliver data in the shape the screen needs.
Each model contains only what it needs for its work and is optimized independently.
The write side has a normalized relational schema and Doctrine ORM entities with domain
logic; the read side has a denormalized table, an Elasticsearch index, or a Redis cache –
whatever suits the specific queries best. The same separation gives freedom to evolve.
A read model can be rebuilt at any time (a projection rebuild), another one can be added for a new use case, or
the query structure can change, all without touching the write model.

Two more benefits:

- **Scalability** – Young notes that in systems, and especially on the web, the query
  side routinely serves two or more orders of magnitude more operations than the write side
  [[1]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf). CQRS lets you scale
  the read side independently (replicas, caches, CDN) with no impact on the write side.
- **Testability** – Command handlers are tested as domain logic
  (given state → when command → then events/state); query handlers only need the returned data
  checked for correctness. The two responsibilities do not get tangled in one test suite.
  See the chapter [Testing DDD](/testovani-ddd).

## 12.04 Challenges and limitations of CQRS {#challenges}

Instead of one model there are two or more. Every command and every query needs its own
class, a handler, and often its own data structure: where CRUD would get by with one
class, several appear. Separate stores add synchronization: the read model has to
be updated after every change to the write model. A failure in propagation (a queue outage, a projector
bug) lets the models drift apart.

Eventual consistency belongs here too. Between the write and the read model update there is a window
in which the user who has just submitted a form sees the “old” version of the data. UI patterns for it are described
in the [Eventual consistency in practice](#eventual-consistency) section.

The last cost is onboarding the team. Developers used to one model for all operations have to
think differently and understand concepts such as the message bus, eventual consistency, handler idempotence,
and read model projection.

Technical criteria are not the only axis of the decision. Udi Dahan, who helped
popularize the pattern, builds on **how collaborative the domain is**: CQRS pays off where several actors
change the same data according to rules that depend on context
[[6]](https://udidahan.com/2011/04/22/when-to-avoid-cqrs/). A shopping cart is not one of those domains,
because nobody edits someone else's cart, so according to Dahan it is not
a candidate for CQRS. Martin Fowler urges the same caution:
the pattern is decided per Bounded Context, not for the whole system
[[7]](https://martinfowler.com/bliki/CQRS.html).

:::callout{type="warn"}
### When not to use CQRS {#when-not-to-use-cqrs-heading}

CQRS does not pay off if:

- You are building a simple application with minimal domain logic. Classic CRUD
  with Doctrine ORM has fewer classes and a shorter path from the form to the database.
- The requirements for reading and writing are nearly identical. CQRS pays off only once the data
  structures for writing and reading differ markedly.
- The domain is not collaborative – one actor always works on the same data and concurrent changes
  do not collide. Dahan remarks that most teams that adopted CQRS
  should not have done so.
- Reads and writes do not need to scale independently – when the whole application
  runs on one server and handles the load, separate infrastructure is needless overhead.
- The team has no experience with asynchronous processing – problems with eventual consistency
  can cause real trouble without prior practice with distributed systems.

A good compromise is to start with CQRS at level 1 (separate handlers, a shared database)
and extend it gradually. See also
[Anti-Patterns – Over-engineering in simple applications](/anti-vzory#over-engineering).
:::

## 12.05 Symfony Messenger as the foundation of CQRS {#symfony-messenger}

A message bus is not a prerequisite for CQRS. Separate command and query classes called directly from the controller
are a full level 1, and a small application needs nothing more. A bus pays off once shared
infrastructure starts to accumulate around processing: transactions, validation, logging,
deferred execution. In Symfony, Messenger fills this role. The specialized PHP libraries from 2014–2018
have meanwhile ended (`broadway/broadway` is archived) or have not had a commit in years
(`prooph/service-bus`, `SimpleBus`). The choice has narrowed to Messenger or your own thin
layer over the container.

What matters about Messenger for CQRS is the ability to define **several message buses**: for
commands, for queries, and for domain events. Each bus has its own middleware set
and its own processing strategy. The Symfony documentation adds a condition
worth taking seriously: one bus is a good default, and another one is added when
it needs a different middleware stack, not because some pattern recommends it
[[8]](https://symfony.com/doc/current/messenger/multiple_buses.html). The configuration below
meets the condition – the command bus wraps the handler in a transaction, the query bus does not.

:::diagram{fig="12.5-A" title="Symfony Messenger as a CQRS bus" src="images/diagrams/6_cqrs/diagram.svg"}
:::

:::callout{type="pattern"}
### Symfony Messenger configuration for CQRS {#messenger-config-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (the book's canonical configuration)"}
# config/packages/messenger.yaml
framework:
    messenger:
        # This is the canonical configuration for the whole book. The chapters
        # on the Outbox and sagas show only excerpts of it – transport and bus
        # names are the same everywhere, so they fit into one project.
        default_bus: command.bus

        # Transport configuration. Commands and events have their own queue:
        # an overloaded report does not slow down projections, and vice versa.
        # On doctrine://, queue_name tells the queues apart; without it, both would be one queue.
        transports:
            async_commands:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { queue_name: commands }
            async_events:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options: { queue_name: events }
            sync: 'sync://'

        # Bus configuration
        buses:
            command.bus:
                middleware:
                    - validation
                    - doctrine_transaction

            query.bus:
                middleware:
                    - validation

            # Domain events: publish/subscribe, there can be 0..N listeners
            event.bus:
                default_middleware:
                    enabled: true
                    allow_no_handlers: true

        # Message routing - maps specific classes or interfaces to a transport
        # CAUTION: Messenger checks the classes when compiling the container. A nonexistent
        # name breaks every console command with “Invalid Messenger routing
        # configuration: class or interface … not found”. Keep only the messages
        # that your project actually has.
        routing:
            # Operations whose result the caller does not wait for go async.
            # PlaceOrder does NOT belong here: the controller from 12.12 takes
            # the OrderId from the response through HandledStamp, and that never
            # arrives from another process – the request would end with
            # “Call to a member function getResult() on null”.
            # The class appears only in chapter 15 (Outbox). Uncomment the line
            # in chapter 15 – earlier, Messenger would fail while compiling the container
            # with “class or interface … not found”.
            # App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent: async_events

            # Queries are handled synchronously (the default, no need to list them)
            # App\UserManagement\Profile\Query\GetUserProfile: sync
:::
:::

The configuration defines three transports: `async_commands` and `async_events` for processing through a queue, and `sync` for immediate
execution in the same process. There are also three buses. `command.bus` for commands has the
`doctrine_transaction` middleware, an automatic transaction around the handler. `query.bus` has only validation.
The `doctrine://` transport (for example `MESSENGER_TRANSPORT_DSN=doctrine://default`) comes from the `symfony/doctrine-messenger` package; without it,
Messenger reports “No transport supports Messenger DSN”. For AMQP, the equivalent is
`symfony/amqp-messenger`.

`event.bus` serves domain events and differs in one essential point: a command without a handler
is an error, an event without a listener is a normal state. Hence `allow_no_handlers: true`; without it,
Messenger throws `NoHandlerForMessageException` for every event nobody subscribes to yet.

Once you have more than one bus, a plain type hint on `MessageBusInterface`
and a bare `#[AsMessageHandler]` are no longer enough. The type hint gets the `default_bus`, and the handler is registered on
**all** buses. Both are solved explicitly:

:::code{language="php" filename="snippet.php"}
final readonly class OrderPlacedProjectorRegistration
{
    // Injecting a specific bus
    public function __construct(
        #[Target('event.bus')]
        private MessageBusInterface $eventBus,
    ) {}
}

// A handler that belongs to one bus
#[AsMessageHandler(bus: 'event.bus')]
final readonly class OrderPlacedProjector { /* … */ }
:::

The Outbox shows why this matters. A relay that sends a domain event
to `command.bus` runs into a missing handler and exhausts its retries. The event never reaches
the listeners: without a `failure_transport`, Messenger discards it; with one, it ends up in the dead letter queue
from [12.14](#error-handling) and waits for manual intervention. That is exactly what the Outbox is meant to prevent.
`debug:autowiring MessageBus` lists the available aliases.

:::callout{type="warn"}
### `doctrine_transaction` middleware vs. “one aggregate = one transaction” {#doctrine-transaction-konflikt-heading}

The `doctrine_transaction` middleware wraps **the whole handler** in a single transaction.
When a handler calls `save()` on two different aggregates, both are written atomically. That contradicts
the rule from [Transactional consistency: one aggregate per transaction](/navrh-agregatu#transactional-consistency) in Aggregate Design:
*“one command modifies exactly one aggregate.”*

There are two workable strategies:

- **Strict DDD:** the middleware stays on, and **code review enforces the rule “1 command = 1 aggregate.”**
  The middleware then serves only as a safety net for storing the outbox
  and the aggregate in one transaction inside the repository's `save()`. Anyone who breaks the rule is protected
  by the transaction from inconsistent data, not from architectural debt.
- **Without `doctrine_transaction`:** the middleware is turned off, and the repository controls the transaction boundary
  explicitly through `EntityManager::wrapInTransaction()` in its
  `save()` method. The setup takes more work, but “1 save = 1 transaction” holds, and several aggregates
  in one command cannot be stored atomically – which is correct.

The book continues with the middleware turned on – for most projects it is
a pragmatic compromise.
:::

:::callout{type="note"}
### Why two separate buses? {#proc-dva-busy-heading}

Separating the command bus from the query bus rests on the different behavior of the two sides:

- **Different middleware** – The command bus needs `doctrine_transaction` as a safety net;
  the query bus only reads data.
- **Different transports** – Commands can be routed to an async transport (a queue).
  Queries stay synchronous because the user is waiting for the answer.
- **Readable calls** – A controller with `$commandBus` in its constructor changes state; a controller
  with `$queryBus` reads. The difference is visible at first glance.

Separating the buses does not, by itself, stop a message from going to the wrong one. By default, a handler is registered
on **all** buses, so a query sent to the command bus reaches its handler,
transaction and all. Binding to a single bus is enforced only by the attribute parameter `#[AsMessageHandler(bus: 'command.bus')]`,
or by the `messenger.message_handler` tag with the `bus` key.
:::

:::callout{type="note"}
### How to choose commands for asynchronous processing {#async-poznamka-heading}

Operations whose result the user does not wait for go **asynchronous** –
sending emails, generating reports, updating read models, notifications.

Operations that need immediate feedback stay **synchronous**: user registration,
placing an order, logging in. The user waits for the answer (success or a validation error)
and needs it right away.
:::

## 12.06 Implementing commands {#commands}

In Symfony 8, a command is a plain PHP class: an immutable data object (DTO) that carries
all the data needed to perform an operation. It contains no domain logic; it only transports data.

A well-designed command:

- is **immutable** (`readonly` properties) and does not change after it is created;
- carries **validation attributes**, so the `validation` middleware on the command bus checks it before it reaches the handler;
- expresses **intent** through its name – `RegisterUser`, `PlaceOrder`, `CancelSubscription`, not `SaveUser` or `UpdateOrder`;
- works with primitive types (string, int, float) or serializable value objects (`OrderId`, `Money`), because it has to pass safely through an asynchronous channel.

The intent does not come from nowhere. In Young's work, CQRS is preceded by a **task-based UI**, an interface made up
of tasks (“Change delivery address,” “Cancel order”), not a form over an entity with a Save
button. A form mapped to an entity produces a single `UpdateOrder` command, and the information about
what the user actually wanted is lost before it ever enters the domain. The tasks in the UI usually
correspond to the domain events the team found during [Event Storming](/event-storming).

:::callout{type="pattern"}
### PHP: Implementing a command in Symfony 8 {#command-example-heading}

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUser.php (the same file as in ch. 10)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Command;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Command for registering a new user.
 * Immutable DTO – not for domain logic, it only carries data.
 */
final readonly class RegisterUser
{
    public function __construct(
        // The trim is deliberate: UserName trims its input, so without it
        // “  a  ” would pass the length check and fail only in the value
        // object, as a 500. An HTML form hides this, because TextType
        // trims on its own – a JSON endpoint does not.
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(min: 2, max: 100, normalizer: 'trim')]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
        public string $email,

        // The limit must match HashedPassword::fromPlainText(). A looser
        // rule here would let through a password the aggregate then rejects –
        // and instead of a message by the field, the user would get a domain error.
        #[Assert\NotBlank]
        #[Assert\Length(min: 12)]
        public string $password,
    ) {}
}
:::
:::

Validation attributes on the command and domain rules in the handler deal with two different things. Dahan
separates **validation**, which does not depend on context (is the email an email, does the password have enough characters),
from **business rules**, which do (someone already used this email, the customer has used up
the daily limit). A formally valid command can therefore fail in the domain, because the conditions changed
in the meantime. The `validation` middleware does not replace the domain check; it only filters out messages
that are already formally wrong.

:::callout{type="warn"}
### Should commands return a value? {#command-navratova-hodnota-heading}

In strict CQS, commands return no data. Even Fowler accepts a deliberate violation
of the rule: `pop()` on a stack changes state and returns a value at the same time. In his words, he follows
the principle when he can, but breaks it for a usable `pop()`
[[2]](https://martinfowler.com/bliki/CommandQuerySeparation.html). In CQRS, too, it often
pays to return at least the identifier of the newly created record. There are two common approaches:

- **Generate the ID on the client** – The command carries `$userId` as a UUID
  generated before dispatch, and the handler uses it. The client knows the ID immediately, and the command does not have to
  return anything. From the CQS point of view this is the cleaner variant, and it works with an asynchronous transport too.
- **Return the ID from the handler** – The handler returns the ID through `HandledStamp`.
  It breaks strict CQS, but the identity is assigned by the aggregate's factory, not by the caller; that is how
  `PlaceOrderController` does it in [section 12.12](#ec-priklad-heading). **It does not work with an asynchronous transport** – the handler runs in another process, and the result never makes it through HandledStamp back to the original request.
:::

## 12.07 Implementing queries {#queries}

A query differs from a command in the direction of the data flow: it does not change the state of the system, it only reads. The implementation is similar,
an immutable DTO. The difference is that a query **always returns a value**, which the handler passes through `HandledStamp`.

:::callout{type="pattern"}
### PHP: Implementing a query in Symfony 8 {#query-example-heading}

:::code{language="php" filename="src/UserManagement/Profile/Query/GetUserProfile.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\Query;

use Symfony\Component\Validator\Constraints as Assert;

final class GetUserProfile
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $userId
    ) {
    }
}
:::
:::

The query carries a single field: the ID of the user whose profile should be loaded. An invalid UUID is rejected
by the `validation` middleware before processing.

:::callout{type="note"}
### Queries with filtering and pagination {#query-slozitejsi-heading}

Real applications need more than “give me the record by ID.” A query can carry filter
criteria, sorting, and pagination:

:::code{language="php" filename="src/Ordering/Application/Query/ListOrders.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Query;

use Symfony\Component\Validator\Constraints as Assert;

final class ListOrders
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $customerId,

        public readonly ?string $status = null,

        #[Assert\Range(min: 1, max: 100)]
        public readonly int $limit = 20,

        #[Assert\PositiveOrZero]
        public readonly int $offset = 0,

        public readonly string $sortBy = 'createdAt',
        public readonly string $sortDirection = 'DESC',
    ) {
    }
}
:::
:::

## 12.08 Implementing handlers {#handlers}

The handler is where the message meets the logic. In Symfony 8 it is a class with the
`AsMessageHandler` attribute and an `__invoke()` method; Messenger pairs it with the message by the parameter's type hint.

A command handler and a query handler have different responsibilities:

- **Command handler** – Loads the aggregate from the repository, calls a domain method on it
  (which guards the invariants), and saves the changes. It can emit domain events.
  It works with the **domain model** (entities, value objects, repositories).
- **Query handler** – Reads data from an optimized source (a denormalized table,
  Elasticsearch, a cache) and returns it as a ViewModel. **It deliberately bypasses the domain model**,
  because that model is not optimized for reading.

:::callout{type="pattern"}
### PHP: Command handler – RegisterUserHandler {#command-handler-heading}

:::code{language="php" filename="src/UserManagement/Registration/Command/RegisterUserHandler.php (the same file as in ch. 10)"}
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
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateEmailException::with($email, $e);
        }

        // Without this step, UserRegistered stays in the aggregate and nobody
        // learns about the registration – not even the listener that creates the login
        // record. The user then cannot log in, and nothing fails along the way.
        foreach ($user->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::
:::

:::callout{type="note"}
**Note:** This is the same handler the chapter
[Implementation in Symfony 8](/implementace-v-symfony) introduces; CQRS only assigns it to `command.bus`.
Notice what it does **not** contain: a duplicate check through `findByEmail()`. That check would not
protect against concurrent registrations, because a second request fits between the query and the write.
Uniqueness is therefore enforced by a unique constraint; see
[The race condition in the naive variant with `findByEmail()`](/implementace-v-symfony#register-race-heading).
:::

:::callout{type="pattern"}
### PHP: Query handler – GetUserProfileHandler {#query-handler-example-heading}

:::code{language="php" filename="src/UserManagement/Profile/Query/GetUserProfileHandler.php (the version over the read model)"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\Query;

use App\UserManagement\Profile\ReadModel\UserProfileReadRepository;
use App\UserManagement\Profile\ViewModel\UserProfileViewModel;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final class GetUserProfileHandler
{
    public function __construct(
        private UserProfileReadRepository $readRepository
    ) {
    }

    public function __invoke(GetUserProfile $query): ?UserProfileViewModel
    {
        return $this->readRepository->findById($query->userId);
    }
}
:::
:::

The difference shows directly in the dependencies. The command handler works with the domain model
(`UserRepository`, the `User` entity, value objects). The query handler reaches into a **read repository**
(`UserProfileReadRepository`), which returns a ViewModel directly – a simple data structure
for presentation – and never passes through the domain model.

The read repository interface belongs to the read side, not to the domain, and it is deliberately narrow:

:::code{language="php" filename="src/UserManagement/Profile/ReadModel/UserProfileReadRepository.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\ReadModel;

use App\UserManagement\Profile\ViewModel\UserProfileViewModel;

interface UserProfileReadRepository
{
    public function findById(string $userId): ?UserProfileViewModel;
}
:::

## 12.09 ViewModels and read models {#view-models}

A ViewModel (or read model) is a data structure designed for a specific query
or screen. It contains no domain logic; it is purely presentational. The `User` domain entity
protects invariants and encapsulates behavior; `UserProfileViewModel` carries exactly the data
that the template or API endpoint needs.

:::callout{type="pattern"}
### PHP: UserProfileViewModel {#viewmodel-example-heading}

:::code{language="php" filename="src/UserManagement/Profile/ViewModel/UserProfileViewModel.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\ViewModel;

/**
 * Read model for displaying a user profile.
 * Contains only the data needed for presentation - no domain logic.
 */
final readonly class UserProfileViewModel
{
    public function __construct(
        public string $userId,
        public string $name,
        public string $email,
        public \DateTimeImmutable $registeredAt,
        public int $totalOrders,
        public string $membershipTier,
    ) {
    }
}
:::
:::

A ViewModel often contains **data from several aggregates** – the example above combines
user details with the number of orders and the membership tier. Through the domain model, the same view
would mean loading the user and their orders and calculating the tier, which is slow and breaks the boundaries
of [aggregates](/zakladni-koncepty#aggregates). The read model has this data ready
in denormalized form.

:::callout{type="pattern"}
### PHP: Read repository with direct SQL (Doctrine DBAL) {#read-repository-example-heading}

:::code{language="php" filename="src/UserManagement/Infrastructure/ReadModel/DbalUserProfileReadRepository.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Infrastructure\ReadModel;

use App\UserManagement\Profile\ReadModel\UserProfileReadRepository;
use App\UserManagement\Profile\ViewModel\UserProfileViewModel;
use Doctrine\DBAL\Connection;

final class DbalUserProfileReadRepository implements UserProfileReadRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function findById(string $userId): ?UserProfileViewModel
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.id, u.name_value AS name, u.email, u.created_at,
                    (SELECT COUNT(*) FROM orders o
                      WHERE o.customer_id = u.id) AS total_orders,
                    -- The memberships table belongs to another context. If you do not have it,
                    -- replace the whole COALESCE with `:defaultTier AS membership_tier`
                    -- – the column must stay, the ViewModel requires it
                    -- in its constructor. The example is here for the shape of the query,
                    -- not for a specific schema.
                    COALESCE(
                        (SELECT MAX(m.tier) FROM memberships m
                          WHERE m.user_id = u.id),
                        :defaultTier
                    ) AS membership_tier
               FROM users u
              WHERE u.id = :userId',
            ['userId' => $userId, 'defaultTier' => 'standard'],
        );

        if (!$row) {
            return null;
        }

        return new UserProfileViewModel(
            userId: $row['id'],
            name: $row['name'],
            email: $row['email'],
            registeredAt: new \DateTimeImmutable($row['created_at']),
            totalOrders: (int) $row['total_orders'],
            membershipTier: $row['membership_tier'],
        );
    }
}
:::
:::

:::callout{type="note"}
### How much Doctrine ORM on the read side? {#read-model-poznamka-heading}

Doctrine ORM is built for working with the domain model: it maps entities and handles relations,
lazy loading, the identity map, and the unit of work. A read model needs none of that. Its job is
to **load data and map it onto a ViewModel**, so hydrating managed entities is
overhead with no benefit.

Between hand-written SQL and full entity hydration, though, there is a middle path. There are three variants:

- **Doctrine DBAL** – direct SQL through `Connection`, full control over the query, and no extra
  hydration. It fits denormalized tables and aggregation queries, as in the example above.
- **DQL with a `NEW` expression** – the query stays in terms of mapped entities and field names,
  but the result is hydrated straight into the ViewModel constructor. No entity ends up
  in the identity map. This variant is shown in the chapter
  [Read Models, Projections, and Performance](/vykonnostni-aspekty#read-model-optimalizace).
- **A domain repository returning entities** – unsuitable for the read side: N+1 queries, managed
  objects in memory, and the temptation to call domain methods from a template.
:::

## 12.10 Implementing the command and query buses {#buses}

What remains is getting commands and queries to the right handler. Besides the `#[Target]` attribute from 12.05,
Symfony 8 also supports named autowiring: a constructor parameter named after a bus
from `messenger.yaml` (`$commandBus` for `command.bus`) receives exactly that bus:

:::callout{type="pattern"}
### PHP: Using the command bus in a controller {#buses-example-heading}

:::code{language="php" filename="src/UserManagement/Registration/Controller/RegistrationController.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Controller;

use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Registration\Command\RegisterUser;
use App\UserManagement\Registration\Form\RegistrationFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Form\FormError;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private MessageBusInterface $commandBus
    ) {
    }

    private const TEMPLATE = '@UserManagement/Registration/View/registration.html.twig';

    #[Route('/register', name: 'app_register')]
    public function register(Request $request): Response
    {
        $template = self::TEMPLATE;
        $form = $this->createForm(RegistrationFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $command = new RegisterUser(
                $data['name'],
                $data['email'],
                $data['password']
            );

            try {
                $this->commandBus->dispatch($command);

                $this->addFlash('success', 'Your account has been created. You can now log in.');

                return $this->redirectToRoute('login');
            } catch (HandlerFailedException $e) {
                // getWrappedExceptions() can filter by exception type
                $duplicates = $e->getWrappedExceptions(DuplicateEmailException::class);

                if ($duplicates !== []) {
                    $this->addFlash('error', reset($duplicates)->getMessage());

                    return $this->render($template, ['form' => $form->createView()]);
                }

                throw $e; // do not mask an unknown error
            } catch (ValidationFailedException $e) {
                // The command is validated by middleware on the bus, not by the form,
                // and it runs BEFORE the handler – so the exception does not arrive wrapped
                // in HandlerFailedException and needs its own branch.
                // Watch the namespace: the middleware throws the variant
                // from Messenger, not from Validator.
                foreach ($e->getViolations() as $violation) {
                    $form->get($violation->getPropertyPath())->addError(
                        new FormError($violation->getMessage()),
                    );
                }
            }
        }

        return $this->render($template, ['form' => $form->createView()]);
    }
}
:::
:::

The profile renders a ViewModel, not the aggregate, so the template computes nothing:

:::code{language="twig" filename="src/UserManagement/Profile/View/profile.html.twig"}
{% extends 'base.html.twig' %}

{% block body %}
    <h1>{{ profile.name }}</h1>
    <dl>
        <dt>Email</dt>        <dd>{{ profile.email }}</dd>
        <dt>Registered</dt>   <dd>{{ profile.registeredAt|date('j. n. Y') }}</dd>
        <dt>Orders</dt>       <dd>{{ profile.totalOrders }}</dd>
        <dt>Tier</dt>         <dd>{{ profile.membershipTier }}</dd>
    </dl>
{% endblock %}
:::

The registration template is an ordinary Twig form; `form_row` also renders the errors that
the controller put into the fields from the command validation:

:::code{language="twig" filename="src/UserManagement/Registration/View/registration.html.twig"}
{% extends 'base.html.twig' %}

{% block body %}
    {# Without this block, the user never learns about the email collision: the controller
       reports it as a flash, not as a field error. #}
    {% for message in app.flashes('error') %}
        <p class="error">{{ message }}</p>
    {% endfor %}

    {{ form_start(form) }}
        {# form_errors prints the errors on the form root, typically CSRF. #}
        {{ form_errors(form) }}
        {{ form_row(form.name) }}
        {{ form_row(form.email) }}
        {{ form_row(form.password) }}
        <button type="submit">Register</button>
    {{ form_end(form) }}
{% endblock %}
:::

A vertical slice needs two more things next to the controller. The templates live with the feature, not
in the central `templates/`, so Twig has to know their directory under a name. And the form
is an ordinary `FormType` next to them:

:::code{language="yaml" filename="config/packages/twig.yaml (addition to the recipe)"}
# Only the `paths` key is added to the file from the symfony/twig-bundle recipe.
# The rest (default_path, file_name_pattern…) stays as the recipe created it.
twig:
    paths:
        # Without this line, Twig reports “There are no registered paths
        # for namespace UserManagement” and the template next to the feature is not found.
        '%kernel.project_dir%/src/UserManagement': UserManagement
:::

:::code{language="php" filename="src/UserManagement/Registration/Form/RegistrationFormType.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Registration\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // NotBlank here does not duplicate the command's rule. Without data_class,
        // the form does not take over the command's constraints, and an empty field arrives
        // in the constructor as null – a 500 before validation even runs.
        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'constraints' => [new NotBlank()],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'constraints' => [new NotBlank()],
            ])
            ->add('password', PasswordType::class, [
                'label' => 'Password',
                'constraints' => [new NotBlank()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Without data_class the form returns an array, and that is intended here: the command
        // has promoted readonly properties that PropertyAccess
        // cannot write to (“is a promoted readonly property”). The controller
        // builds the command from the array itself.
        $resolver->setDefaults(['data_class' => null]);
    }
}
:::

:::callout{type="warn"}
### Messenger wraps exceptions {#messenger-bali-vyjimky-heading}

Synchronous Messenger does not propagate an exception from the handler directly; it wraps it in
`HandlerFailedException`. A `catch (DuplicateEmailException $e)` block around `dispatch()`
would therefore never catch anything. The controller catches the wrapper and pulls out only the exceptions
it knows how to respond to. The `getWrappedExceptions()` method takes a class name as its first argument,
and its second argument unwraps nested wrappers as well. All other exceptions pass on unchanged.
A more detailed analysis, including a bus decorator that centralizes the unwrapping, is in the chapter
[Implementation in Symfony 8](/implementace-v-symfony#handler-failed-exception-heading).
:::

:::callout{type="pattern"}
### PHP: Using the query bus in a controller {#query-bus-example-heading}

:::code{language="php" filename="src/UserManagement/Profile/Controller/ProfileController.php"}
<?php

declare(strict_types=1);

namespace App\UserManagement\Profile\Controller;

use App\UserManagement\Profile\Query\GetUserProfile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use App\Identity\Infrastructure\Security\SecurityUser;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ProfileController extends AbstractController
{
    public function __construct(
        private MessageBusInterface $queryBus
    ) {
    }

    #[Route('/profile', name: 'app_profile')]
    public function profile(#[CurrentUser] SecurityUser $user): Response
    {
        // getUserIdentifier() returns the email the user logs in with –
        // not the aggregate's identity. The read model asks for the customerId, so
        // the type hint targets the concrete class. The #[CurrentUser] attribute is
        // required: SecurityUser is a Doctrine entity, so without it the
        // resolver does not run and the argument cannot be built.
        $query = new GetUserProfile($user->customerId()->value);

        $envelope = $this->queryBus->dispatch($query);
        $profile = $envelope->last(HandledStamp::class)->getResult();

        if (!$profile) {
            throw $this->createNotFoundException('User not found');
        }

        return $this->render('@UserManagement/Profile/View/profile.html.twig', [
            'profile' => $profile,
        ]);
    }
}
:::
:::

So both controllers get their bus by the parameter name: `$commandBus` points to
`command.bus`, `$queryBus` to `query.bus`.

:::callout{type="pattern"}
### Safer result retrieval: a custom `QueryBus` {#query-bus-handle-trait-heading}

The expression `$envelope->last(HandledStamp::class)->getResult()` silently assumes that the message
was handled by exactly one handler. When the handler is missing, `last()` returns `null`,
and the controller fails on a method call on `null`. Messenger has `HandleTrait` for this; its
`handle()` method returns the result and also checks how many times the message was handled: zero handlers as well as more than one
end in a `LogicException` with a clear message.

:::code{language="php" filename="src/SharedKernel/Application/Query/QueryBus.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Application\Query;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

final class QueryBus
{
    use HandleTrait;

    public function __construct(
        #[Target('query.bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    public function ask(object $query): mixed
    {
        return $this->handle($query);
    }
}
:::

The controller then injects `QueryBus` and writes `$this->queryBus->ask($query)` without dealing
with stamps. The `#[Target]` attribute addresses the bus regardless of the parameter name, which helps where
the name follows the domain, not the configuration.
:::

## 12.11 Optimizing read models {#read-model-optimalizace}

The read side has a free hand in choosing its structure. The write model keeps normalization for data consistency;
the read model can go the opposite way and denormalize data into exactly the shape the screen
or API endpoint expects.

Before any strategy is chosen, one operational detail decides things: **denormalized tables are not
ORM entities.** Doctrine does not know about them, so `doctrine:schema:update` proposes dropping them,
and `doctrine:schema:validate` reports a schema mismatch. They are created by a migration, and a filter
excludes them from schema comparison:

:::code{language="yaml" filename="config/packages/doctrine.yaml (excerpt: read model)"}
doctrine:
    dbal:
        # Read model tables are managed by migrations, not by the ORM. Every new
        # projection has to be added to the list, otherwise Doctrine
        # proposes dropping it on the next diff.
        schema_filter: '~^(?!order_dashboard|reporting_orders)~'
:::

The block belongs in the same `doctrine.yaml` that already holds `mappings`, `naming_strategy`,
and the custom types from the [chapter on aggregates](/navrh-agregatu#symfony-doctrine); the `url`
from the recipe stays. The book assembles the Doctrine configuration step by step, but in a project it is
one file.

### Read model optimization strategies

:::callout{type="note"}
### Overview of strategies {#read-strategie-heading}

| Strategy | Description | Suitable for | Complexity |
|---|---|---|---|
| Direct SQL (DBAL) | The query handler reads from the same DB through Doctrine DBAL, bypassing the ORM | Most applications at levels 1–2 | Low |
| DQL with a `NEW` expression | A query over mapped entities, hydrated directly into a ViewModel | Read models close to the structure of the write model | Low |
| Denormalized tables | Separate tables with precomputed data, updated through events | Complex dashboard queries, reporting | Medium |
| Materialized views (DB) | Database materialized views refreshed periodically or by a trigger | Aggregation queries over large data | Medium |
| Elasticsearch / Meilisearch | A full-text engine as the read store, filled asynchronously from events | Full-text search, faceted search | High |
| Redis cache | Ready-made data serialized into Redis, invalidated through events | High read load, low latency | Medium |
:::

### Denormalized tables as a read model

The most widespread strategy in practice is a **denormalized table** with data precomputed
for a single screen or endpoint. It is updated through domain events, either synchronously
in the same transaction as the aggregate or asynchronously through a queue. It is created by a migration, not through `schema:update` – Doctrine does not know about it, and without the `schema_filter`
above it would propose dropping it:

:::code{language="php" filename="migrations/Version20260906090000.php"}
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260906090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Read model: order_dashboard';
    }

    public function up(Schema $schema): void
    {
        // DDL for PostgreSQL. The read model is not an entity, so
        // `migrations:diff` does not generate it – this migration is written by hand,
        // and for another platform it is rewritten by hand too: MySQL wants
        // CHAR(36) instead of UUID, DATETIME(6) instead of TIMESTAMP(6), and the upsert
        // in the projector below writes through ON DUPLICATE KEY UPDATE.
        $this->addSql(<<<'SQL'
            CREATE TABLE order_dashboard (
                order_id        UUID          NOT NULL,
                customer_id     UUID          NOT NULL,
                total_amount    INT           NOT NULL,
                status          VARCHAR(32)   NOT NULL,
                shipment_id     UUID          DEFAULT NULL,
                placed_at       TIMESTAMP(0)  NOT NULL,
                -- Microseconds are not cosmetic: the protection against a late event
                -- rests on comparing updated_at, and two events
                -- of one aggregate routinely fall into the same second.
                updated_at      TIMESTAMP(6)  NOT NULL,
                -- ON CONFLICT (order_id) in the projector relies on exactly this key.
                PRIMARY KEY (order_id)
            )
        SQL);

        // The dashboard sorts by date and filters by status.
        $this->addSql('CREATE INDEX idx_dashboard_status_placed
            ON order_dashboard (status, placed_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE order_dashboard');
    }
}
:::

The `status` column carries the screen's vocabulary, not the values of the `OrderStatus` enum. An order
that the aggregate holds in the `Confirmed` state is shown on the dashboard as `placed`. A read model
may have its own labels, because nobody uses it to decide on state transitions.

:::callout{type="pattern"}
### PHP: A projector updating a denormalized table {#denorm-projekce-heading}

:::code{language="php" filename="src/Ordering/Infrastructure/Projection/OrderDashboardProjector.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Projection;

use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Ordering\Domain\Event\OrderShipped;
use App\Ordering\Domain\Event\OrderCancelled;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Projector: listens to domain events and updates the denormalized
 * order_dashboard table, optimized for the “Order overview” screen.
 * OrderShipped and OrderCancelled run on the synchronous event.bus in the same
 * transaction as the aggregate write. OrderPlacedIntegrationEvent arrives
 * asynchronously through the outbox once the routing from chapter 15 is enabled.
 */
// The priority is necessary: on a synchronous bus, listeners run in the order
// of registration, and the Process Manager from the chapter on sagas subscribes to the same event.
// Without precedence, the saga would run to completion before the projection creates the row,
// and its UPDATE would then hit nothing. Nothing fails – the dashboard only freezes
// at “placed”.
#[AsMessageHandler(bus: 'event.bus', priority: 10)]
final class OrderDashboardProjector
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function __invoke(
        OrderPlacedIntegrationEvent|OrderShipped|OrderCancelled $event,
    ): void
    {
        match (true) {
            $event instanceof OrderPlacedIntegrationEvent => $this->onOrderPlaced($event),
            $event instanceof OrderShipped => $this->onOrderShipped($event),
            $event instanceof OrderCancelled => $this->onOrderCancelled($event),
        };
    }

    private function onOrderPlaced(OrderPlacedIntegrationEvent $event): void
    {
        $this->connection->executeStatement(
            'INSERT INTO order_dashboard
                (order_id, customer_id, total_amount, status, placed_at, updated_at)
             VALUES (:orderId, :customerId, :totalAmount, :status, :placedAt, :updatedAt)
             -- ON CONFLICT is PostgreSQL and SQLite; MySQL has
             -- ON DUPLICATE KEY UPDATE … = VALUES(…). Upsert is not portable.
             -- Without the condition, a repeated delivery would return a shipped
             -- order back to “placed”. The row is overwritten only when
             -- the new event is newer than the one already written.
             ON CONFLICT (order_id) DO UPDATE SET
                status = excluded.status, updated_at = excluded.updated_at
             WHERE order_dashboard.updated_at < excluded.updated_at',
            [
                'orderId'      => $event->orderId,
                'customerId'   => $event->customerId,
                'totalAmount'  => $event->totalAmountCents,
                'status'       => 'placed',
                'placedAt'     => $event->occurredAt->format('Y-m-d H:i:s.u'),
                'updatedAt'    => $event->occurredAt->format('Y-m-d H:i:s.u'),
            ],
        );
    }

    private function onOrderShipped(OrderShipped $event): void
    {
        $this->connection->executeStatement(
            'UPDATE order_dashboard
                SET status = :status,
                    shipment_id = :shipmentId,
                    updated_at = :updatedAt
              WHERE order_id = :orderId
                AND updated_at < :updatedAt',
            [
                // The event carries an OrderId; DBAL needs a scalar in the query.
                'orderId'    => $event->orderId->value,
                'status'     => 'shipped',
                'shipmentId' => $event->shipmentId->value,
                'updatedAt'  => $event->occurredAt->format('Y-m-d H:i:s.u'),
            ],
        );
    }

    private function onOrderCancelled(OrderCancelled $event): void
    {
        $this->connection->executeStatement(
            'UPDATE order_dashboard
                SET status = :status, updated_at = :updatedAt
              WHERE order_id = :orderId
                AND updated_at < :updatedAt',
            [
                'orderId'   => $event->orderId->value,
                'status'    => 'cancelled',
                'updatedAt' => $event->occurredAt->format('Y-m-d H:i:s.u'),
            ],
        );
    }
}
:::
:::

:::callout{type="note"}
### Projector idempotence {#idempotence-heading}

With asynchronous processing, the same event can arrive **more than once**
(at-least-once delivery). A projector therefore has to be **idempotent**: processing
the same event again must not lead to incorrect data. An upsert alone is not enough.
`ON CONFLICT … DO UPDATE` is last-write-wins, so a repeated delivery of `OrderPlacedIntegrationEvent`
after `OrderShipped` returns the row to `placed`, and the dashboard starts lying. All three statements
in the example therefore carry an `updated_at` condition, and the write goes through only when the
event is newer than what the row already holds. The time is passed to the query as a string, so the
format matters: `Y-m-d H:i:s` with second precision turns the condition against you. Two events
of the same aggregate routinely fall into one second, and `<` is then false even for a valid transition:
the order ships, but the dashboard silently stays at `placed`. Hence `.u` in the format
and `TIMESTAMP(6)` in the column.

The condition protects only a row that already exists. When `OrderShipped` arrives before
`OrderPlacedIntegrationEvent` (for example, because processing the latter is waiting for a retry), the `UPDATE`
hits nothing, and the later upsert creates the row in the `placed` state. The dashboard stays there.
The defense against reordering is discussed in the callout
[Out-of-order delivery: an UPDATE without a row is silently lost](/event-sourcing#out-of-order-heading).

One caveat: an event that goes through the outbox is serialized by `DateTimeNormalizer`,
which by default writes RFC 3339 **without** fractional seconds. The microseconds get lost
on the way, the row gets `.000000`, and the protection distinguishes seconds at best. If you need it
behind the outbox as well, set the normalizer's `DateTimeNormalizer::FORMAT_KEY` to `'Y-m-d\TH:i:s.uP'`.
Alternative approaches:

- **Position tracking** – the projector stores the position of the last processed
  event (event ID or sequence number) and ignores events with the same or a lower position.
- **Upsert/Merge** – `INSERT ... ON CONFLICT DO UPDATE` (PostgreSQL)
  or `REPLACE INTO` (MySQL). Without a time or version condition, it is last-write-wins (see above);
  with one, it is the approach from the example.

Since Symfony 7.3, the component also has a ready-made tool. `DeduplicateMiddleware` builds on
`symfony/lock`: the message carries a `DeduplicateStamp` with a key, a TTL (300 seconds by default),
and the `onlyDeduplicateInQueue` option. The lock is created on dispatch, so the middleware discards a second dispatch of the same
message while the first is waiting in the queue or being processed. It does not replace database
idempotence, though. The lock does not stop a repeated delivery of a message already received (a retry, a worker crash
before the ACK), and neither does it stop a replay of the whole stream during a projection rebuild.

Projector idempotence and other practical problems are discussed in the chapter
[Event Sourcing – Practical problems with projections](/event-sourcing#prakticke-problemy-projekci).
:::

### Who dispatches the domain events

The projector above assumes that someone delivers the `OrderShipped` or `OrderCancelled` events
to it. In the simplest form, the application layer pulls them from the aggregate after `flush()`
with `releaseEvents()` and sends them to the event bus; the mechanism is described in
the section [Aggregates and domain events: the lifecycle](/zakladni-koncepty#aggregate-root-lifecycle).
A synchronous projection under the `doctrine_transaction` middleware is a fully valid choice.
The projector runs inside the same transaction, and when the commit fails, its write is rolled back too.

The weak spot appears only with asynchronous routing, because sending to a queue is not atomic
with the write. Under the `doctrine_transaction` middleware, the message leaves before the commit.
When the commit fails, the projection receives an event that never happened. Without the middleware, with dispatch
after the commit, the opposite risk appears: a process crash between the commit and the dispatch loses the event. In both
cases the projection silently drifts apart from the write model. For asynchronous projections, the
production solution therefore stores events in an outbox table in the same transaction as the aggregate,
and a separate relay process publishes them to the queue – in detail in the chapter
[Outbox Pattern](/outbox-pattern).

### Rebuilding projections

Projections allow a **complete rebuild of the read model**.
When the structure of a denormalized table changes (a new column, a different data format), the steps are:

1. Create a new version of the projection table.
2. Replay all relevant events through the projector.
3. Switch the read queries to the new table.
4. Delete the old table.

A rebuild works only while the source events are still available
(in an [Event Store](/event-sourcing) or in a message log).
Without Event Sourcing a rebuild is possible, but it needs another data source
(for example, change data capture from the write database).

## 12.12 Eventual consistency in practice {#eventual-consistency}

Eventual consistency is the most common source of uncertainty when adopting CQRS. With asynchronous
propagation of changes from the write side to the read side, there is a **time window** (typically
milliseconds to a few seconds) in which the read model does not yet reflect the latest write. The user
submits a form and gets a success confirmation, but the list on the next page does not show the new record
yet.

This window is a **property of asynchronous propagation**, not a bug.
The diagram captures the data flow from the write, through asynchronous propagation, to the read,
and highlights the window in which eventual consistency shows:

:::diagram{fig="12.12-A" title="Eventual consistency in the CQRS flow" src="images/diagrams/6_cqrs/eventual_consistency.svg"}
:::

The sequence below shows over time when the user gets a 404 even though the command succeeded:

:::diagram{fig="12.12-B" title="The staleness window – when a GET returns 404 after a successful POST" src="images/diagrams/6_cqrs/staleness_window.svg"}
:::

### UI strategies

:::callout{type="pattern"}
### Overview of strategies for dealing with eventual consistency {#ec-strategie-heading}

| Strategy | Principle | Implementation |
|---|---|---|
| Optimistic UI update | The UI shows the new state immediately, without waiting for the read model | The frontend (JavaScript) adds the record to the list locally after a successful POST |
| Post-Redirect-Get with a flash | After the command, a redirect follows and a confirmation message is shown | Standard Symfony flash messages – the user sees the confirmation, and the read model has time to update |
| Polling / Long polling | The frontend queries the read model periodically until it shows the current state | An AJAX request every N milliseconds with a timeout |
| Write-through cache | After a successful write, the command handler synchronously updates the read model / cache as well | Breaks the clean separation, but removes the delay for critical operations |
| Synchronous projections for critical paths | Some projections are updated synchronously (in the same transaction), the rest asynchronously | A hybrid: synchronous projections for immediate consistency, asynchronous ones for reporting |
:::

:::callout{type="pattern"}
### PHP: Post-Redirect-Get after placing an order {#ec-priklad-heading}

:::code{language="php" filename="src/Ordering/Infrastructure/Http/PlaceOrderController.php (the Post-Redirect-Get variant)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Http;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Ordering\Application\Command\PlaceOrder;
use App\Ordering\Domain\ValueObject\OrderId;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;

final class PlaceOrderController extends AbstractController
{
    public function __construct(
        private MessageBusInterface $commandBus,
    ) {}

    #[Route('/orders', name: 'place_order', methods: ['POST'])]
    public function __invoke(Request $request, #[CurrentUser] SecurityUser $user): Response
    {
        // A form-encoded POST carries everything as strings; the aggregate wants an int.
        // Without the cast, Money::__construct() fails on the type. Keys are
        // filled with an empty value on purpose: a missing field should be rejected
        // by the command validator with a clear message, not by a PHP warning.
        $items = array_map(
            // An item does not have to be an array: items[0]=foo passes through ParameterBag
            // as a string, and without this guard it would break the closure on the type.
            static fn (mixed $row): array => is_array($row) ? [
                'productId'        => (string) ($row['productId'] ?? ''),
                'quantity'         => (int) ($row['quantity'] ?? 0),
                'unitPriceInCents' => (int) ($row['unitPriceInCents'] ?? -1),
            ] : ['productId' => '', 'quantity' => 0, 'unitPriceInCents' => -1],
            $request->request->all('items'),
        );

        // An empty order is an input error, not a domain state – the aggregate
        // would not let it through anyway, but a 422 tells the client more than an exception.
        if ($items === []) {
            return new Response('An order must have at least one item.', 422);
        }

        try {
            // PlaceOrderHandler returns an OrderId – this works only on a synchronous
            // bus. For an async transport, the ID has to be created by the caller
            // and arrive in the command (see the Practical Examples chapter).
            $envelope = $this->commandBus->dispatch(new PlaceOrder(
                customerId: $user->customerId()->value,
                items: $items,
            ));
        } catch (ValidationFailedException $e) {
            // The middleware validates BEFORE the handler, so the exception does not arrive
            // wrapped in HandlerFailedException and needs its own branch.
            // Without it, it bubbles up as a 500, even though it is an input error.
            return new Response((string) $e->getViolations(), 422);
        }

        /** @var OrderId $orderId */
        $orderId = $envelope->last(HandledStamp::class)->getResult();

        // Redirect to the order detail – the read model may still
        // be updating, but the user sees the confirmation.
        $this->addFlash('success', 'The order was placed successfully.');

        return $this->redirectToRoute('order_detail', ['id' => $orderId->value]);
    }
}
:::
:::

### Read-your-writes at the HTTP level {#read-your-writes-http}

The strategies in the table deal with what the user sees in the browser. API clients need
a harder guarantee: “read what you just wrote” (read-your-writes). It is achieved by
passing the write position: the response to the command carries the aggregate version number or the offset
the projection has to reach, and the client sends the value with the next query,
typically in a header.

The read endpoint compares the projection's current position with the requested one. When the projection
lags behind, it waits briefly (tens to hundreds of milliseconds) and repeats the comparison.
After the limit expires, it returns a retry signal to the client – `202 Accepted`
with a `Retry-After` header – and the client loads the data again after the stated pause.
Status code 304 does not fit here: it means “your cache is valid,” not “the data is not there yet.”

:::callout{type="pattern"}
### Sketch: passing the write position through HTTP headers {#ryw-http-heading}

:::code{language="php" filename="snippet.php"}
<?php
// POST /orders - the response carries the write version
return new JsonResponse(['orderId' => $orderId], 201, ['X-Write-Version' => '17']);

// GET /orders/{id} with the header X-Expected-Version: 17
if ($projectionVersion < $expectedVersion) {
    // The projection has not caught up yet - the client repeats the GET after the stated pause.
    return new Response(status: 202, headers: ['Retry-After' => '1']);
}
:::
:::

The pattern pays off only on paths where the client reads the same data right after the write.
Applied across the board, it would burden the read side with waiting that most queries do not need.

:::callout{type="warn"}
### When eventual consistency is NOT acceptable {#ec-warning-heading}

In some scenarios even a short-lived inconsistency is unacceptable:

- **Financial balances** – The user must not see an outdated account balance
  and perform an operation based on stale data.
- **Uniqueness constraints** – A duplicate email check during registration must
  hold at the moment of the write, not “once the read model updates.”
- **Limits and quotas** – When a user must not exceed 10 orders a day,
  the check has to be exact at the moment of the command.

In these scenarios, consistency is ensured by the **write side** (the command handler through the domain model
and database constraints), not by the read model. The read model's eventual consistency concerns only
the *display* of data, not *domain decisions*.
:::

## 12.13 Asynchronous processing {#async}

Asynchronous processing follows naturally from a separate command side.
In Symfony 8 it is configured through Messenger transports. A message routed to an asynchronous
transport is serialized on dispatch and placed in a queue, from which a worker later
picks it up and passes it to the handler.

:::callout{type="pattern"}
### Configuring asynchronous processing in Symfony 8 {#async-example-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt – extends the configuration from 12.05)"}
# An addition to the configuration from 12.05, not a replacement: transport names
# and queue_name stay the same; only retry and a second queue are added.
# Pasting it in place of the original block means losing default_bus,
# event.bus with allow_no_handlers, and the whole routing.
framework:
    messenger:
        transports:
            async_events:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options:
                    queue_name: events
                retry_strategy:
                    max_retries: 3
                    delay: 1000
                    multiplier: 2
                    max_delay: 60000
                    # Random spread of the delay, so the retries do not all hit at once
                    jitter: 0.2

            async_priority_high:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                options:
                    queue_name: high_priority

        # Message routing - maps specific classes or interfaces to a transport
        # CAUTION: Messenger checks the classes when compiling the container. A nonexistent
        # name breaks every console command with “Invalid Messenger routing
        # configuration: class or interface … not found”. Keep only the messages
        # that your project actually has.
        routing:
            # High priority - read model updates for critical screens.
            # Caution: the relay from the Outbox chapter forces its transport
            # through TransportNamesStamp, which overrides routing. The priority
            # queue therefore has to be set on the relay's side.
            #
            # The line is commented out on purpose. A priority queue belongs to
            # an event that competes with the others for it – in a project built from
            # the book there is no such event. OrderPlacedIntegrationEvent cannot be it:
            # the saga configuration routes it to async_events, and one class on
            # two transports means a duplicate key in one mapping,
            # where the second silently overrides the first.
            # App\Notification\Application\Event\InvoiceIssued: async_priority_high
:::
:::

The configuration gives the `async_events` transport a retry strategy: three retries with exponential
backoff. The `jitter` key adds a random spread to the computed delay and distributes retries
over time; without it, all messages come back at once after an outage. The whole strategy can be replaced with your own
implementation of `RetryStrategyInterface` through the `service` key. For critical events, a separate
`async_priority_high` transport with its own queue is added – its worker can run
with a higher priority or on a separate server.

Reliable handoff of domain events to the queue, atomic with the aggregate write,
is provided by the [Outbox Pattern](/outbox-pattern).

A message can also carry its transport itself: the `#[AsMessage(transport: 'async_events')]` attribute on a command
or event class replaces the corresponding line in the `routing:` section. It is a matter of habit:
YAML keeps routing in one place, the attribute keeps it with the message.

:::callout{type="pattern"}
### Running Messenger workers {#worker-heading}

:::code{language="bash" filename="snippet.sh"}
# Consuming from all three queues – the order sets precedence, high_priority first
$ php bin/console messenger:consume async_priority_high async_events async_commands

# In production: Supervisor or systemd for automatic restarts
# /etc/supervisor/conf.d/messenger-worker.conf
[program:messenger-consume]
command=php /var/www/app/bin/console messenger:consume async_priority_high async_events async_commands --time-limit=3600 --memory-limit=128M
numprocs=2
autostart=true
autorestart=true
startsecs=0
redirect_stderr=true
stdout_logfile=/var/log/messenger-worker.log
:::
:::

:::callout{type="note"}
### Running workers in production {#worker-produkce-heading}

Messenger workers are long-running processes. Running them in production therefore needs:

- **Automatic restart** – A worker can crash (a memory leak, an unexpected exception),
  and Supervisor or systemd starts it again.
- **Time limit and memory limit** – `--time-limit=3600` stops the worker
  after an hour, `--memory-limit=128M` once the memory limit is reached. Supervisor then
  restarts the worker with a clean state.
- **Failure limit** – `--failure-limit=5` stops the worker after the fifth message that fails
  to process. For projections, this keeps a broken deployment from pushing
  the whole queue into the dead letter queue before anyone notices. Other useful
  switches in operation are `--queues` (consuming one queue of a transport), `--all`
  (consuming from all configured transports), and `--keepalive` for transports
  with their own timeout.
- **Graceful shutdown** – During a deployment, send the workers the
  `SIGTERM` signal. A worker finishes the message in progress and only then exits.
  The `messenger:stop-workers` command achieves this through a flag stored in the cache.
:::

## 12.14 Error handling and the dead letter queue {#error-handling}

In an asynchronous environment, errors are handled differently than in a synchronous one.
With a synchronous dispatch, the exception bubbles straight up to the controller, and the user sees an error
message. With an asynchronous one, the message waits in a queue; when the handler fails, the user
does not know, and the message has to be processed again.

### Retry strategy

Messenger can retry failed messages automatically. The
`retry_strategy` configuration on the transport determines how many times and with what delay
the handler is called again (values from the configuration in 12.13):

- `max_retries: 3` – The maximum number of retries.
- `delay: 1000` – The delay of the first retry (in ms).
- `multiplier: 2` – Exponential backoff: 1s → 2s → 4s.
- `max_delay: 60000` – The maximum delay (60 seconds).
- `jitter: 0.2` – Random spread of the delay, a value from 0 to 1 (default 0.1).

### Failed transport (dead letter queue)

When all attempts fail, Messenger moves the message to the **failed transport**
(the dead letter queue). There it waits for manual intervention: a developer examines it, fixes the cause
of the error, and sends it again.

The `failure_transport` key works globally as well as on an individual transport. Projections can therefore
have their own dead letter queue, separate from emails and reports, which makes both monitoring and bulk replay
after a projector fix easier.

:::callout{type="pattern"}
### Failed transport configuration and diagnostic commands {#failed-transport-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt)"}
# An excerpt, not the whole file: the keys are merged into the configuration from 12.05.
framework:
    messenger:
        failure_transport: failed

        transports:
            failed:
                dsn: 'doctrine://default?queue_name=failed'
:::

:::code{language="bash" filename="snippet.sh"}
# Show failed messages
$ php bin/console messenger:failed:show

# Detail of a specific failed message (including the exception)
$ php bin/console messenger:failed:show 42

# Reprocess a failed message
$ php bin/console messenger:failed:retry 42

# Retry all failed messages
$ php bin/console messenger:failed:retry

# Permanently remove a failed message (after analysis)
$ php bin/console messenger:failed:remove 42
:::
:::

:::callout{type="warn"}
### Monitoring failed messages {#failed-monitoring-heading}

A dead letter queue is not a dumping ground but a list of messages that **require attention**.
In production, the number of messages on the failed transport is therefore monitored and watched by alerting,
for example through Prometheus metrics or a cron job that checks
`messenger:stats failed --format=json`. Of the messenger commands, only `messenger:stats` has the `--format` option;
`messenger:failed:show` does not know it. Unhandled failing
messages can mean that the read model is drifting apart from the write model, that events are being lost,
or that notifications are not being delivered.
:::

## 12.15 Middleware in CQRS {#middleware}

Middleware in Symfony Messenger forms a chain around the handler and intercepts the message
before and after processing. This is how validation, logging,
transactions, or authorization enter the dispatch cycle without the handler changing.

You already know the built-in `validation` and `doctrine_transaction` middleware from the configuration in 12.05.
For other needs, you can write your own:

:::callout{type="pattern"}
### PHP: Logging middleware for the command bus {#middleware-priklad-heading}

:::code{language="php" filename="src/Infrastructure/Messenger/Middleware/CommandLoggingMiddleware.php"}
<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger\Middleware;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final class CommandLoggingMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $message = $envelope->getMessage();
        $commandName = (new \ReflectionClass($message))->getShortName();

        $this->logger->info('Dispatching command: {command}', [
            'command' => $commandName,
            // Caution: in production, filter sensitive fields (passwords, tokens)
            // with a custom serializer or an allowlist of properties
            'payload' => get_object_vars($message),
        ]);

        $startTime = microtime(true);

        try {
            $envelope = $stack->next()->handle($envelope, $stack);

            $this->logger->info('Command handled: {command} ({duration}ms)', [
                'command'  => $commandName,
                'duration' => round((microtime(true) - $startTime) * 1000, 2),
            ]);

            return $envelope;
        } catch (\Throwable $e) {
            $this->logger->error('Command failed: {command} - {error}', [
                'command'  => $commandName,
                'error'    => $e->getMessage(),
                'duration' => round((microtime(true) - $startTime) * 1000, 2),
            ]);

            throw $e;
        }
    }
}
:::
:::

:::callout{type="pattern"}
### Registering custom middleware {#middleware-registrace-heading}

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt)"}
# Replaces only the middleware list of command.bus in the configuration from 12.05.
# Pasting the whole block in its place means losing the transports and routing.
framework:
    messenger:
        buses:
            command.bus:
                middleware:
                    - App\Infrastructure\Messenger\Middleware\CommandLoggingMiddleware
                    - validation
                    - doctrine_transaction
:::
:::

The order of middleware matters. Logging goes first, so it also captures validation errors.
Validation follows, rejecting an invalid command before a transaction starts,
and finally `doctrine_transaction` wraps the handler in a database transaction.

## 12.16 Testing CQRS {#testovani-cqrs}

Command handlers, query handlers, and projectors are isolated components with clearly
defined inputs and outputs, so they test well. The strategy differs by component.

### Testing command handlers

A command handler is often tested as a unit test with an in-memory fake repository
([Testing DDD](/testovani-ddd#test-doubles)). `RegisterUserHandler` is an exception:
email uniqueness is enforced by a database index, not by a condition in code. Neither a fake nor a mock
repository has an index, so the test would pass even over a handler that lets duplicates
through. That is why it runs against a real database:

:::callout{type="pattern"}
### PHP: Command handler test {#test-command-handler-heading}

:::code{language="php" filename="tests/UserManagement/Registration/Command/RegisterUserHandlerTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Registration\Command;

use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Domain\Repository\UserRepository;
use App\UserManagement\Registration\Command\RegisterUser;
use App\UserManagement\Registration\Command\RegisterUserHandler;
use App\UserManagement\Domain\ValueObject\Email;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RegisterUserHandlerTest extends KernelTestCase
{
    private RegisterUserHandler $handler;
    private UserRepository $users;

    protected function setUp(): void
    {
        $container = self::getContainer();
        $this->users = $container->get(UserRepository::class);

        // The handler comes from the container, it is not built by hand. Manual construction
        // drifts apart with every new dependency – most recently the event bus,
        // without which the login record would not be created.
        $this->handler = $container->get(RegisterUserHandler::class);

        // Registration writes into two tables, so both are cleaned up.
        // Otherwise the second test run fails on the unique index in app_user.
        $connection = $container->get(EntityManagerInterface::class)->getConnection();
        $connection->executeStatement('DELETE FROM app_user');
        $connection->executeStatement('DELETE FROM users');
    }

    public function testRegistersNewUser(): void
    {
        ($this->handler)(new RegisterUser(
            name: 'Jan Novák',
            email: 'jan@example.com',
            password: 'securepassword123',
        ));

        $user = $this->users->findByEmail(Email::fromUserInput('jan@example.com'));

        self::assertNotNull($user);
        self::assertSame('Jan Novák', $user->name()->value);
    }

    public function testRejectsDuplicateEmail(): void
    {
        ($this->handler)(new RegisterUser(
            name: 'Jan Novák',
            email: 'jan@example.com',
            password: 'securepassword123',
        ));

        $this->expectException(DuplicateEmailException::class);

        // Email::fromUserInput() normalizes the letter case, so the collision
        // is caught by the unique index, not by string comparison. Spaces around the address
        // do not belong here: through the bus, #[Assert\Email] would reject them first,
        // and the test would document behavior the application does not have.
        ($this->handler)(new RegisterUser(
            name: 'Jan Jiný',
            email: 'JAN@example.com',
            password: 'jineheslo456',
        ));
    }
}
:::
:::

### Testing query handlers

For a query handler, the test checks the mapping of data from the read repository onto the ViewModel.
An integration test with a real database also exercises the SQL queries themselves:

:::callout{type="pattern"}
### PHP: Query handler test {#test-query-handler-heading}

:::code{language="php" filename="tests/UserManagement/Profile/Query/GetUserProfileHandlerTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Profile\Query;

use App\UserManagement\Profile\Query\GetUserProfile;
use App\UserManagement\Profile\Query\GetUserProfileHandler;
use App\UserManagement\Profile\ReadModel\UserProfileReadRepository;
use App\UserManagement\Profile\ViewModel\UserProfileViewModel;
use PHPUnit\Framework\TestCase;

final class GetUserProfileHandlerTest extends TestCase
{
    public function testReturnsProfileForExistingUser(): void
    {
        $expectedProfile = new UserProfileViewModel(
            userId: '550e8400-e29b-41d4-a716-446655440000',
            name: 'Jan Novák',
            email: 'jan@example.com',
            registeredAt: new \DateTimeImmutable('2025-01-15'),
            totalOrders: 5,
            membershipTier: 'gold',
        );

        $readRepository = $this->createMock(UserProfileReadRepository::class);
        // with() without expects() is deprecated since PHPUnit 12 and goes away in 14.
        $readRepository->expects($this->once())
            ->method('findById')
            ->with('550e8400-e29b-41d4-a716-446655440000')
            ->willReturn($expectedProfile);

        $handler = new GetUserProfileHandler($readRepository);

        $result = $handler(new GetUserProfile('550e8400-e29b-41d4-a716-446655440000'));

        $this->assertSame($expectedProfile, $result);
    }

    public function testReturnsNullForNonExistingUser(): void
    {
        // Without expectations this is a stub, not a mock. On PHPUnit 13, createMock() would
        // report “No expectations were configured for the mock object”.
        $readRepository = $this->createStub(UserProfileReadRepository::class);
        $readRepository->method('findById')->willReturn(null);

        $handler = new GetUserProfileHandler($readRepository);

        $result = $handler(new GetUserProfile('non-existing-id'));

        $this->assertNull($result);
    }
}
:::
:::

### Testing projectors

Projectors are best tested as integration tests with a real database. The test checks
that after a sequence of events has been processed, the read model contains the expected data:

:::callout{type="pattern"}
### PHP: Projector integration test {#test-projektor-heading}

:::code{language="php" filename="tests/Ordering/Infrastructure/Projection/OrderDashboardProjectorTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Infrastructure\Projection;

use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use App\Ordering\Domain\Event\OrderShipped;
use App\Ordering\Infrastructure\Projection\OrderDashboardProjector;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Shipping\Domain\ValueObject\ShipmentId;
use App\Ordering\Domain\ValueObject\OrderId;
use Symfony\Component\Uid\Uuid;

final class OrderDashboardProjectorTest extends KernelTestCase
{
    // OrderId does not accept a value of an invalid shape, hence real UUIDs.
    private const ORDER_ID       = '01a07424-28ff-7c31-9d40-6f2a1c8e5b05';
    private const OTHER_ORDER_ID = '01a07424-28ff-7c31-9d40-6f2a1c8e5b06';
    private const CUSTOMER_ID    = '01a07424-28ff-7c31-9d40-6f2a1c8e5b07';

    private Connection $connection;
    private OrderDashboardProjector $projector;

    protected function setUp(): void
    {
        $this->connection = self::getContainer()->get(Connection::class);
        $this->projector = new OrderDashboardProjector($this->connection);

        // Clean the test table
        $this->connection->executeStatement('DELETE FROM order_dashboard');
    }

    public function testProjectsOrderLifecycle(): void
    {
        $shipmentId = ShipmentId::generate();

        // Given: the order was placed
        ($this->projector)(new OrderPlacedIntegrationEvent(
            eventId: Uuid::v7(),
            orderId: self::ORDER_ID,
            customerId: self::CUSTOMER_ID,
            items: [],
            totalAmountCents: 1500,
            occurredAt: new \DateTimeImmutable('2026-03-01 10:00:00'),
        ));

        // When: the order was shipped
        ($this->projector)(new OrderShipped(
            orderId: OrderId::fromString(self::ORDER_ID),
            shipmentId: $shipmentId,
            occurredAt: new \DateTimeImmutable('2026-03-02 08:30:00'),
        ));

        // Then: the read model contains the current state
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM order_dashboard WHERE order_id = :id',
            ['id' => self::ORDER_ID],
        );

        $this->assertSame('shipped', $row['status']);
        $this->assertSame($shipmentId->value, $row['shipment_id']);
        $this->assertSame(1500, (int) $row['total_amount']);
    }

    public function testIdempotentProjection(): void
    {
        $event = new OrderPlacedIntegrationEvent(
            eventId: Uuid::v7(),
            orderId: self::OTHER_ORDER_ID,
            customerId: self::CUSTOMER_ID,
            items: [],
            totalAmountCents: 800,
            occurredAt: new \DateTimeImmutable('2026-03-01 12:00:00'),
        );

        // Process the same event twice (at-least-once delivery)
        ($this->projector)($event);
        ($this->projector)($event);

        // The read model contains the record only once
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM order_dashboard WHERE order_id = :id',
            ['id' => self::OTHER_ORDER_ID],
        );

        $this->assertSame(1, (int) $count);
    }

    public function testLateRedeliveryDoesNotRollBackStatus(): void
    {
        $placed = new OrderPlacedIntegrationEvent(
            eventId: Uuid::v7(),
            orderId: self::ORDER_ID,
            customerId: self::CUSTOMER_ID,
            items: [],
            totalAmountCents: 1500,
            occurredAt: new \DateTimeImmutable('2026-03-01 10:00:00'),
        );

        ($this->projector)($placed);
        ($this->projector)(new OrderShipped(
            orderId: OrderId::fromString(self::ORDER_ID),
            shipmentId: ShipmentId::generate(),
            occurredAt: new \DateTimeImmutable('2026-03-02 08:30:00'),
        ));

        // This is the case the upsert's updated_at condition exists for:
        // an old event arrives again after a newer one. Without it, the dashboard would claim
        // that a shipped order is merely placed again.
        ($this->projector)($placed);

        $status = $this->connection->fetchOne(
            'SELECT status FROM order_dashboard WHERE order_id = :id',
            ['id' => self::ORDER_ID],
        );

        $this->assertSame('shipped', $status);
    }
}
:::
:::

Testing aggregates, value objects, and domain services is covered in the chapter
[Testing DDD](/testovani-ddd).

## 12.17 Sagas and the Process Manager {#saga}

CQRS across several [Bounded Contexts](/zakladni-koncepty#bounded-contexts) sooner or later
needs to coordinate long-running processes across contexts.
A **saga** listens to domain events and sends commands based on them. In this way it connects the command
side and the event side of CQRS into coherent domain processes. In its orchestrated form it is driven by
a **Process Manager**, a component with its own state that decides on the next step.

Sagas, including their implementation in Symfony Messenger, compensation strategies, and testing,
are covered in the chapter [Sagas and Process Managers](/sagy-a-process-managery).

:::faq{}
- question: What is CQRS?
  answer: 'CQRS (Command Query Responsibility Segregation) is an architectural pattern that splits the model of a system or Bounded Context into two separate models: a write model for state changes and a read model for queries. The write model focuses on domain logic and validating invariants; the read model serves fast presentation of data to the user. Each model can be optimized and scaled independently. Greg Young described it; its roots go back to the older CQS rule of Bertrand Meyer, but Young himself calls the formulation “CQRS is an extension of CQS” inaccurate and speaks of a pattern in its own right. See the <a href="#what-is-cqrs">introductory section</a>.'
- question: What is the difference between CQS and CQRS?
  answer: 'CQS (Command Query Separation) is a design rule at the method level: every method should either change state or return a value, not both. CQRS (Command Query Responsibility Segregation) moves the same idea from the method to the model: instead of one domain model, there are two separate ones, each with its own classes and optimization profile, and optionally its own store. So CQS is a principle inside a class, while CQRS is a decision about the shape of the model inside a system. More in the <a href="#cqs-vs-cqrs">CQS vs. CQRS – where is the line? section</a>.'
- question: When is CQRS worth adopting?
  answer: 'CQRS pays off in applications where the requirements for writing and reading differ markedly – for example, a domain-rich write model with many invariants against heavily dominant queries that need denormalized data. It also helps where reading has an independent scaling profile (replicas, caches, full-text search) or where a separate audit of changes matters. For simple CRUD operations, it increases the number of classes without a matching benefit. A detailed analysis is in <a href="#benefits">Benefits of CQRS</a> and <a href="#challenges">Challenges and limitations of CQRS</a>.'
- question: Do I have to use Event Sourcing when I use CQRS?
  answer: 'No. CQRS and Event Sourcing are independent patterns that are often combined, but each can be introduced on its own. CQRS can be fully implemented with classic Doctrine ORM persistence on the write side and denormalized SQL tables on the read side. Conversely, Event Sourcing can be introduced without CQRS – although combining the two is common in practice, because they benefit each other. The relationship between the two patterns is discussed in the <a href="#what-is-cqrs">What is CQRS? section</a>.'
- question: Does CQRS need a queue or a second database?
  answer: 'No. A message bus, an asynchronous transport, and a separate store are choices, not part of the pattern. Greg Young describes the read side as a thin layer over the same database that projects rows straight into DTOs; the Azure Architecture Center states that messaging is not a prerequisite for CQRS. Most applications therefore do fine with the simplest form: separate command and query handlers over one database. See <a href="#cqrs-myty-heading">Three myths about CQRS</a>.'
- question: How is CQRS implemented in Symfony?
  answer: 'The basic building block is the Symfony Messenger component, which works as a bus for commands and queries. For CQRS, two to three separate buses are usually defined (<code>command.bus</code>, <code>query.bus</code>, and <code>event.bus</code> for domain events), each with its own set of handler classes and middleware. The Symfony documentation recommends adding another bus only when it needs a different middleware stack. Commands change state and return no data, at most the identifier of a new record; queries return ViewModels (read models) and do not change state. Asynchronous processing is turned on through a transport and takes long operations out of the request-response cycle. More in the <a href="#symfony-messenger">Symfony Messenger as the foundation of CQRS section</a>.'
:::
