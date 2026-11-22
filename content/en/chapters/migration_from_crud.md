---
route: migration_from_crud
path: /en/migration-from-crud
title: Migrating from CRUD to DDD
page_title: "Migrating from a CRUD Architecture to DDD in Symfony | DDD Symfony"
meta_description: "A gradual migration from CRUD to DDD in Symfony 8: the Strangler Fig Pattern, extracting the domain layer, introducing repositories, and CQRS without a big revolution."
meta_keywords: "CRUD to DDD migration, Strangler Fig Pattern, refactoring to DDD, extracting the domain layer, value objects, DDD repositories, CQRS migration, characterization tests, Symfony DDD migration"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Migrating from CRUD
schema_type: TechArticle
schema_headline: "Migrating from a CRUD Architecture to DDD in Symfony"
chapter_number: "18"
category: Practice
deck: "Moving a CRUD application to DDD in Symfony without rewriting it from scratch: the Strangler Fig Pattern, pulling out the domain layer, introducing repositories, and adopting CQRS step by step. With examples in PHP."
reading_time: 34
difficulty: 3
github_examples: Chapter09_Migration
---

## 18.01 When and why to migrate from CRUD to DDD {#kdy-migrovat}

A CRUD architecture (Create, Read, Update, Delete) is the default choice for most applications, and it holds up for a long time.
For managing data without complex logic, such as contacts, product catalogs, or administration screens,
the DDD layers would only be extra weight. The trouble starts when the application grows more complex and domain
logic begins to settle in the wrong places.

:::callout{type="note"}
### Signs that a CRUD architecture is no longer enough {#priznaky-heading}

- **God Services** – Classes like `UserService` or `OrderService` run to hundreds of lines and concentrate all the domain logic. Every new feature lands in the same class, and the risk of regressions grows.
- **Fat Controllers** – Controllers have stopped being a thin HTTP layer and implement domain rules themselves: validation, calculations, state transitions. A controller should delegate to the domain model, not stand in for it.
- **Domain logic in repositories** – Doctrine repositories contain complex conditions that express domain rules (e.g., “orders that can be canceled”). Such logic belongs in the domain model, not in the database layer.
- **Overlapping responsibilities** – It is unclear whether a given rule belongs in the controller, the service, or the repository. The team has no shared understanding of where to look for what.
- **Poor testability** – Domain logic is fused with the HTTP layer or the database. A unit test of a domain rule requires extensive mocking.
- Developers and domain experts use different vocabularies: a **communication gap**. The code does not reflect the domain language; terms like “account activation” or “order cancellation” are not visible in class and method names.
:::

### When DDD adds value and when CRUD is enough

The decision to migrate rests on an analysis of domain complexity, not on trends.
In *Patterns of Enterprise Application Architecture*, Martin Fowler describes
Transaction Script as the natural choice for applications with little logic. As the rules
grow more complex, he argues, such code gets harder and harder to maintain, and Domain Model gains the advantage
[[1]](https://www.informit.com/articles/article.aspx?p=1398617).

:::callout{type="note"}
### When DDD adds value {#kdy-ddd-heading}

- The domain contains complex rules that change often.
- Entities go through state transitions (an order: created → confirmed → shipped → delivered).
- The team talks to domain experts and needs a shared language.
- The application evolves over the long term and has to stay maintainable for years.
- There are several Bounded Contexts with different views of the same entities.

### When to stay with CRUD

- The application remains CRUD over database tables with no domain logic.
- The domain rules are trivial and stable.
- The team is small and has no time for a migration.
- The application is short-lived or will be completely rewritten in the near future.
:::

### The economics of migration: what it costs and when it pays back

Depending on the size of the codebase, a migration from CRUD to DDD takes months to years, and on its own
it delivers nothing to the customer. The benefit arrives once the team starts adding features with a lower risk of regressions.

An incremental migration of a mid-sized CRUD application (50–100 tables, 3–5 years of development) usually takes
12 to 24 months. That figure is an order-of-magnitude estimate from experience, not a measurement. It assumes
that the migration runs alongside the development of new features and has no full-time team of its own.
The timeline stretches with poor testability of the existing code, weak domain knowledge in the team,
and domain experts who are not available.

The decision criterion is not technical. The investment pays back only when the benefit over the
remaining lifetime of the system exceeds the cost of the migration with a margin to spare. The cost model, as well as the situations in which
the investment never pays back, is covered in the section
[Migration cost paradox](/kdy-nepouzivat-ddd#migration-paradox-heading).
Management accepts a migration more readily as ongoing work alongside new features than as an isolated
refactoring project.

### When not to start a migration and when a rewrite is cheaper {#kdy-nezacinat}

Three situations argue against migrating at all:

- The system has less lifetime left than the migration itself would take. An application that is due to be shut down in two years
  will not pay back the investment.
- The domain is being discontinued or replaced by a purchased solution. Modeling rules that will disappear within a year
  is wasted work.
- Nobody within the team's reach understands the domain. Without a domain expert, the result is a renamed
  CRUD, not a domain model. This trap is described in the chapter
  [When Not to Use DDD](/kdy-nepouzivat-ddd#pseudo-ddd-cargo-cult-heading).

A rewrite from scratch, on the other hand, comes out cheaper where the system is smaller than
the cost of introducing seams and characterization tests, or where there are no production users
and data yet. Martin Fowler has a name for this, Sacrificial Architecture
[[6]](https://martinfowler.com/bliki/SacrificialArchitecture.html): an architecture designed
with the expectation that it will be thrown away in a few years is a reasonable choice. It comes with a condition, though: the decision to throw it away
belongs to the team that wrote the system, not to a new team that arrives from outside and wants to
rewrite the old code because it does not like it.

## 18.02 Strangler Fig Pattern – gradual replacement {#strangler-fig}

The Strangler Fig Pattern was named by Martin Fowler
[[2]](https://martinfowler.com/bliki/StranglerFigApplication.html).
The pattern replaces an old system piece by piece, without a “big bang” rewrite. The name comes
from the tropical fig that grows around a host tree and gradually strangles it.

The original article came out on June 29, 2004, under the title *Strangler Application*. On April 29, 2019,
Fowler renamed the pattern *Strangler Fig Application*: the shortened “strangler” had come loose from
the botanical metaphor and started to sound violent. The older name persists to this day in articles and in the names of
libraries.

:::diagram{fig="18.2-A" title="Strangler Fig: four phases of a CRUD → DDD migration" src="images/diagrams/19_migration_from_crud/strangler_fig.svg"}
:::

:::callout{type="note"}
### How it works {#strangler-princip-heading}

1. **New functionality** is always built in the DDD style: new Bounded Contexts, domain objects, repositories.
2. **Old functionality** stays in CRUD form and is replaced gradually during refactoring or when existing features are modified.
3. **Coexistence** – both parts of the system run in parallel, connected by an Anti-Corruption Layer. A shared database is only a transitional state until the new context has its own data (see [Data migration with Strangler Fig](#datova-migrace-strangler-heading)).
4. **Gradual elimination** – with every iteration the CRUD part shrinks and the DDD part grows, until the old code is gone.
:::

:::callout{type="pattern"}
### Example: CRUD and DDD coexisting in the project structure {#strangler-struktura-heading}

:::code{language="bash" filename="snippet.sh"}
src/
├── Controller/                    # Old CRUD layer (gradually shrinking)
│   ├── UserController.php         # Original CRUD controller
│   └── OrderController.php        # Original CRUD controller
│
├── Service/                       # Old service layer (God Services)
│   ├── UserService.php            # To be replaced by the DDD layer
│   └── OrderService.php           # To be replaced by the DDD layer
│
├── Entity/                        # Doctrine entities (shared or duplicated)
│   ├── User.php
│   └── Order.php
│
└── UserManagement/                # New DDD layer (gradually growing)
    ├── Domain/
    │   ├── Model/
    │   │   ├── User.php           # Domain entity (not a Doctrine entity)
    │   │   └── Email.php          # Value Object
    │   ├── Repository/
    │   │   └── UserRepository.php # Domain interface
    │   └── Event/
    │       └── UserRegistered.php # Domain Event
    ├── Registration/              # Feature: user registration
    │   └── Command/
    │       ├── RegisterUser.php
    │       └── RegisterUserHandler.php
    ├── Profile/                   # Feature: user profile
    │   └── Query/
    │       ├── GetUserProfile.php
    │       └── GetUserProfileHandler.php
    └── Infrastructure/
        └── Repository/
            └── DoctrineUserRepository.php  # Repository implementation
:::
:::

### Advantages over a big bang rewrite

Rewriting a whole system at once (a “big bang rewrite”) is among the biggest risks
in software development. In his article “Things You Should Never Do”
[[3]](https://www.joelonsoftware.com/2000/04/06/things-you-should-never-do-part-i/),
Joel Spolsky describes how companies lost their competitive edge by completely rewriting working systems.
With the Strangler Fig Pattern, by contrast:

- The customer keeps getting new features during the migration.
- The risk goes down: the system is never completely “broken.”
- Rolling back is possible: if the new implementation fails, the old one keeps working.
- The team learns DDD gradually, on real production code.
- Refactoring can stop at any time, and the system stays in a consistent, working state.

### What the pattern does not solve

The original article was a short reflection on a metaphor. In 2024, Fowler rewrote it and adopted
four activities from Ian Cartwright, Rob Horn, and James Lewis: understand the desired outcomes,
break the problem into smaller parts, deliver them incrementally, and change the organization. According to
Fowler, the order does not imply a sequence. Changing the organization runs through all the other activities:
without it, the new system ends up as brittle as the one it replaced, only on newer technology
[[2]](https://martinfowler.com/bliki/StranglerFigApplication.html).

The pattern does not remove complexity; it spreads it out over time. The price is a transitional
architecture: a routing layer, double writes, translation adapters. Ian Cartwright,
Rob Horn, and James Lewis have a name of their own for it: Transitional Architecture
[[7]](https://martinfowler.com/articles/patterns-legacy-displacement/transitional-architecture.html).
They add a warning: part of the work will be thrown away in the end. Whoever does not throw the transitional layer away
inherits it as a permanent part of the system.

### Data migration with Strangler Fig {#datova-migrace-strangler-heading}

Code can be replaced piece by piece, data cannot – at any given moment, a table has one shape.
Strangler Fig therefore needs a plan for moving data into the new model without downtime
and with a way back. A proven procedure has four phases.

**1. Dual-write with comparison.** The application starts writing to both the old and the new model at once.
The old write stays primary; the new one runs in addition, and its failure is isolated (e.g., with a savepoint) so it does not roll back the whole transaction.
An asynchronous job compares the two sources and logs the differences. Every difference found means a bug
in the mapping, and it has to be fixed before the switchover.

A note on the term. “Dual-write” here means writing to two data models in a single database
transaction, that is, an operation that either completes entirely or not at all. The chapter
[Outbox Pattern](/outbox-pattern) uses the same term for writing to a database and to a broker
without a shared transaction – that is, for the problem the outbox solves.

Dual-write from the application assumes that you can intervene in the write path of the old system.
That does not hold for code nobody understands, or for writes that bypass the ORM. The substitute is
Event Interception [[8]](https://martinfowler.com/bliki/EventInterception.html): changes are
captured by a layer below the application (a database trigger or a CDC tool such as Debezium), and the new
model consumes them. One criterion drives the choice. If the code has a single place through which
every write flows, dual-write is enough. If there is no such place, the layer below the application is what remains.

**2. Backfill.** Only after dual-write is switched on does a one-off script fill the new tables with historical
data. The reverse order is broken. An UPDATE to a legacy row that the backfill has already processed would be lost before
dual-write is switched on, because the `WHERE id > checkpoint` condition does not read it a second time. The script must
be idempotent: running it again must not create duplicates or overwrite a newer record that
dual-write has written in the meantime. It runs in batches by `id` or `updated_at`, the newer record wins
on conflict, and it saves a checkpoint of the last processed row, so after a crash it picks up where
it left off.

:::callout{type="pattern"}
### Example: an idempotent backfill in batches (pseudocode)

:::code{language="php" filename="src/UserManagement/Infrastructure/Migration/BackfillUsersCommand.php"}
// Dual-write is already running – the script only fills in historical data.
$lastId = $checkpoint->load() ?? 0;

do {
    $rows = $legacyDb->fetchAllAssociative(
        'SELECT * FROM users WHERE id > ? ORDER BY id LIMIT 500',
        [$lastId]
    );

    foreach ($rows as $row) {
        // UPSERT: an existing record is updated, never duplicated;
        // a newer write from dual-write takes precedence (updated_at comparison)
        $newWriteModel->upsertFromLegacyIfOlder($row);
        $lastId = $row['id'];
    }

    $checkpoint->save($lastId); // after a crash, the script resumes here
} while (count($rows) === 500);
:::
:::

**3. Shadow reads.** Reads go to both sources: the old model builds the response for the user,
while the result of the new one is only compared, and a mismatch raises an alert. Only a zero mismatch rate
over days to weeks of operation gives confidence that the new model is complete and correct.

**4. Cutover.** The switch to the new model is controlled by a feature flag, not by a deploy. Traffic moves over
gradually: 1%, 10%, 50%, all of it. The metrics from the shadow-read phase stay on throughout.
A rollback means flipping the flag back; thanks to dual-write, the old model is still up to date.
That holds only if dual-write continues in the reverse direction after the primary is switched,
that is, if the new model writes back to the old one. The old write is turned off as the very last step,
after several weeks of quiet operation. Symfony has no component of its own for feature flags;
PHP projects use third-party libraries, typically `flagception/flagception-bundle`
or the `unleash/client` SDK.

**The schema changes the same way.** A column or a table is not renamed with a single
`ALTER TABLE`. Pramod Sadalage and Martin Fowler describe a transition phase for this
[[9]](https://martinfowler.com/articles/evodb.html). The new structure is created next to the old one,
both are populated for the duration of the migration, and the original name remains available as a view
or through a trigger. Dependent systems can then migrate at their own pace, and the `DROP` comes only at the end.
In Symfony, `DoctrineMigrationsBundle` carries this sequence: each phase is its own
versioned migration, not a manual intervention in the production database.

## 18.03 Anti-Corruption Layer between legacy and the new model {#acl-legacy}

The weak spot of two coexisting architectures is the data. The new model reaches into a legacy table
for users, takes over its columns one to one, and a month later looks exactly like
what it was supposed to replace. The Anti-Corruption Layer is the layer that prevents this: it translates the foreign
model into the domain model and back, and does nothing else. The full treatment of the pattern, including its place on the Context
Map, is in the chapter [Bounded Context and Context Mapping](/context-mapping#acl); this section covers its migration form.

Cartwright, Horn, and Lewis describe the same thing under the name Legacy Mimic
[[10]](https://martinfowler.com/articles/patterns-legacy-displacement/legacy-mimic.html):
the new system talks to the old one in such a way that the old one does not know about the change. The difference lies in the point of view.
Legacy Mimic protects the old system from the new one; the ACL protects the new model from the shape of the old one.
When migrating from CRUD, you need both, usually in the same class.

Three rules keep the ACL in check:

1. The layer belongs to the infrastructure of the new Bounded Context, never to its domain. The domain
   code does not know that the legacy table exists.
2. The translation is an explicit contract. Whatever the legacy model cannot express gets a default
   value or fails loudly. The domain model does not bend to accommodate it.
3. The ACL has an expiry date. Once the legacy writes end, the layer is deleted.

:::callout{type="pattern"}
### Example: a translator from a legacy row to a domain aggregate {#acl-translator-heading}

:::code{language="php" filename="src/UserManagement/Infrastructure/Legacy/LegacyUserTranslator.php"}
<?php

declare(strict_types=1);

// The ACL lives in the infrastructure of the new Bounded Context.
// The domain layer knows neither the legacy table nor this class.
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
     * @param array<string, mixed> $row a row from the legacy `users` table
     */
    public function toDomain(array $row): User
    {
        // The legacy column knows values the domain does not have.
        // The mapping is enumerated: an unknown status is an error, not a silent default.
        $status = match ($row['status']) {
            'pending_verification' => UserStatus::PendingVerification,
            'active'               => UserStatus::Active,
            'banned', 'deleted'    => UserStatus::Blocked,
            // Legacy has no Inactive; that status only arises in the new model.
            default => throw new UnmappableLegacyStatusException((string) $row['status']),
        };

        // Reconstitution, not registration: no domain event is created.
        // The registration time and the token are taken from the legacy row; if
        // the aggregate assigned them itself, migrated users would lose their history
        // as well as a valid activation link.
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

The translator is the only place in the new context that knows the names of the legacy columns. The repository
of the new model calls it when reading, and dual-write goes through it in the opposite direction when writing. Once the old
write is turned off, both disappear, and the domain code does not change by a single line.
:::

It also makes sense to guard the boundary statically: a rule that forbids the
`App\<BC>\Domain\*` namespace from referencing `App\<BC>\Infrastructure\Legacy\*` catches a leak
earlier than code review does. The procedure is described in the
[Architecture tests](/testovani-ddd#architektonicke-testy) section of the Testing DDD chapter.

## 18.04 Techniques for safe incremental change {#bezpecne-zmeny}

Strangler Fig says what to do at the scale of the system. About a single concrete refactoring, though, it
is silent: how to swap out the implementation of a class called from forty places while still deploying every
day. Three named techniques serve that purpose.

### Branch by Abstraction

Fowler described it in 2014 [[11]](https://martinfowler.com/bliki/BranchByAbstraction.html);
the term was introduced by Paul Hammant, who credits Stacy Curl with the idea. The procedure has five steps:

1. Over the interface between the caller and the old implementation, create an abstraction, in PHP usually
   an interface.
2. Move all callers over to it. Behavior does not change, and the system stays deployable.
3. Behind the same abstraction, build the new implementation (a domain repository instead of a direct
   `EntityManager`).
4. Switch callers over in parts, through a feature flag or an alias in `services.yaml`.
5. Delete the old implementation.

No branch is created in version control along the way. Both implementations live side by side on the main branch,
and the difference between them is held by the abstraction, not by a merge.

### Parallel Change: expand – migrate – contract

The article on Fowler's site is by Danilo Sato
[[12]](https://martinfowler.com/bliki/ParallelChange.html); Joshua Kerievsky described the technique itself
as early as 2006. It concerns a change to a single interface, not to the whole system:

- **Expand** – the interface is extended so that it can carry both the old and the new variant. The method
  `setEmail(string $email)` gets a sibling, `changeEmail(Email $email)`.
- **Migrate** – the callers are moved over. Inside the application this is a matter of hours; for external
  API clients, months. This phase tends to be the longest.
- **Contract** – the old variant is removed. Its departure is announced with the `#[\Deprecated]` attribute
  (PHP 8.4) or `trigger_error(..., E_USER_DEPRECATED)`.

The value of the pattern is that the code can be deployed in each of the three phases. The same triad applies to
the database schema too; the four-phase data migration in the section
[Strangler Fig Pattern – gradual replacement](#strangler-fig) describes it.

### Mikado Method

The method was created by Ola Ellnestam and Daniel Brolund, and Matthias Noback popularized it in the PHP world
[[13]](https://matthiasnoback.nl/2021/02/refactoring-the-mikado-method/). It works top down:
the target change is made right away and allowed to fail. From the error messages and failed tests, the prerequisites
are derived, the change is thrown away (`git checkout .`), and the leaves of the resulting graph are handled
first. The graph thus emerges from the reality of the compiler and the tests, not from guesses at a whiteboard.

Noback adds a rule to it: it must be possible to stop a refactoring
at any time, and at that moment the project must be in a better state than at the start
[[14]](https://matthiasnoback.nl/2021/02/refactoring-prepare-to-stop/). A migration that
becomes usable only once it is finished is a big bang spread out over sprints.

## 18.05 Step 1: Analyzing the existing domain {#analyza-domeny}

Understanding the domain comes before moving code. The most common mistake is jumping straight into refactoring.
The result is a DDD architecture that copies the structure of the old database tables
and does not reflect the real domain model.

### Identifying Bounded Contexts in existing CRUD code

In an existing CRUD application, Bounded Contexts can be recognized by their natural boundaries:

- **Groups of entities and tables** that are tightly connected to each other but loosely coupled to other groups. These are the candidates for one Bounded Context.
- **God Services** – large service classes are, paradoxically, a good guide. If `OrderService` contains the logic of orders, payments, and delivery, one class is hiding three Bounded Contexts.
- **The same word with different meanings.** If “customer” means something different in sales than in customer support, that is where the boundary between two Bounded Contexts runs.

### Event Storming as an analysis tool

Event Storming was invented by Alberto Brandolini
[[4]](https://www.eventstorming.com/). The workshop technique models the domain
through domain events and brings people from outside the development team into the design, above all domain experts.
In a migration from CRUD, it uncovers logic hidden in controllers and service classes, names state
transitions from the point of view of the domain rather than the database, and shows the natural boundaries of Bounded Contexts. The notation, the course
of the workshop, and its three levels are covered in the chapter [Event Storming and Domain Storytelling](/event-storming#big-picture).

### What not to migrate

The analysis should produce two lists: what exists and what will end. Feature parity, that is, the requirement that
the new system do exactly what the old one did, is something Cartwright, Horn, and Lewis advise against
[[15]](https://martinfowler.com/articles/patterns-legacy-displacement/feature-parity.html).
The cost of replicating existing functionality is consistently underestimated, and part of the replicated
behavior is not used by anyone anyway. In a CRUD application with ten years of history, a typical find
is an export screen that two people used to operate, one of whom left three years ago. There is no point
in modeling such a feature. It gets dropped.

The team does not hand down the verdict on its own, though. The list of features to drop is decided by the product side together with a domain expert;
developers contribute data on actual usage from logs and metrics.

:::callout{type="pattern"}
### Example: identifying domain logic in a CRUD controller {#crud-before-heading}

A typical CRUD controller hides nontrivial domain logic. The following steps extract it
into the domain model.

:::code{language="php" filename="src/Controller/UserController.php"}
<?php

// BEFORE the migration: a typical CRUD controller with hidden domain logic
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

        // Domain logic no. 1: email validation (belongs in a Value Object)
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['error' => 'Invalid email'], 422);
        }

        // Domain logic no. 2: email uniqueness. A query before the write is
        // a TOCTOU race – two concurrent requests both get through. The target state
        // hands it over to a unique constraint in the database (see step 4).
        $existing = $this->em->getRepository(User::class)
            ->findOneBy(['email' => $email]);
        if ($existing) {
            return $this->json(['error' => 'Email already exists'], 409);
        }

        // Domain logic no. 3: password hashing and security rules
        if (strlen($password) < 8) {
            return $this->json(['error' => 'Password must be at least 8 characters'], 422);
        }
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($hashedPassword);
        $user->setCreatedAt(new \DateTimeImmutable());
        // Domain logic no. 4: the user's initial status
        $user->setStatus('pending_verification');

        $this->em->persist($user);
        $this->em->flush();

        // Domain logic no. 5: sending the welcome email
        // ... (inline code for sending the email)

        return $this->json(['id' => $user->getId()], 201);
    }
}
:::

The controller contains at least five pieces of logic that belong in the domain model: email format validation, email uniqueness, password security rules,
the user's initial status, and the side effect of registration (the welcome email as a Domain Event).
:::

## 18.06 Step 2: Extracting the domain layer {#extrakce-domainove-vrstvy}

Extraction moves domain rules out of controllers and service classes into the objects they belong to.
Those objects guard their invariants themselves, and nobody can get around them from the outside.

### Moving domain rules into domain objects

The refactoring has two steps. First, Value Objects are created for primitives that carry domain rules. Then
the logic moves into entities and domain services.

:::callout{type="pattern"}
### Example: refactoring UserService – before/after {#before-after-heading}

:::code{language="php" filename="src/Service/UserService.php"}
<?php

// BEFORE: a God Service with a direct dependency on Doctrine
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

        $this->mailer->send(/* welcome email */);

        return $user;
    }
}
:::

:::code{language="php" filename="src/UserManagement/Domain/Model/User.php (target state of the migration)"}
<?php

declare(strict_types=1);

// AFTER: a domain entity with its own invariants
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
// The new context has its own table while the two run side by side. Mapping it onto the legacy
// `users` table would contradict the whole chapter: both Strangler Fig and dual-write assume
// that both sides exist next to each other. Once the legacy table is retired,
// `um_users` is renamed to the `users` table from the chapter Implementation in Symfony 8.
#[ORM\Table(name: 'um_users')]
final class User extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'user_id')]
    public readonly UserId $id;

    // The legacy table has a `name` column, and RegisterUser carries it. Without it,
    // the migration would silently drop the name – and the reverse dual-write would have
    // nowhere to take it from. The mapping is Embedded, as in the chapter Implementation
    // in Symfony 8: a 'string' column type would hydrate a bare string into
    // a typed property and end in a TypeError.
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

    // The constructor accepts the registration time and the token because `createdAt`
    // is readonly and cannot be assigned a second time. Reconstitution from legacy data
    // therefore has to pass both straight in here.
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

    // A named constructor expresses intent better than new User()
    public static function register(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
    ): self {
        $user = new self($id, $name, $email, $hashedPassword);
        // A domain event – the side effect of registration is now explicit.
        // The named constructor records it, not __construct: reconstitution does not raise the event.
        $user->record(new UserRegistered($id, $email, $user->createdAt));

        return $user;
    }

    // Reconstitution from persistence or from the ACL over the legacy table.
    // It sets the state exactly as it was stored and records no event.
    public static function reconstitute(
        UserId $id,
        UserName $name,
        Email $email,
        HashedPassword $hashedPassword,
        UserStatus $status,
        \DateTimeImmutable $createdAt,
        ?VerificationToken $verificationToken,
    ): self {
        // Without passing in the original values, every migrated user would get
        // today's date as the registration date and a new token – and the activation link
        // the system sent them would stop working.
        $user = new self($id, $name, $email, $hashedPassword, $createdAt, $verificationToken);
        $user->status = $status;

        return $user;
    }

    public function activate(VerificationToken $token): void
    {
        if ($this->status !== UserStatus::PendingVerification) {
            throw UserAlreadyActivatedException::forUser($this->id);
        }
        // The token must match the one the entity issued. Without this
        // comparison, any valid token would activate any account.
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

    // Both the sender of the activation email and the test need the token; the aggregate
    // exposes it read-only, and it cannot be set from the outside.
    public function verificationToken(): ?VerificationToken { return $this->verificationToken; }
}
:::

The `User` entity now enforces the initial status, the state transition on activation, and the issuing of
a Domain Event on registration by itself. Neither the controller nor the service can get around these rules.

The target model extends the canonical `User` from the chapter
[Implementation in Symfony 8](/implementace-v-symfony#entity-example-heading) with activation.
The `createdAt` and `hashedPassword` properties and the `hashedPassword()` getter stay unchanged;
what is new is the status and the verification token.
The types this requires are defined in the following block. The exceptions
`UserAlreadyActivatedException` and `InvalidVerificationTokenException`, with the
`forUser(UserId)` factory, were already introduced in [Example: a custom domain exception](/implementace-v-symfony#custom-exception-heading);
here they are only used.

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/UserStatus.php + VerificationToken.php + Event/UserActivated.php + Infrastructure/Doctrine/Type/VerificationTokenType.php + Infrastructure/Legacy/Exception/UnmappableLegacyStatusException.php"}
<?php

declare(strict_types=1);

// --- src/UserManagement/Domain/ValueObject/UserStatus.php ---
namespace App\UserManagement\Domain\ValueObject;

enum UserStatus: string
{
    case PendingVerification = 'pending_verification';
    case Active = 'active';
    // Inactive is chosen by the user, Blocked is an intervention by the operator.
    // The translator maps both legacy values, "banned" and "deleted", to Blocked.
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

    // Also accepts tokens issued by the legacy system, so it does not enforce a format.
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        // The token is a secret: a constant-time comparison prevents a timing attack.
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

// Built the same way as EmailType; it is registered in doctrine.dbal.types
// under the name 'verification_token'.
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

// A boundary error, not a domain one: the legacy row carries a status the model does not know.
// That is why it extends \RuntimeException and lives in the infrastructure next to the translator.
final class UnmappableLegacyStatusException extends \RuntimeException
{
    public function __construct(string $legacyStatus)
    {
        parent::__construct(sprintf('Legacy status "%s" has no domain counterpart.', $legacyStatus));
    }
}
:::
:::

### Value Objects instead of primitive types

A domain concept hidden in a `string` or an `int` is a symptom called Primitive Obsession. A Value Object
replaces the primitive with an object that keeps validation and behavior together.

:::callout{type="pattern"}
### Example: refactoring a string email into an Email Value Object {#email-vo-heading}

:::code{language="php" filename="src/UserManagement/Domain/ValueObject/Email.php + Domain/Exception/ForbiddenEmailDomainException.php (target state of the migration)"}
<?php

// BEFORE: email as a string – validation is scattered across the whole application
namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController {
    public function register(Request $request): Response {
        $email = $request->request->get('email'); // a string, guarantees nothing
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { /* ... */ }
        // ... the validation repeats at every place of use
    }
}

// --- File: Email.php ---

// AFTER: email as a Value Object – validation is in one place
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

        // Forbidden domains belong in the factory for user input, not in the
        // constructor. Rehydration from the database also goes through the constructor,
        // so this rule would make it impossible to load legacy rows that
        // already contain such an address.
    }

    // Input normalization (lowercase, trim) and forbidden domains both belong here,
    // not in the constructor.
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

// --- File: ForbiddenEmailDomainException.php ---

namespace App\UserManagement\Domain\Exception;

final class ForbiddenEmailDomainException extends \DomainException
{
    public static function forDomain(string $domain): self
    {
        return new self(sprintf('Registration from domain "%s" is not allowed.', $domain));
    }
}
:::

The `Email` Value Object keeps validation in one place. Every `Email` instance carries a valid
value, whichever part of the application creates it. That is what the principle
“Make Illegal States Unrepresentable” rests on.
:::

## 18.07 Step 3: Introducing repositories {#zavedeni-repozitaru}

A CRUD application typically calls `EntityManagerInterface` or Doctrine repositories directly from controllers
and service classes. DDD puts a domain repository interface between the domain and persistence. The domain code
knows neither the `EntityManager` nor SQL, and the implementation can be swapped without touching it.

### Creating a domain repository interface

The repository interface belongs to the domain layer and describes operations the way the domain needs them.

:::callout{type="pattern"}
### Example: the domain interface vs. the Doctrine implementation {#repository-interface-heading}

:::code{language="php" filename="src/UserManagement/Domain/Repository/UserRepository.php (target state of the migration)"}
<?php

declare(strict_types=1);

// Domain interface – part of the domain, no infrastructure dependency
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

:::code{language="php" filename="src/UserManagement/Infrastructure/Repository/DoctrineUserRepository.php (target state of the migration)"}
<?php

declare(strict_types=1);

// Infrastructure implementation – wraps the Doctrine EntityManager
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
        // Only persist. Flush belongs to the handler, commit to the
        // doctrine_transaction middleware – the repository does not control the transaction.
    }

    public function findById(UserId $id): ?User
    {
        // The identifier is passed as a Value Object, just as in findByEmail().
        // The 'user_id' custom type takes care of the conversion to the column.
        return $this->em->find(User::class, $id);
    }

    public function findByEmail(Email $email): ?User
    {
        return $this->em->getRepository(User::class)
            ->findOneBy(['email' => $email]);
    }
}
:::

The domain layer depends only on the `UserRepository` interface; the Symfony DI container injects the concrete `DoctrineUserRepository`
into services. List queries, such as active users for the
admin area, do not belong in the interface. They are served by the read model from [step 4](#cqrs-postupne).
The `email` field is mapped with the `email_vo` custom Doctrine type, which is why `findOneBy` receives the
Value Object directly. The type handles the conversion to the database value; there is no `email.value` path.
The same goes for the identifier: `find()` receives a `UserId`, not a primitive. For IDs
mapped to an object, however, Doctrine requires the class to implement `__toString()`; without it,
the `UnitOfWork` cannot build the identity.
:::

:::callout{type="note"}
### Dependency Injection configuration in Symfony {#di-config-heading}

:::code{language="yaml" filename="config/services.yaml (excerpt: transition period)"}
services:
    App\UserManagement\Domain\Repository\UserRepository:
        alias: App\UserManagement\Infrastructure\Repository\DoctrineUserRepository
:::

Symfony then injects the Doctrine implementation wherever a dependency is typed against the domain
interface `UserRepository`.
:::

## 18.08 Step 4: Introducing CQRS gradually {#cqrs-postupne}

Command Query Responsibility Segregation (CQRS) builds on DDD, but its turn comes
only after the domain model has settled. If it comes earlier, it moves complexity from the domain into the handler,
where it is invisible and harder to test.

### Starting with the command side (write side)

On the write side, for operations that change the state of the system, the domain model already exists, and a command only
names the intent. Reads can stay on direct Doctrine queries at first;
optimized SQL as a read model is a fully valid permanent state in a DDD system, not a stopgap.

:::callout{type="pattern"}
### Example: extracting the RegisterUser command from UserController {#command-extraction-heading}

:::code{language="php" filename="src/Controller/UserController.php (before introducing CQRS)"}
<?php

// BEFORE: logic directly in the controller or service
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
        // The controller has to know which parameters the service expects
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
// AFTER: a command object as an explicit contract. It is the same command
// as in the chapter Implementation in Symfony 8; the excerpt leaves out the validation attributes.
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
// The handler encapsulates the application logic of a single use case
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

        // The excerpt leaves out domain events. After save(), the handler collects them
        // through releaseEvents() and writes them to the outbox before the flush, so
        // they go out in the same transaction – see Recipe 7 and the Outbox Pattern chapter.

        // Flush belongs to the handler because of the unique constraint on the email:
        // a violation is then translated into a domain exception right here. The commit
        // is then controlled by the command bus's doctrine_transaction middleware.
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw DuplicateEmailException::with($email, $e);
        }
    }
}

// --- src/Controller/UserController.php ---
// The controller is now thin – only an HTTP adapter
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

The `RegisterUser` command is a plain DTO (Data Transfer Object) with no dependencies. The
`RegisterUserHandler` orchestrates the domain model. Email uniqueness is guarded not by a query before
the write but by a unique constraint in the database. Two concurrent registrations would get past a check
through `findByEmail()`; see [The race condition in the naive variant with `findByEmail()`](/implementace-v-symfony#register-race-heading).
The controller shrinks to an adapter that only translates
the HTTP request into a command. Each of the layers separated this way can be tested on its own.
:::

### A read model over the legacy schema as the first step

The fact that the query side may stay as it is at first does not mean that reads are postponed to the end. The opposite
order tends to be even safer. A read model built over the old schema does not change a single
write, so it cannot damage data. It is verified by comparing its output with the old screen. And the projection
created for it is later ready to consume domain events from the new model.

Concretely: the query from `OrderRepository::findAllForListing()` moves into `OrderListQuery`
with its own handler and read DTO, while the SQL itself stays unchanged. Once the write model is switched over,
only the body of the handler changes; neither the controller nor the template knows about it. Read models, their projections,
and eventual consistency are covered in the chapter [CQRS](/cqrs).

## 18.09 Testing during migration {#testovani-pri-migraci}

Tests decide whether a migration succeeds. Without them, refactoring introduces regressions that show up
only in production. A migration from CRUD to DDD needs two techniques: characterization tests, which capture
the existing behavior, and unit tests of the new domain layer.

### Characterization tests

The term “characterization tests” comes from Michael Feathers's book *Working Effectively with Legacy
Code*
[[5]](https://www.oreilly.com/library/view/working-effectively-with/0131177052/).
A characterization test does not describe how the system *should* behave, but how it *currently behaves*.
During refactoring, it catches unintended changes in behavior. Feathers also defines legacy code
as code without tests – not as code that is old or ugly.

### Seams: how a test gets into legacy code

A characterization test is the result; a seam is its precondition. According to Feathers, a seam is a
place where you can change the behavior of a program without editing the code in that place. Each seam
comes with an enabling point: the place where the decision is made about which variant of the behavior is used
[[16]](https://martinfowler.com/bliki/LegacySeam.html). Introducing seams into an established system
takes considerable effort. It is an investment, not a by-product of refactoring.

Three kinds recur in Symfony CRUD code:

- **Constructor injection instead of `new`.** A line like `$mailer = new SmtpMailer();` inside a method
  has no seam. A dependency passed through the constructor creates one, and the enabling point ends up
  in the service configuration.
- **An interface instead of a concrete class.** A type hint on `UserRepository` instead of on
  `DoctrineUserRepository` moves the enabling point into `services.yaml`, where the test overrides it.
- **An event listener instead of inline code.** A side effect pulled out of a method into a listener can
  be detached in the test environment; the enabling point is the listener's registration.

### When a characterization test is not necessary

Nobody writes full characterization test coverage for a legacy system, and whoever waits for it
never starts. Matthias Noback argues that behavior-preserving structural transformations
are safe even without tests, as long as they are backed by static analysis and pair programming
[[17]](https://matthiasnoback.nl/2022/10/refactoring-without-tests-should-be-fine/).
The following gradation builds on his reasoning; Noback does not lay it out this way in the article:

1. An automated refactoring from the IDE (rename, extract method, move class) goes ahead without a test.
2. A manual structural change under PHPStan at level 8, with one high-level smoke test.
3. An intervention in decision logic – only here a characterization test, and only on the affected path.

The line between the second and third points is a judgment call, not a rule. When the team is not sure, the change belongs
in the third category.

Language models also help with extracting logic from legacy code: they generate a first set of
characterization tests or describe what a convoluted method does. The context is covered in the chapter [DDD and Artificial Intelligence](/ddd-a-umela-inteligence).

:::callout{type="pattern"}
### Example: a characterization test for a CRUD controller {#char-test-heading}

:::code{language="php" filename="tests/Characterization/UserRegistrationCharacterizationTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Characterization;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Characterization tests capture the CURRENT behavior of the system.
 * They are deliberately described as "behaves the way it behaves,"
 * not "should behave this way or that."
 * If a refactoring changes this behavior, the test fails and alerts the team.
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

        // We capture the current HTTP status code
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

        // We capture the current error code and the structure of the response
        self::assertResponseStatusCodeSame(422);
        $data = json_decode($client->getResponse()->getContent(), true);
        self::assertArrayHasKey('error', $data);
    }

    public function test_duplicate_email_returns_409(): void
    {
        $client = static::createClient();
        // First registration
        $client->request('POST', '/users/register', [
            'email' => 'duplicate@example-valid.com',
            'password' => 'SecurePassword123',
            'name' => 'Jan Novák',
        ]);
        // Second registration with the same email
        $client->request('POST', '/users/register', [
            'email' => 'duplicate@example-valid.com',
            'password' => 'AnotherPassword456',
            'name' => 'Another User',
        ]);

        self::assertResponseStatusCodeSame(409);
    }
}
:::

A characterization test is written *before* the refactoring of the part it concerns, and it passes for the whole
duration of the migration. When it fails, the refactoring has changed the observable behavior of the system – deliberately
or by mistake.

One deliberate change is already waiting at registration. The legacy code accepts passwords of 8 characters or more; the target
`HashedPassword::fromPlainText()` requires 12. A password of 8 to 11 characters that the old system accepted
will be rejected by the new one. The characterization test for this boundary is therefore rewritten deliberately, and the change is approved
by the product side, not by the refactoring.
:::

### Unit tests of the domain layer

A domain object that knows neither the database nor HTTP is tested without them. The test runs
in milliseconds, does not depend on its surroundings, and reads like a statement of the domain rule.
The chapter [Testing DDD](/testovani-ddd#unit-testy-domeny) analyzes the techniques that cover this layer
in depth: InMemory repositories, testing
domain events, and architecture tests.

:::callout{type="pattern"}
### Example: a unit test of a domain entity {#domain-unit-test-heading}

:::code{language="php" filename="tests/UserManagement/Domain/Model/UserTest.php (after the migration)"}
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
        // The aggregate assigns the token at registration; a made-up string
        // would fail the check, and the test would break on the very first activate().
        $token = $user->verificationToken();
        $user->activate($token);

        $this->expectException(UserAlreadyActivatedException::class);
        $user->activate($token); // the second activation must fail
    }
}
:::
:::

## 18.10 Risks and recommendations {#rizika-a-doporuceni}

### The most common migration mistakes

- **Anemic domain model** – The most common trap. Classes get DDD-style names (`User`, `Order`) but contain only getters and setters, and the logic stays in service classes. The result is DDD terminology over a CRUD implementation.
- **Bounded Contexts that are too fine-grained** – Too many small contexts lead to distributed complexity, because every integration between them costs something. Larger contexts are a safer start; they get split once the reason is clear.
- **The ORM dictating the shape of the model** – Attribute mapping in itself is not the anti-pattern; both [Step 2: Extracting the domain layer](#extrakce-domainove-vrstvy) and Recipe 2 accept it as a pragmatic choice. The problem starts when the ORM determines the shape of the model: public setters for hydration, an anemic entity, `flush()` called from a controller. Projects that need strict separation of the domain from persistence meet the same need through the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern).
- **CQRS without a domain model** – Introducing a CommandBus and a QueryBus without a refactored domain model adds layers of complexity with no benefit. CQRS is an amplifier: it magnifies both the strengths and the problems of the existing architecture.
- **A missing Anti-Corruption Layer** – Integrating the new DDD layer with the old CRUD code needs a translation layer. Without it, concepts from the old model seep into the new one.

:::callout{type="pattern"}
### Tips for team communication

- Create a **glossary of terms** (Ubiquitous Language) and keep it up to date. Publish it on the wiki or directly in the repository as part of the documentation.
- Hold **short Event Storming sessions** (30–60 minutes) regularly for new features before they are implemented.
- Set **code review rules**: no domain logic in controllers, no dependencies of domain objects on infrastructure.
- Talk to management in terms of **business value**, not technical architecture. Migrating to DDD = the ability to add new features faster and more safely.
:::

### Why migrations fail

The list above is technical; the reasons for failure tend to be organizational. Four keep recurring:

- **A migration without a mandate.** The team does it “on the side,” nobody in leadership knows about it, and the first deadline
  pressure stops it halfway. Arguing in the language of business value is covered in the section
  [The business case for a DDD refactoring](/ddd-v-praxi-kde-to-boli#e1-management).
- **A team without a domain expert.** The model then copies the database, because no other source of truth
  is available.
- **No decision about what not to migrate.** Without it, the scope equals the whole legacy system,
  and the end recedes faster than the work progresses.
- **A migration carried by one person.** If that person leaves, half-finished work remains that
  nobody understands. Bus factor and knowledge silos are covered in the section
  [Knowledge silos and the bus factor](/ddd-v-praxi-kde-to-boli#e3-silos).

The fifth reason is quieter than the others: a transitional architecture nobody threw away. The routing
layer and the double writes were meant to live for months. Two years later they are parts of the system, and the migration
ended with a third architecture added next to the two original ones.

:::callout{type="warn"}
### A warning against Big Bang Rewrites {#big-bang-warning-heading}

**A migration to DDD does not start with a complete rewrite of a production system under active
development.** A Big Bang Rewrite is among the riskiest architectural decisions a team
can make. Exceptions exist, and the section
[When not to start a migration and when a rewrite is cheaper](#kdy-nezacinat) describes them: a system without production data, code smaller than the cost
of introducing seams. A live product with users is not one of them.

*Illustrative scenario.* A team starts a “greenfield rewrite.” Half a year later, it finds that the new system
does not handle the edge cases of the original one, which nobody documented. Meanwhile, the old system
keeps getting new features, and the new one cannot keep up. The result is either the cancellation of the rewrite or the launch
of an unfinished system with serious bugs.

The alternative is an **incremental migration using the Strangler Fig Pattern**:
the working system stays in production, the DDD part grows piece by piece, and the CRUD code disappears
sprint by sprint.
:::

DDD concepts and their implementation in Symfony are covered in the follow-up chapters
[Implementation in Symfony 8](/implementace-v-symfony)
and [CQRS](/cqrs). The specific friction points a migration runs into in production
are summarized in the chapter [DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli): Doctrine,
asynchronous infrastructure, and the team.

## 18.11 Refactoring cookbook – short recipes {#refactoring-kucharka}

Strangler Fig is the strategic view of the whole migration. In day-to-day practice, small situations keep recurring;
the cookbook summarizes the nine most common ones, each in the format *“symptoms → step 1, 2, 3.”*
The recipes are deliberately short; the referenced chapters carry the more thorough analysis.

### Recipe 1: An anemic Doctrine entity {#recept-anemic-entita-heading}

**Symptoms:** the entity has only getters/setters, and all the logic is in a Service class.

1. Identify the entity's invariants (what must never be violated).
2. For each invariant, find the method in `*Service` that enforces it today.
3. Move the method into the entity, and narrow the getter/setter to `private` or remove it.
4. The service shrinks to a thin coordinator (Application Service): it loads the entity, calls its method, and passes on the events.

Related: [Anti-pattern: anemic domain model](/anti-vzory#anemicky-domenovy-model) · [Domain Services vs. Application Services](/mene-zname-vzory#ds-srovnani).

### Recipe 2: Doctrine attributes in a domain class – when it is a problem {#recept-doctrine-anotace-heading}

**Symptoms:** `App\Domain\Order` has `#[ORM\Entity]`, and the domain depends on Doctrine.

The pragmatic default in this book accepts attributes: they are metadata, not behavior,
and the Symfony ecosystem works with them idiomatically (see the [mapping decision](/implementace-v-symfony#mapping-volba-heading)).
When a project really does need strict separation (Hexagonal, a long-term ORM swap,
a high-value core domain), the procedure is:

1. Introduce the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern):
   the domain class stays a POPO, and the persistence model + mapper go into
   `App\<BC>\Infrastructure\Persistence\Doctrine\`.
2. Have the mapper hydrate from persistence through a reconstitution factory (like `User::reconstitute()`
   in [Step 2: Extracting the domain layer](#extrakce-domainove-vrstvy)) that emits no domain events.
3. Guard the boundary statically: `composer require --dev phparkitect/phparkitect` + the rule
   `App\<BC>\Domain\* must not depend on Doctrine\*` (the book uses phparkitect in several
   chapters; `deptrac` is an alternative).

### Recipe 3: Primitive IDs as `string` / `int` {#recept-id-string-heading}

**Symptoms:** `Order::$id: string`, and only a `string` is passed around everywhere.

1. Introduce an `OrderId` VO (`final readonly class OrderId { public function __construct(public string $value) {} }`, generated via `Uuid::v7()`).
2. Add a Doctrine custom type for `OrderId` (mapping DB string ↔ VO). The VO must implement `__toString()`; the `UnitOfWork` assumes the identifier can be converted to a string, and without it the mapping does not work.
3. Adjust the signatures in handlers step by step. PHPStan at level 8 reveals every forgotten `string`.

### Recipe 4: A Doctrine table shared by several BCs {#recept-shared-tabulka-heading}

**Symptoms:** the `users` table is used in the Ordering BC and the Billing BC, and both write to it.

1. Determine the BC that owns the table (typically Identity).
2. The other BCs must not write to it – only read. Move the reads into read models (each BC has its own projection).
3. Replace the writes with calls to the Identity API (sync HTTP or async event publishing with an outbox).

Related: [Outbox Pattern](/outbox-pattern).

### Recipe 5: Domain logic in a controller {#recept-business-logika-controlleru-heading}

**Symptoms:** a 200-line controller with an if-else tree of domain decisions.

1. Create a command DTO (e.g., `CancelOrder`) and its handler (`CancelOrderHandler`) in the Application layer.
2. The controller shrinks to three steps: input validation → dispatching the command → the response.
3. Move authorization into a Voter (related: [Authorization in DDD](/autorizace-v-ddd)).

### Recipe 6: A bloating aggregate (1000+ lines) {#recept-aggregate-bobtna-heading}

**Symptoms:** `Order` has 30 methods and 15 fields.

1. Find the fields that change independently (different invariants, different use cases).
2. Consider splitting it into two aggregates (e.g., `Order` + `OrderShipment`). They are connected by a shared `OrderId`, with no strong reference.
3. Extract the specification logic into `Specification` classes (related: [Specification Pattern](/mene-zname-vzory#specification)).

### Recipe 7: `eventDispatcher->dispatch()` inside a domain method {#recept-event-publish-uvnitr-heading}

**Symptoms:** the aggregate calls the Symfony `EventDispatcher` directly.

1. The aggregate extends `AggregateRoot` and records events by calling `record($event)`.
2. After `repository->save()`, the application handler calls `$order->releaseEvents()` and writes the events to the outbox in the same transaction.
3. The domain loses its dependency on the Symfony EventDispatcher, and the test runs without the framework.

Related: [The aggregate publishes, the handler stores to the outbox](/outbox-pattern#aggregate-publishes).

### Recipe 8: The state is a `string $status` column {#recept-fields-jako-stav-heading}

**Symptoms:** `Order::$status: string`, with conditions like `if ($order->status === 'PLACED')` everywhere.

1. Introduce an enum with the states the domain knows: `enum OrderStatus: string { case Draft = 'draft'; case Confirmed = 'confirmed'; /* … */ case Cancelled = 'cancelled'; }`. The [ACL translator](#acl-legacy) translates the legacy value `'PLACED'` to `Confirmed`.
2. State transitions are performed by the aggregate's methods: `$this->status = OrderStatus::Cancelled`.
3. For complex transition rules, consider a state machine (Symfony Workflow or a domain representation).

### Recipe 9: A legacy table that cannot be changed {#recept-nemenitelna-tabulka-heading}

**Symptoms:** the `users` table is also written to by a script outside the application or by a third-party system; ALTER TABLE is out of the question.

1. The new model does not take ownership of the table. It reads through the [ACL translator](#acl-legacy), which translates the legacy columns into domain terms.
2. Store the missing attributes in a separate table of the new context, linked by a foreign key. The legacy schema stays untouched.
3. If the column names are unbearable, create a view over the table with domain naming and map the entity onto it.

Related: [Mapping complex Value Objects](/ddd-v-praxi-kde-to-boli#a3-value-objects).

:::faq{}
- question: What signs show that a CRUD application is ready for migration?
  answer: 'The typical signals are God Services hundreds of lines long and controllers that contain domain rules. Others are domain logic mixed into Doctrine repositories, recurring regressions after small changes, and the growing time it takes to onboard new developers. If the application shows none of these signs and remains a plain mapping of forms onto tables, a migration will not pay for itself. The more general question of which projects DDD suits is answered in the separate chapter <a href="/kdy-nepouzivat-ddd">When Not to Use DDD</a>. See also the <a href="#kdy-migrovat">When and why to migrate from CRUD to DDD section</a>.'
- question: What is the Strangler Fig Pattern?
  answer: 'Strangler Fig is a migration pattern described by Martin Fowler in which the new architecture gradually “grows around” the old system and replaces it piece by piece. New functionality is built in the DDD style from the start, while the old CRUD part stays in operation and shrinks with every iteration. Both parts exist in parallel and are connected through an Anti-Corruption Layer. A detailed analysis is in the <a href="#strangler-fig">Strangler Fig Pattern – gradual replacement section</a>.'
- question: How do you start analyzing the existing domain?
  answer: 'You start with Event Storming or a similar collaborative technique with domain experts: the main events, commands, and actors get mapped. The design of Bounded Contexts and the Ubiquitous Language follows from this map. In parallel, you look for implicit model boundaries in the existing code: modules, tables, or functional areas that are loosely connected. The goal of the first iteration is a rough map, not a complete model. The practical procedure is in the <a href="#analyza-domeny">Step 1: Analyzing the existing domain section</a>.'
- question: How do you extract the domain layer from existing CRUD code?
  answer: 'The migration starts with one selected Bounded Context, for which a new domain layer is created, separate from the Doctrine entities. Domain logic from service classes and controllers moves into the methods of the aggregate, while the original CRUD code remains as an adapter for the API and persistence. The Anti-Corruption Layer comes first, then the individual use cases are refactored. Characterization tests against the original behavior keep regressions to a minimum. A detailed analysis is in the <a href="#extrakce-domainove-vrstvy">Step 2: Extracting the domain layer section</a>.'
- question: What are the main risks of migrating from CRUD to DDD, and how do you mitigate them?
  answer: 'The most common trap is the anemic model: the new classes have DDD names, but the logic stays in service classes. Other risks are overly fine-grained Bounded Contexts, the ORM dictating the shape of the model (public setters for hydration, flush from a controller), and introducing CQRS without a reworked model. The biggest risk is a Big Bang Rewrite, which rarely gets finished. The migration should proceed incrementally through Strangler Fig, with a realistic estimate of 12–24 months for a mid-sized application. The risks and mitigations are analyzed in the <a href="#rizika-a-doporuceni">Risks and recommendations section</a>.'
:::
