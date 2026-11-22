---
route: microservices_and_ddd
path: /en/microservices
title: DDD and Microservices
page_title: "DDD and Microservices: Bounded Context Boundaries | DDD Symfony"
meta_description: "When a Bounded Context = a microservice and when a modular monolith is enough. How to avoid a distributed monolith – following Sam Newman and Chris Richardson."
meta_keywords: "DDD, microservices, Bounded Context, modular monolith, distributed monolith, Symfony 8, Symfony Messenger, integration event, service boundary, Sam Newman, Chris Richardson, strangler fig, service mesh, saga"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: DDD and Microservices
schema_type: TechArticle
schema_headline: "DDD and Microservices – Bounded Context as a Service Boundary"
chapter_number: "19"
category: Practice
deck: "BC = microservice is a half-truth. A Bounded Context is a logical boundary of the model, a microservice a physical boundary of deployment. The chapter shows when the 1:1 mapping holds, when a modular monolith works out better, and how to spot a distributed monolith in time."
reading_time: 51
difficulty: 4
github_examples: null
---

A [Bounded Context](/zakladni-koncepty#bounded-contexts) is a delimited area with one consistent domain model and one Ubiquitous Language. [Bounded Context and Context Mapping](/context-mapping) described how contexts communicate with each other, and [Sagas and Process Managers](/sagy-a-process-managery) added coordination of a process across them: compensation instead of distributed transactions.

One question remains that every team asks sooner or later: **how logical boundaries turn into physical deployment units**, that is, when a Bounded Context maps to a microservice and when it does not. The chapter defends three theses that are often overlooked. The 1:1 mapping (BC = service) is only one of three options. For most teams, a *modular monolith* is the more reasonable starting point. And badly designed microservices are worse than the monolith they are trying to escape.

## 19.01 The “microservice = Bounded Context” myth {#mytus}

A slogan circulates in the DDD and microservices community in various forms: *“Each microservice should be one Bounded Context.”* Its root is the article *Microservices* (2014) by James Lewis and Martin Fowler, which speaks of a *natural correlation* between a service boundary and a context boundary. Along the way, the correlation hardened into an equation: DDD defines the boundary of the model, microservices the boundary of deployment, so why not make them one and the same. Practice does not confirm the equation. The slogan is a **half-truth** that leads to wrong architectural decisions more often than to right ones.

What matters is telling apart two levels that the slogan merges into one. A Bounded Context is a **logical boundary of the model**: it marks out the territory where one consistent interpretation of terms, one Ubiquitous Language, and one set of invariants apply. A microservice, by contrast, is a **physical deployment boundary**: one built artifact, one running process, one database, one responsible team. The two levels may overlap, but they do not have to.

Sam Newman stresses this difference repeatedly in *Building Microservices, 2nd ed.* (2021). In chapter 2, he calls a Bounded Context a strong candidate for a service boundary. Whether a context actually gets its own deployment unit depends on team size, different scaling needs, a different release cycle, and the operational capacity of the organization. In chapter 2 of *Microservices Patterns* (2018), Chris Richardson describes the same decision as decomposition by business capabilities and by subdomains, and he stresses that a split must have a domain reason, not a purely technical one.

Eric Evans, who coined the term Bounded Context, looks at the matter from the opposite side. In the talk *DDD & Microservices: At Last, Some Boundaries!* (QCon London 2016), he argues that a logical split inside a single process does not hold up in practice. Nothing enforces it, and the boundary gradually dissolves. A separate deployment unit gives the boundary a physical enforceability that a module does not have on its own. According to Evans, the relationship is therefore one of **enablement, not equality**: a microservice is one way to defend a context boundary, not its definition. The book agrees with his diagnosis but offers a different answer: the boundary can be enforced inside a monolith as well, [with a static check in CI](#phparkitect-heading).

:::callout{type="note"}
### Truth instead of a slogan {#mytus-pravda-heading}

A Bounded Context and a microservice are not the same thing. The mapping has three variants. **1:1** (one BC = one service) is the target state when specific conditions hold for it. **N:1** (several BCs in the same deployable artifact) is a modular monolith. **1:N**, that is, one BC split into several services, is usually a mistake.

The “BC = microservice” slogan is useful only as a *starting hypothesis* that the team tests against organizational and technical facts, not as an architectural command.
:::

One more misunderstanding: the community uses the term “Bounded Context” more loosely than Eric Evans defined it. Sometimes it means a mere module, other times a whole product domain. In chapter 2 of *Implementing Domain-Driven Design* (2013), Vaughn Vernon emphatically reminds readers that a Bounded Context is a **linguistic boundary**. Inside one BC, every term has a single meaning. When two teams talk about the same concept (for example, “Customer”) differently, there are two Bounded Contexts regardless of whether they run in one Symfony process or in two.

:::diagram{fig="19.1-A" title="Three scenarios for mapping Bounded Context ↔ Service" src="images/diagrams/20_microservices/bc_to_service.svg"}
Three scenarios: 1 BC = 1 service (a properly separated microservice), 1 BC = N services (excessive splitting, typically a distributed monolith), and N BC = 1 service (a modular monolith). The choice between them is organizational, not technical.
:::

The table summarizes how a Bounded Context and a microservice differ and at what level each is decided. Most of the anti-patterns in this chapter arise from confusing the two levels.

| Aspect | Bounded Context | Microservice |
|---|---|---|
| Boundary | Logical – model and language | Physical – process, deploy, DB |
| Defined by | Evans 2003, Vernon 2013 | Lewis & Fowler 2014, Newman 2015 |
| Owner | A team of domain experts + developers | Stream-aligned team (Skelton & Pais 2019) |
| Changes because of | A change in the domain model | Scaling, release cycle, operations |
| Exists in a monolith too | Yes, always – as a module | No, a monolith is one deployment |

## 19.02 When 1 BC = 1 service (target state) {#bc-jedna-service}

The community presents a 1:1 mapping between a Bounded Context and a microservice as the default goal. It is not an automatic rule, though: it applies only where the team meets specific organizational and technical prerequisites. In *Building Microservices, 2nd ed.*, Sam Newman sums them up under the terms “information hiding” and “independent deployability.” A service makes sense when it can be changed, deployed, and scaled independently of the rest of the system. He explains the concept of *information hiding*, taken from David Parnas, as early as chapter 1: hide as much as possible inside a component and expose as little as possible to the outside. He applies it to finding boundaries in chapter 2.

### When to split a BC into its own service {#kdy-rozdelit-heading}

These conditions speak for a separate deployment unit:

- **Its own stream-aligned team** – the context has its own team with autonomy over the backlog, the release cycle, and operational decisions. Without one, a separate service is only extra administrative overhead. Details in [Conway's Law and Team Topologies](/team-topologies) (based on Skelton & Pais 2019).
- **Its own data** – the context keeps its data in a separate database (or at least in separate tables with a single schema owner). Other contexts do not touch it directly, only through an API or events. A database shared by several services is the defining sign of a *distributed monolith* (see section 19.04).
- **Independent release cycle** – the context can be deployed without deploying other contexts at the same time. If a change in service A requires a simultaneous change in service B, these are not two services – the team has one deployment unit split into two processes.
- **Different scaling needs** – the context has an order-of-magnitude different processing volume (e.g., catalog with heavy read traffic vs. ordering with low but transaction-heavy traffic) or different latency requirements. The split makes it possible to scale horizontally only the one that needs it.
- **Different stack or runtime** – the context needs different runtime parameters (a different PHP version, different dependencies, different memory limits) or even a different language. Rare, but justified.
- **Different compliance regime** – the context processes sensitive data (PCI DSS, special categories of personal data under GDPR) that requires strict separation from the rest of the system. Network isolation and a separate audit trail are more naturally handled in a service of its own.

### Example: an online store with four services {#priklad-eshop-heading}

Illustrative scenario: a mid-sized e-commerce platform with 30 engineers in four stream-aligned teams identified four Bounded Contexts in an [Event Storming](/event-storming) workshop:

- **Catalog** – product catalog, search, categories, attributes. Read-heavy, small write operations, aggressive caching. A team of 8.
- **Ordering** – cart, orders, status, refunds from the domain perspective. Transactional, latency-sensitive, strong consistency. A team of 9.
- **Payment** – payment gateway integration, authorization, capture, recurring payments, refunds from the technical perspective. PCI DSS scope, audit trail. A team of 6.
- **Shipping** – carrier integration, tracking, delivery windows. Eventual consistency with Ordering, a long write cycle (hours or even days). A team of 7.

Each of these contexts has its own team, its own DB schema, its own release cycle, and measurably different scaling needs. In this organizational reality, the decision to have four Symfony applications (catalog-svc, ordering-svc, payment-svc, shipping-svc) is defensible, provided someone can also handle running them. All thirty engineers sit in stream-aligned teams, so the platform has to come from managed services or from a small platform team formed out of them (see the [operational rule](#ops-pravidlo-heading)). They communicate asynchronously through the [Outbox](/outbox-pattern) and a [saga](/sagy-a-process-managery) of the “Place Order” kind.

The key word is **defensible**, not “correct.” Microservices are a decision with trade-offs: higher operational complexity, the need for distributed tracing, and eventual consistency everywhere an ACID transaction used to be enough. The following sections examine the trade-offs.

### How big one service should be {#velikost-service-heading}

Zhamak Dehghani gives a usable answer in the article *How to break a Monolith into Microservices* (2018) with the motto **“macro first, then micro”**: start with larger services built around one domain concept and split them further once the team is operationally ready for it. The order matters. Splitting an oversized service is a refactoring; untangling a web of twenty nano-services is a project for a quarter.

The second half of the answer is Newman's information hiding. A well-chosen boundary hides a lot and exposes little. You can recognize it by the fact that an ordinary change happens inside one service and touches no one else. The number of lines of code says nothing about the quality of a boundary.

:::callout{type="pattern"}
### The 1:1 heuristic – when to apply it {#bc-1-1-heuristika-heading}

If you tick **four or more** items from the list above, the context is a candidate for its own service. The online store above met four items for each context, and Payment met five. The “different stack” and “compliance regime” items are rare, so do not expect all six. The threshold of four items is a heuristic of this book, not a figure taken from a source.

With **three or fewer**, stay in the [modular monolith](#modular-monolith). The split would cost more than it saves.
:::

## 19.03 When to choose a modular monolith {#modular-monolith}

A modular monolith is one deployed unit (one Symfony application, one database, one process) inside which **several Bounded Contexts live as modules** with enforced boundaries. From the outside, it looks like a classic monolith; on the inside, it keeps the discipline that a service boundary would otherwise enforce.

It belongs in a chapter on microservices because, for most teams starting with DDD, it is a reasonable starting point. According to Martin Fowler (*MonolithFirst*, 2015), microservices at the start of a project split the system before its boundaries have settled, and the resulting debt is hard to untangle. In *Building Microservices, 2nd ed.* (ch. 1), Sam Newman calls a monolith a sensible default architecture. For new products and startups whose domain is still being discovered, microservices are, in his view, often a poor choice. Chapter 3, on splitting the monolith, refers back to this conclusion.

It is not a consensus, though. Fowler himself admits in *MonolithFirst* that he does not have enough documented cases for a firm conclusion. Six days later, his site published the opposite view by Stefan Tilkov (*Don't start with a monolith*, 2015). According to Tilkov, splitting an existing monolith is extremely hard: its parts meanwhile build up dependencies through shared libraries, the database, and domain objects. So whoever knows they are aiming for microservices should, in Tilkov's view, start with them right away.

One variable decides the dispute: whether the boundaries inside the monolith are enforced or merely recommended. Tilkov's objection describes a monolith without boundary checks, and there it holds to the letter. With rules in CI that prevent one context from reaching into the internals of another, a monolith does not lose its ability to be split. The [section on phparkitect](#phparkitect-heading) shows what such rules look like.

### Indicators that favor a modular monolith {#kdy-modular-heading}

A modular monolith works out better than microservices when any of these indicators applies:

- **Small organization** – under ~30 people on the whole product. There are too few stream-aligned teams for every service to have its own team. After a split, one team then runs five services and spends half the week context switching.
- **Unstable boundaries** – the product is at an early stage and the Bounded Contexts are still going through iterations. Refactoring a boundary inside a monolith is trivial (moving files and classes); refactoring across the network boundary between two services means data migration, a coordinated release, and an Anti-Corruption Layer.
- **Similar scaling needs across all contexts** – if catalog, ordering, and shipping have a similar volume and profile, there is nothing to scale separately. Scaling the whole monolith horizontally is operationally cheaper than scaling four services.
- **You have no operational platform for N services** – no Kubernetes, no service mesh, no centralized logging and tracing. Without them, microservices will technically run, but debugging incidents will be slow and expensive. More in the [section on operations](#ops).
- **Low operational capacity** – the organization cannot staff even a small platform team for CI/CD, observability, deployments, and incident response. For a mature organization, the book roughly assumes ~15% of people in platform teams ([Rough proportions (75/15/10)](/team-topologies#scenare-summary-heading) in Conway's Law and Team Topologies). Newman repeatedly points out that microservices shift complexity into operations. Without people for operations, a modular monolith protects the team's productivity.

### A modular monolith in Symfony 8 {#modular-monolith-symfony-heading}

In Symfony, a modular monolith takes shape through the directory structure under `src/`. Each Bounded Context gets its own namespace and subdirectory, typically with three layers inside (Domain, Application, Infrastructure). The application is thus split vertically by context first and only then into layers inside; the comparison with a [vertical slice](/architektonicke-styly#vertical-slice) by feature is in the chapter on architectural styles:

:::code{language="bash" filename="src/ structure – modular monolith"}
src/
├── Catalog/                      # Bounded Context: Catalog
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── Product.php
│   │   │   └── Category.php
│   │   ├── Event/
│   │   │   └── ProductPriceChanged.php
│   │   └── Repository/
│   ├── Application/
│   │   ├── Command/
│   │   ├── Query/
│   │   └── Handler/
│   └── Infrastructure/
│       ├── Persistence/
│       └── Http/
│
├── Ordering/                     # Bounded Context: Ordering
│   ├── Domain/
│   │   ├── Model/
│   │   │   └── Order.php
│   │   ├── Event/
│   │   │   └── OrderPlaced.php
│   │   └── Repository/
│   ├── Application/
│   │   ├── Command/
│   │   ├── IntegrationEvent/
│   │   │   └── ProductPriceChangedReceived.php
│   │   └── Handler/
│   └── Infrastructure/
│
├── Billing/                      # Bounded Context: Billing
│   ├── Domain/
│   ├── Application/
│   │   └── IntegrationEvent/
│   │       └── OrderPlacedReceived.php
│   └── Infrastructure/
│
└── SharedKernel/                 # Small shared subset of the domain model
    ├── Domain/
    │   ├── Money.php
    │   └── Currency.php
    └── Application/
:::

Notice two details. `SharedKernel` holds a **small shared subset of the domain model**, that is, value objects like `Money` and `Currency` whose interpretation all contexts have agreed on. Evans does not restrict the contents of the kernel, but shared entities or events enlarge the surface on which teams must agree. A change to the Shared Kernel requires the consent of all owners, and because that is expensive, the kernel must stay small. In other chapters, the `App\SharedKernel` namespace also carries technical base types, such as bus interfaces or middleware. That is shared code; only its domain subset forms a Shared Kernel in Evans's sense. The full pattern is covered in [Shared Kernel](/context-mapping#shared-kernel) in the Bounded Context and Context Mapping chapter. The second detail: each BC has its own `Application/IntegrationEvent/`, where it maps incoming events from other contexts. Section 19.08 applies the same principle between separate services.

### Enforcing boundaries with phparkitect {#phparkitect-heading}

The directory structure alone is not enough. A developer under deadline pressure will happily add `use App\Billing\Infrastructure\StripeClient;` to `App\Ordering\Domain`, and the boundary is broken. The discipline is held by an **automated check** in CI. For PHP, the tool is [phparkitect](https://github.com/phparkitect/arkitect), a static analyzer of architecture rules.

:::callout{type="pattern"}
### PHP: Rules for a modular monolith in phparkitect {#phparkitect-rules-heading}

:::code{language="php" filename="phparkitect.php" highlights="17,18,19,20,21,49,50,51,52,53"}
<?php

declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;

return static function (Config $config): void {
    $classSet = ClassSet::fromDir(__DIR__ . '/src');

    // The contexts are listed once; the rules are derived from them for each one.
    // A hand-written list would otherwise leave new contexts without a subject -
    // and a rule that has no subject reports nothing.
    $contexts = ['Ordering', 'Billing', 'Catalog', 'Shipping'];
    $rules = [];

    foreach ($contexts as $context) {
        $foreign = array_values(array_diff($contexts, [$context]));

        // Rule 1: a context must not know the Infrastructure of other contexts.
        // Communication goes through an Application interface or events.
        $rules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces("App\\{$context}"))
            ->should(new NotDependsOnTheseNamespaces(
                array_map(static fn (string $bc): string => "App\\{$bc}\\Infrastructure", $foreign),
            ))
            ->because(
                'Contexts talk to each other through events or an Application interface, not through '
                . 'Infrastructure. Shared Infrastructure = a distributed monolith after the split.'
            );

        // Rule 2: the Domain layer must not know any other context.
        // Not even its Application - Domain is the most isolated. The exception is
        // identifiers of foreign aggregates (second argument): reference by ID.
        $rules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces("App\\{$context}\\Domain"))
            ->should(new NotDependsOnTheseNamespaces(
                array_map(static fn (string $bc): string => "App\\{$bc}", $foreign),
                array_map(static fn (string $bc): string => "App\\{$bc}\\Domain\\ValueObject\\*Id", $foreign),
            ))
            ->because(
                'The domain layer is clean - it knows neither other contexts nor their Application '
                . 'layer. Cross-BC integration belongs in Application/IntegrationEvent.'
            );

        // Rule 3: domain events stay inside their own context.
        // A subscriber in another context has its own IntegrationEvent DTO.
        $rules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces("App\\{$context}"))
            ->should(new NotDependsOnTheseNamespaces(
                array_map(static fn (string $bc): string => "App\\{$bc}\\Domain\\Event", $foreign),
            ))
            ->because(
                'Billing must not use App\Ordering\Domain\Event\OrderPlaced directly. Instead, it '
                . 'has App\Billing\Application\IntegrationEvent\OrderPlacedReceived. Without this '
                . 'rule, splitting the monolith produces a shared library = a distributed monolith.'
            );
    }

    // SharedKernel is for everyone; but it must not depend on any context.
    $rules[] = Rule::allClasses()
        ->that(new ResideInOneOfTheseNamespaces('App\SharedKernel'))
        ->should(new NotDependsOnTheseNamespaces(
            array_map(static fn (string $bc): string => "App\\{$bc}", $contexts),
        ))
        ->because('The Shared Kernel is a common foundation, not a two-way dependency.');

    $config->add($classSet, ...$rules);
};
:::
:::

The subject of the rule is **every** context. A hand-written trio of rules for only two contexts leaves the rest unsupervised: a breach from Catalog into Ordering passes, because Catalog is not the subject of anything. Deriving the rules from the list closes this hole, and a new context only needs to be added to the array. Rule 2 lets through only identifiers of foreign contexts, such as `App\Shipping\Domain\ValueObject\ShipmentId`, because aggregates refer to each other by ID ([References by identity, not by object](/navrh-agregatu#references-by-id) in Aggregate Design). If you want to go further, flip the polarity to `DependsOnlyOnTheseNamespaces`, a whitelist that rejects a foreign dependency even without listing it.

The rule runs in CI as part of the regular quality check:

:::code{language="json" filename="composer.json (excerpt)"}
{
    "scripts": {
        "phparkitect": "phparkitect check --config=phparkitect.php",
        "ci": [
            "@phparkitect",
            "@phpstan",
            "@phpunit"
        ]
    }
}
:::

:::code{language="yaml" filename=".github/workflows/ci.yml (excerpt)"}
- name: Architecture rules
  run: composer phparkitect
:::

With these rules, a team can stay in a monolith for months or even years. CI guards dependencies between BCs in code about as firmly as a network boundary would, at an order of magnitude lower operational complexity. Shared tables, though, are invisible to phparkitect; data ownership has to be guarded by separate schemas or conventions.

### When to leave the modular monolith {#kdy-z-monolithu-heading}

A modular monolith is the default state that some BCs leave over time. Four signs show that a specific module is ready for its own service:

1. The module has a markedly different load profile, typically a read-heavy module (catalog, search) or a module with irregular peaks (notifications, batch reporting).
2. The module has its own stream-aligned team that wants its own release cycle and has the operational capacity to take care of a separate runtime.
3. The module needs compliance isolation (PCI DSS, special categories of personal data under GDPR).
4. The module's boundary has not changed for the past ~6 months. The model is stable, and a refactoring across the network boundary is unlikely.

The migration procedure is covered in [section 19.09 (Strangler Fig)](#migrace).

## 19.04 Distributed Monolith – an anti-pattern {#distributed-monolith}

A distributed monolith has the **outer shape of microservices** (N separate services, N deployments, N repositories, N teams) but the **inner coupling of a monolith** (a shared database, synchronous calls everywhere, a coordinated release, a shared library with domain types). The team pays all the costs of microservices without their benefits; there is no more expensive way to run a monolith.

It arises in two ways. **The first way**: the team split the monolith into services before it identified the Bounded Contexts. The boundaries between services are accidental (by technical layer or by CRUD entity), not by domain, so the services have to talk to each other about everything. **The second way**: the team split correctly by BC but did not verify that each service has real autonomy. A shared database “for simplicity,” a shared library with domain types “so the code does not repeat,” a shared deployment pipeline “so the release is atomic.”

:::callout{type="anti"}
### 5 symptoms of a distributed monolith {#distributed-monolith-priznaky-heading}

If two or more of these items apply, you have a distributed monolith:

1. **A database schema shared by several services.** Service A and service B both read from (or even write to) the same tables. A schema change for one breaks the other. On this point, Newman is at his sharpest in the whole book: in his view, sharing databases is one of the worst things you can do for independent deployability. A shared *instance* is not the same as a shared *schema*, though. One database server with separate schemas, each with a single owner, is an acceptable and cheap intermediate step; one schema with two writers is not. The canonical analysis of the anti-pattern, including the fix through an Anti-Corruption Layer, is in [Anti-Patterns and Common Mistakes](/anti-vzory#sdilena-databaze).
2. **Synchronous HTTP/gRPC calls between services in every request flow.** Handling one user request takes 5–10 nested calls. Latency is the sum of all calls, availability is the product of the availabilities of all called services, and an outage of one brings down the whole chain.
3. **Coupled deployment.** A change to the API of service A cannot be deployed until you also deploy service B, which consumes that API. “The release is atomic,” “we have a deployment train” – these are euphemisms for a coupled deploy. Sam Newman's point: if a service cannot be deployed on its own, it is not a microservice.
4. **An end-to-end test requires all services.** A test of one user flow cannot run without all N services running (locally through docker-compose, in CI in a test environment). No service is testable in isolation.
5. **A shared library with domain types.** There is a `company/domain-shared` package containing classes like `OrderPlaced`, `Money`, and `CustomerId` used by all services. A change in the package forces a simultaneous release of all services. The coupling is as strong as in a monolith; it only hides behind a package version.
:::

### Why it is worse than a monolith {#proc-distributed-monolith-heading}

A distributed monolith combines the coupling of a monolith with the operational overhead of microservices:

- **Latency.** An internal call in a monolith is a function call (~µs); a call between services is a network round trip (~ms) plus serialization, deserialization, and validation. That is a difference of three orders of magnitude on every call. With 10 nested calls, microseconds grow into tens of milliseconds.
- **Availability.** If each service has 99.9% availability, a chain of ten services reaches 99.0%, which means roughly ten times the downtime.
- **Debugging.** The trace of one request passes through N services. Without distributed tracing, tracking down an incident is very hard; with it, it is expensive.
- **Refactoring.** Moving a field from one entity to another is an IDE refactoring in a monolith. Between services, it means a data migration, a change of API contracts, a coordinated deploy, and a period of concurrent writes to both places.
- **Test environment.** Instead of `composer install && vendor/bin/phpunit`, you need docker-compose with ten containers and 32 GB of RAM.

A detailed analysis of the general anti-patterns that lead to a distributed monolith (microservices first, shared DB, sync everywhere) is in the [Anti-Patterns and Common Mistakes](/anti-vzory) chapter.

### Hybrid topology – a mix of monolith and extracts {#hybridni-topologie-heading}

Real systems rarely fit the pure categories of “monolith” and “microservices.”
The most common is a **hybrid topology**: one modular monolith as the *core*
plus 1–3 extracted services for contexts that have a clear reason to exist on their own.

:::diagram{fig="19.4-A" title="Hybrid topology – core monolith + 2 extracts with reasons" src="images/diagrams/20_microservices/hybrid_topology.svg"}
:::

A typical scenario:

```text
┌──────────────────────────────────┐    ┌─────────────────┐
│ Modular monolith (core)          │ ◄──┤ Reporting svc   │
│  ├── Catalog                     │    │ (read-heavy,    │
│  ├── Ordering                    │    │  separate DB)   │
│  └── Customer                    │    └─────────────────┘
└──────────────────────────────────┘
        ▲                    │
        │                    ▼
┌─────────────────┐    ┌──────────────────┐
│ Public API      │    │ Payment svc      │
│ (rate limiting, │    │ (PCI scope,      │
│  versioning)    │    │  audit isolation)│
└─────────────────┘    └──────────────────┘
```

A hybrid is a full-fledged goal, not a transitional state “until we finish migrating to microservices.”
Three reasons speak for it in the long run:

- **The contexts in the core are tightly coupled** (Catalog ↔ Ordering ↔ Customer),
  and refactoring is done in the IDE in a monolith; a split into three services adds an Anti-Corruption
  Layer for every query across a context boundary.
- **The peripheral contexts have a clear operational reason** to stand alone (Payment for
  compliance, Reporting for its load profile, Public API for its SLA).
- **The team cannot carry N+1 services** – one team owns the core monolith, and each extract
  adds operational debt.

### De-microservicing – a return to the monolith {#de-microservicing-heading}

Going back from several services to a single process is not heresy. A counter-position to splitting
at any cost has accompanied the trend from the start: Fowler formulated it
in *MonolithFirst* as early as 2015, Newman in the same year in the text *Microservices
For Greenfield?*, and DHH in *The Majestic Monolith* (2016). What is new is not the conviction
but the number of teams that have a decade of operations behind them and can revisit the decision
with their own data.

The most cited example is **Amazon Prime Video** (an article from March 2023 that drew attention
in May). A story has grown around it, however, that agrees with the original text
only in part:

- **What the team actually described.** The Video Quality Analysis component ran as a
  serverless pipeline. AWS Step Functions handled orchestration, computation ran
  in Lambda functions, and video frames were stored in S3 in between. Costs grew because of the orchestration and the Tier-1
  calls to S3. Merging the components into a single process on ECS removed the intermediate storage,
  data flows in memory, and infrastructure costs dropped by more than 90%.
- **What its scope was.** It concerned one component of one team, not Prime Video
  as a product, let alone a reversal of Amazon's architectural strategy. The article appeared on
  the Prime Video Tech blog, which has since been shut down. The original address now redirects
  to aboutamazon.com, so the text is cited through the archive and reprints.
- **How the person who popularized microservices reads it.** Adrian Cockcroft
  (Netflix, later VP at AWS) answered the wave of reactions with the text *So many bad takes*.
  In his view, it was a matter of taking a serverless prototype to production
  form, that is, a routine step in the development of one service, not proof against
  microservices in general.

Werner Vogels drew a usable conclusion from the case in the article *Monoliths are not
dinosaurs* (2023): no single solution fits everything, and in his view the architecture
needs to be revisited with every order-of-magnitude growth. Prime Video itself runs
both: live sports streaming as a distributed workflow and monitoring as a single
process. That is something other than “microservices failed.”

Symptoms that speak for de-microservicing:

- **Latency made up mainly of network hops** between services. Such an interaction should be
  a function call in one process.
- **Refactoring a context requires simultaneous changes in 3+ services.** The team chose
  the boundary badly; a refactoring in a monolith is trivial.
- **Engineering capacity > 50% on the operational platform.** The team maintains Kubernetes,
  a service mesh, and distributed tracing instead of working on the product.
- **Infrastructure costs grow faster than traffic volume.** AWS Lambda
  + API Gateway + DynamoDB across 20 services cost an order of magnitude more than a comparable
  EC2 monolith.
- **Incident MTTR > 60 minutes.** Even distributed tracing is not enough to quickly
  find the root cause across N services.

The procedure mirrors the extraction from section 19.09:

:::callout{type="pattern"}
### Procedure for returning from microservices to a monolith {#de-microservicing-postup-heading}

1. **Audit the BC boundaries.** Which services really have their own team, data, release,
   and scaling, and which were created prematurely?
2. **Strangler in the opposite direction.** Instead of extracting from the monolith, you consolidate *into*
   the monolith. Start with the most coupled service with the lowest operational benefit.
3. **Replicate the domain code.** Service A becomes the `App\Catalog\` module in the monolith.
   Events that used to go through a broker go through Messenger with a `sync` transport.
4. **Migrate the data.** The services' databases are either consolidated into the monolith's schemas, or
   the new modular data is obtained from the former service DB as a read-only source during the transition.
5. **Retire the service.** After N weeks of running side by side, shut down the original service;
   it can be deleted only after a period for forensic checks (typically 90 days).

The naming matters too: **de-microservicing is a full-fledged architectural choice**, not a failure.
It responds to a change of circumstances (the team shrank, the load profile evened out,
operational capacity dropped). Communicate it as “consolidation,” not as “regression.”
:::

### The cost of microservices – what you actually pay for {#naklady-heading}

In *Building Microservices, 2nd ed.* (ch. 1, section “Microservice Pain Points”), Sam Newman lists
the areas where microservices hurt: developer experience, technology overload,
cost, reporting, monitoring and troubleshooting, security, testing, latency, and data consistency.
The breakdown below picks the cost side from them, and the categories are the book's own. Numbers
are missing on purpose: they depend on the cloud, the region, the salary level, and on how much the team
runs itself. The table therefore says *what* you pay for and *what* makes it grow, not how much it costs:

| Category | What you pay for in it | What makes it grow |
|---|---|---|
| Platform team | Running the orchestrator, service mesh, observability stack | The number of services and environments |
| Cloud infrastructure | More databases, message broker, load balancers, NAT | The number of services |
| Observability | APM tool licenses, log and trace retention | The number of hosts, metrics, and spans |
| CI/CD | N pipelines instead of one, integration tests through docker-compose | The number of services and release frequency |
| Onboarding | Understanding the topology, deployment, and debugging across services | The complexity of the topology |
| Incident response | A longer path to the root cause across services | The depth of call chains |

:::callout{type="note"}
### Illustrative scenario: what the budget can carry {#naklady-scenar-heading}

A model startup with 30 engineers. Its own platform team of three people,
an observability stack on a commercial license, and extra cloud overhead compared with a single application
together come to roughly a few million CZK per year more than
a modular monolith. The figure is this book's estimate, not a measured finding. Plug in
your own salary costs and your provider's price list.

Whether it comes to five million or ten matters less than the fact that the item
recurs every year and someone pays it. The argument “microservices are
better, period” has no answer to it.
:::

## 19.05 The contract between services – communication and data {#kontrakt}

Once two services exist, you have to decide how they talk to each other. There are two basic patterns: **synchronous** communication over REST, gRPC, or SOAP, and **asynchronous** communication through a message broker (RabbitMQ, Kafka, NATS, AWS SNS/SQS). Most real systems combine both, and the choice determines the resulting coupling, latency, and availability.

### Synchronous calls – when {#sync-kdy-heading}

- **A query (read) where the caller needs the answer during the request flow.** The frontend needs a product detail to render a page; `catalog-svc` returns it over REST. Without the answer, it cannot continue.
- **Validation that blocks the next step.** Before saving an order, `ordering-svc` must check with `catalog-svc` that the product exists and is available. The call has to be synchronous; otherwise an order for a nonexistent product could slip through.
- **Latency-sensitive operations.** Real-time fraud detection, payment authorization, rate limit checks.
- **Idempotent lookup.** Immutable or rarely changing data where network latency does not matter and where a cache helps.

### Asynchronous events – when {#async-kdy-heading}

- **State changes (writes) where the caller does not need to know what follows.** After saving an order, `ordering-svc` publishes the `OrderPlaced` event. `billing-svc`, `shipping-svc`, and `notification-svc` process it when they can. The caller waits only for the local commit.
- **Reactions of other BCs that the result does not depend on.** A saga advances step by step through events and commands; each step is separate.
- **An operation that can safely run with a delay.** Generating an invoice, sending an email, updating a search index, generating a sitemap.
- **Multi-subscriber broadcast.** One event is consumed by N independent subscribers; the publisher does not need to know about them.

### The “async-first” rule {#async-first-pravidlo-heading}

In *Microservices Patterns* (ch. 3), Chris Richardson formulates a recommendation: **asynchronous messaging takes precedence**, with sync only where it is objectively necessary. The reasons:

- An asynchronous subscriber can be restarted, retried, and split into replicas. A synchronous caller can only wait for the response or for a timeout, and it cannot recover on its own.
- Asynchronous messaging has better temporal decoupling: a subscriber can be temporarily unavailable without the publisher knowing. With a sync call, the caller depends directly on the uptime of the callee.
- Asynchronous flows scale better: a message queue builds up and a worker consumes it at its own pace; a synchronous flow has to be scaled as a whole.
- An asynchronous flow fits more naturally into the model from [Event Storming](/event-storming), which is built on domain events.

In Symfony, asynchronous communication between services is handled by Messenger (an AMQP or Redis transport) combined with the [Outbox Pattern](/outbox-pattern), so that the event is written atomically together with the domain state. Details in section [19.08 Symfony specifics](#symfony).

| Aspect | Sync (REST/gRPC) | Async (events) |
|---|---|---|
| Coupling in time | Tight – the caller waits | Loose – the subscriber can be offline |
| Latency perceived by the user | The sum of all sync calls | The latency of the local write |
| Availability | The product of the uptime of all callees | Only local uptime + the broker |
| Backpressure | The caller gets HTTP 503 | The queue builds up, the worker catches up |
| API refactoring | Coordinated release of caller + callee | The subscriber has its own integration event DTO |
| Testability | Requires WireMock / Pact / a mock | Dispatching the event to a test handler is enough |

### How much data an event carries {#kolik-dat-heading}

The sync/async axis is only half of the decision. The other half concerns the content of the event. In the article *What do you mean by “Event-Driven”?* (2017), Martin Fowler distinguishes four patterns hidden under this term. Two of them matter for service integration, and in practice they get confused.

**Event notification** announces that something happened, and nothing more. The message carries an identifier and a timestamp; whoever wants details has to fetch them with a callback. The publisher stays lean and the contract between the services minimal, but the receiver again has a synchronous dependency on whoever sent the event, only moved one step further.

**Event-carried state transfer** carries in the event all the data the receiver needs. The callback goes away; the subscriber builds its own copy of the data from the event stream and survives a publisher outage. The price is data duplication and a wider contract. Every field in the payload is a commitment that someone consumes.

The example in section 19.08 belongs to the second category. `OrderPlacedReceived` carries `orderId`, `customerId`, the amount, and the currency, so `billing-svc` issues the invoice without a single query back to `ordering-svc`. The choice between the two modes is a conscious one, and each direction of integration sticks to one of them. Mixing both in one flow ends with nobody knowing which data is authoritative.

### Data ownership – database per service {#data-ownership-heading}

Splitting the code is the easier half of the work; splitting the data is harder. Chris Richardson lists *Database per Service* as a pattern of its own: each service owns its schema, and nobody else touches it, not even for reading. Ownership here means the right to change the schema without coordinating with anyone else. As soon as a second service reads from a table, the right is gone, and independent deployment goes with it.

The price of the pattern shows as soon as data from two services is needed at once. There is no `JOIN` across the boundary, and three options replace it:

1. **API composition.** The caller requests a piece of data from each service and assembles it in memory. It works for small results. It falls apart with paging and sorting across the boundary – building one sorted page from two sources means fetching both sources in full.
2. **A read model fed by events.** The service builds its own denormalized view from incoming integration events and reads only from its own. Queries are fast; the price is eventual consistency and duplication. The mechanism and its pitfalls are covered in the [chapter on CQRS](/cqrs).
3. **A separate analytical store.** Reporting and exports do not belong in the operational database. The data is replicated into a store that reporting owns and that none of the operational services queries.

Duplicated data needs a rule; otherwise it becomes a second source of truth. A copy in another service is a projection with a clear owner: one context creates and publishes the data, the others keep a read-only view and never change it behind the owner's back. If two services claim to own the same field, the boundary between them is drawn wrong, and no integration pattern will fix that.

## 19.06 Distributed transactions – a saga, not 2PC {#distribuovane-transakce}

Once a domain process crosses the boundary of one Bounded Context (in a microservices architecture, also the boundary of one service), the question of **consistency between services** arises. The ACID transaction the team is used to from a single database does not work in a distributed environment. The classic answer used to be *Two-Phase Commit* (2PC, XA transactions); in a microservices architecture, however, it is **practically unusable**.

### Why not 2PC in microservices {#proc-ne-2pc-heading}

2PC assumes a global coordinator and participants with XA support. Neither HTTP, AMQP, nor external REST APIs offer any of that. Participants also hold locks during both phases, and when the coordinator fails, they get stuck in an *in-doubt* state. A detailed analysis of the reasons (missing XA support in brokers, the cost of locks, a single point of failure, violated context autonomy) is in [Why not Two-Phase Commit (2PC / XA)?](/outbox-pattern#2pc-heading) in the Outbox Pattern chapter.

### A saga as the answer {#saga-heading}

Instead of one big distributed transaction, a saga splits the process into a series of **local transactions**. Each one is committed by one service to its own database. Events or commands are sent between the steps through a message broker. When a step fails, the saga performs **compensating actions** for all previous successful steps. That is a semantic undo, not an ACID rollback.

A saga comes in two variants:

- **Choreography** – each service reacts to the events of the other services. There is no central orchestrator; the course of the process follows from the events. It suits a straightforward process without branching and without waiting for deadlines.
- **Orchestration** – a Process Manager, the component that drives the saga, holds the state of the whole process and sends commands to the individual services. It pays off for processes with conditions, timeouts, parallel steps, and retry logic.

The shape of the process decides the choice, not the number of steps ([Choreography has its place](/sagy-a-process-managery#choreografie-stale-validni-heading)).

A detailed implementation of sagas in Symfony 8 (compensation, idempotence, choreography vs. orchestration, timeouts, parallel steps) is covered in the separate chapter [Sagas and Process Managers](/sagy-a-process-managery). For this chapter, two things are enough: in DDD, a saga is the **recommended mechanism for distributed transactions between microservices**, and the price is eventual consistency and compensation logic.

:::callout{type="note"}
### Saga vs. 2PC – summary {#saga-vs-2pc-heading}

2PC tries to keep the ACID model across a network boundary, and in practice that ends in blocking or an in-doubt state. A saga abandons ACID and accepts that the system is temporarily inconsistent and that semantic compensations restore consistency. Domain experts often find this model closer to how they think: a real-world process (order, payment, dispatch) runs as a sequence of steps with an explicit strategy for going back, not as one atomic commit.
:::

## 19.07 Service mesh, observability, operations {#ops}

Microservices are above all an **operational problem**, not a programming one. A team that moves from a monolith to ten services suddenly deals with things the operating system and the Symfony framework used to take care of: routing between processes, retries, circuit breaking, mTLS, distributed debugging, service discovery, centralized logs, rate limiting. Each of these has its own tool and cost, and together they form a stack that someone has to run.

Martin Fowler named the minimum as early as 2014 in the text *MicroservicePrerequisites*: rapid provisioning of environments, basic monitoring, and rapid application deployment, plus an organizational shift toward DevOps. According to Fowler, whoever lacks these capabilities should build them before letting microservices into production. The rest of the section translates this minimum into today's tools.

### Service mesh {#service-mesh-heading}

A service mesh (Istio, Linkerd, Consul Connect) is an infrastructure layer that handles the cross-cutting concerns of communication between services:

- **mTLS** – mutual authentication over TLS without manual certificate management.
- **Retry and circuit breaking** – automatic retries and opening the circuit after repeated failures.
- **Rate limiting** – protection against overload and abuse at the network layer.
- **Traffic shaping** – canary deploys, A/B testing with percentage routing, blue/green switching.
- **Observability** – latency, error rate, and throughput on every edge between services without instrumenting the application code.

A service mesh is usually implemented as a sidecar: next to the application container, each pod has a proxy (Envoy, linkerd-proxy) that intercepts all network traffic and applies mesh policies to it. The configuration is controlled through the control plane (istiod, linkerd-control).

**When to use a service mesh:** 10+ services, a multi-team organization, a requirement for mTLS without manual work, a need for advanced traffic management (canary, blue/green with percentage routing). **When not to:** 3–5 services, a small team, no Kubernetes. The operational overhead outweighs the benefits.

### Observability – three pillars {#observability-heading}

In a monolith, a combination of structured logs and metrics was enough. Microservices add a third pillar, distributed tracing. All three then have to be handled centrally:

- **Logs** – centralized log aggregation (ELK / Loki / CloudWatch). Every log line must carry `trace_id` and `service_name`; otherwise you cannot assemble the timeline of events across services.
- **Metrics** – Prometheus + Grafana, or a cloud equivalent (Datadog, New Relic). Standard metrics (RED – rate, errors, duration) per service and per endpoint.
- **Traces** – OpenTelemetry + Jaeger / Tempo / Honeycomb. One user request is traced across all services, and each hop has a span. Without this, debugging is practically impossible: five services and twenty logs in an incident do not add up to one timeline.

### Service discovery and deployment {#service-discovery-heading}

- **Service registry / discovery** – Consul, Kubernetes service / DNS, AWS Cloud Map. Services cannot rely on static IP addresses. They need a resolver that returns an instance's address at runtime.
- **Container orchestration** – Kubernetes is the de facto standard. Without it (or without an equivalent such as Nomad or ECS), you cannot realistically run more than a few services. Kubernetes itself is nontrivial, and running it is a specialization of its own.
- **CI/CD per service** – each service has its own pipeline, its own release schedule, its own rollback. A shared pipeline = a coordinated release = a distributed monolith.
- **Schema registry** – events through a broker (especially Kafka) need a schema registry (Confluent, AWS Glue) that versions their schema and checks compatibility.

### Contract testing {#contract-testing-heading}

The fourth symptom of a distributed monolith from section 19.04, that an end-to-end test requires all services, has an established answer: **consumer-driven contracts**. The consumer writes down what it expects from the provider (which fields, which types, which status codes), and a contract comes out of that. The provider then verifies it in its own pipeline, without a running consumer. The test suite stops needing the runtime of all N services and breaks up into N independent suites.

The best-known tool is Pact. Its PHP support is weaker than in Java or JavaScript, so wiring it up takes more work than in the languages the pattern comes from. A cheaper alternative is to keep the schema of integration events as a versioned artifact and check in CI that the payload from the publisher passes deserialization at every subscriber. The coverage is narrower, but it catches exactly the bug that hurts most in production. The general testing strategy is covered in the [chapter on testing](/testovani-ddd).

:::callout{type="warn"}
### Operational rule {#ops-pravidlo-heading}

If you do not have **everything** on this list (an orchestrator, centralized logging, distributed tracing, service discovery, CI/CD per service), a modular monolith is the more reasonable choice. Without observability, microservices are nothing more than separate Symfony applications calling each other without coordination.

The move from a modular monolith to microservices is primarily an **investment in the operational platform**, not an architectural refactoring. It makes sense only once the team has the capacity to build the platform, or a budget for managed services (EKS / GKE / AWS Fargate / Datadog).
:::

## 19.08 Symfony specifics – when and how {#symfony}

Symfony 8 serves both architectures, a modular monolith and microservices, without a fundamental change to the code in the domain layer. The difference lies in the **Messenger routing configuration**. Inside a monolith, events and commands go to a `sync` transport (a direct call) or to a local `async` transport (doctrine/redis) with a worker. Between services, they go to an outbox transport, from which a relay publishes them to RabbitMQ through an `amqp` transport.

### A modular monolith in Symfony {#symfony-monolith-heading}

In a monolith, all BCs live in the same Symfony process. Integration between them goes through Symfony Messenger with a `sync` transport, that is, inside the process and in one DI container. The publishing BC translates the domain event at the boundary into an integration event with primitives. A handler in the other BC receives it, maps it to **its own DTO**, and triggers a local command. Subscribing directly to another context's domain event would violate rule 3 from the [phparkitect configuration](#phparkitect-rules-heading). The boundary exists purely in code, enforced by phparkitect.

Integration through a port is cheaper still: the application layer of the publishing BC exposes an interface, and the consumer implements it. No HTTP and no broker. If you later split the BCs into services, the port stays the same; only an HTTP client or Messenger appears behind it.

### A microservice in Symfony {#symfony-microservice-heading}

In a microservices architecture, each BC is a separate Symfony application with its own `composer.json`, `config/`, `src/`, and database. Integration that reacts to state changes runs **asynchronously** (setting aside the synchronous queries and validations from section 19.05) through Symfony Messenger with an AMQP transport (RabbitMQ), combined with the [Outbox Pattern](/outbox-pattern) in the publisher and *Inbox idempotency* in the subscriber.

The rule: **the publisher and the subscriber do *not* share the PHP event class.** In ordering-svc, the publisher has its own classes: the domain `App\Ordering\Domain\Event\OrderPlaced` and the integration `OrderPlacedIntegrationEvent` built from it, from [PHP: the OrderPlacedIntegrationEvent integration event](/outbox-pattern#domain-event-heading) in the Outbox Pattern chapter. The subscriber in billing-svc has its own `App\Billing\Application\IntegrationEvent\OrderPlacedReceived`, a separate class filled from the deserialized AMQP payload. The reasons are in section 19.04 (a shared library with domain types = a distributed monolith).

:::callout{type="pattern"}
### YAML: Messenger config – publisher (ordering-svc) {#messenger-publisher-heading}

:::code{language="yaml" filename="ordering-svc/config/packages/messenger.yaml" highlights="49,50,51,52,53"}
# config/packages/messenger.yaml in ordering-svc
framework:
    messenger:
        # default bus for local commands inside the BC
        default_bus: command.bus

        transports:
            # local async transport for in-service commands
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                retry_strategy:
                    max_retries: 3
                    multiplier: 2

            # outbox transport for events between services
            # uses Doctrine so the event is written atomically with the domain write
            events_out:
                dsn: 'doctrine://default?queue_name=outbox_events'
                # A custom serializer, not symfony_serializer: the wire format is
                # part of the contract and must not copy the shape of the domain class.
                serializer: 'App\Ordering\Infrastructure\Messaging\OutboundEventSerializer'
                options:
                    queue_name: 'outbox_events'

            # AMQP transport where a custom relay publishes messages from the outbox
            amqp_out:
                dsn: '%env(AMQP_DSN)%'
                options:
                    exchange:
                        name: 'domain_events'
                        type: 'topic'
                        # Fallback for messages without an explicit key. The relay sets
                        # the actual routing key per message through AmqpStamp
                        # (e.g., new AmqpStamp('ordering.order_cancelled')).
                        # The routing key is the same slug as the event_type header
                        # filled by the serializer below: one vocabulary, not two.
                        default_publish_routing_key: 'ordering.order_placed'

        buses:
            command.bus:
                middleware:
                    - validation
                    - doctrine_transaction

            event.bus:
                default_middleware:
                    allow_no_handlers: true

        routing:
            # What gets routed is our OWN integration class, not the domain OrderPlaced
            # (which carries neither eventId nor the amount) and not a class shared with the subscriber.
            # The wire gets the agreed payload, assembled by OutboundEventSerializer.
            'App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent': events_out
:::
:::

The outbox transport writes the event to a table in the same DB transaction as the domain commit. Instead of a dedicated `outbox` table with the `OutboxMessage` entity from [PHP: the OutboxMessage Doctrine entity](/outbox-pattern#outbox-message-entity-heading) in the Outbox Pattern chapter, the table of the Doctrine transport (`messenger_messages`, queue `outbox_events`) serves as the outbox here. The principle is the same, but the schema belongs to Messenger. Messenger has no built-in relay between two transports, though, so messages do not flow from `events_out` to `amqp_out` on their own. The relay is custom code: a console command or a handler that reads records from the outbox table and publishes their payload to the AMQP transport. The implementation of the relay process, including polling and handling duplicates, is described in [Relay process – two variants](/outbox-pattern#relay) in the Outbox Pattern chapter.

The subscriber service has a mirror-image configuration: an AMQP transport for incoming messages, its own mapping to an integration event DTO, and a local command bus to trigger the reaction. The local transport is called plain `async` in both services, because each service has its own `messenger.yaml`. The monolith from the other chapters splits asynchronous messages into the `async_commands` and `async_events` transports.

:::callout{type="pattern"}
### YAML: Messenger config – subscriber (billing-svc) {#messenger-subscriber-heading}

:::code{language="yaml" filename="billing-svc/config/packages/messenger.yaml" highlights="25,26,27,28,29"}
# config/packages/messenger.yaml in billing-svc
framework:
    messenger:
        default_bus: command.bus

        # We do not throw failed messages away. They go to a dedicated transport
        # with the default serializer, where they can be inspected and replayed.
        failure_transport: failed_events

        transports:
            # AMQP transport for INPUT events
            # consumes messages from the 'domain_events' exchange
            events_in:
                dsn: '%env(AMQP_DSN)%'
                options:
                    exchange:
                        name: 'domain_events'
                        type: 'topic'
                    queues:
                        billing_ordering_events:
                            binding_keys:
                                - 'ordering.order_placed'
                                - 'ordering.order_cancelled'
                serializer: 'App\Billing\Infrastructure\Messaging\IntegrationEventSerializer'
                # The serializer above is decode-only. A retry on this transport would
                # send the envelope again through the same sender, that is, through encode(),
                # and would crash. Hence zero attempts and straight to the failure transport.
                retry_strategy:
                    max_retries: 0

            failed_events:
                dsn: 'doctrine://default?queue_name=failed_events'

            # local async for internal commands
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'

        buses:
            command.bus:
                middleware:
                    - validation
                    - doctrine_transaction

        # No routing block: routing determines where messages are SENT.
        # Receiving is handled by the worker `php bin/console messenger:consume events_in`;
        # the serializer above maps the payload to OUR own integration event DTO,
        # not to App\Ordering\Domain\Event\OrderPlaced.
        # Own DTO = own lifecycle, own validation, own version compat.
:::
:::

`IntegrationEventSerializer` is a custom serializer that maps the AMQP payload (typically JSON) to a specific integration event class. The subscriber decides by the `event_type` string in the header, not by the PHP type, and in doing so *fully decouples itself from the publisher at the code level*.

:::callout{type="pattern"}
### PHP: Integration event DTO in the subscriber {#integration-event-class-heading}

:::code{language="php" filename="billing-svc/src/Application/IntegrationEvent/OrderPlacedReceived.php"}
<?php

declare(strict_types=1);

namespace App\Billing\Application\IntegrationEvent;

/**
 * Subscriber-side integration event.
 *
 * An INDEPENDENT class. It is not App\Ordering\Domain\Event\OrderPlaced.
 * When the publisher adds a field to the payload, OUR IntegrationEvent
 * does not change until we rewrite the deserializer.
 *
 * That keeps the lifecycles of both services separate. The publisher can deploy
 * a new version of the domain without a simultaneous release of the subscriber.
 */
final readonly class OrderPlacedReceived
{
    public function __construct(
        public string $eventId,
        public string $occurredAt,
        public string $orderId,
        public string $customerId,
        public int $totalAmountCents,
        public string $currency,
    ) {}
}
:::
:::

Someone has to set that `event_type`, though. Messenger's built-in serializers do not send it.
The default `messenger.transport.native_php_serializer` sends the whole envelope as a serialized
PHP object without headers; only a PHP consumer with the same class can read it. The alternative
`messenger.transport.symfony_serializer` puts `type` with the full PHP class name into the headers
and derives the body from the class's properties, so every property rename changes the contract.
The consumer in this section expects an `event_type` header and fields including the currency,
so with either of them it gets `Missing event_type header`. The publisher therefore
needs its own serializer that translates the event into the agreed shape:

:::code{language="php" filename="ordering-svc/src/Infrastructure/Messaging/OutboundEventSerializer.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Messaging;

use App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

/**
 * Encode-only: converts an integration event to the agreed wire format.
 * The shape of the payload is part of the Published Language, not an implementation detail,
 * so it must not change along with the PHP class.
 */
final class OutboundEventSerializer implements SerializerInterface
{
    /** @param array<string, mixed> $encodedEnvelope */
    public function decode(array $encodedEnvelope): Envelope
    {
        throw new \LogicException('OutboundEventSerializer is encode-only.');
    }

    /** @return array<string, mixed> */
    public function encode(Envelope $envelope): array
    {
        $event = $envelope->getMessage();

        if (!$event instanceof OrderPlacedIntegrationEvent) {
            throw new \LogicException($event::class . ' has no agreed wire format.');
        }

        return [
            'body' => json_encode([
                'eventId'          => (string) $event->eventId,
                'occurredAt'       => $event->occurredAt->format(\DateTimeInterface::ATOM),
                'orderId'          => $event->orderId,
                'customerId'       => $event->customerId,
                'totalAmountCents' => $event->totalAmountCents,
                // The integration event does not carry a currency: the store in this book bills
                // in a single currency (placeWithItems() creates the items in CZK). It still goes
                // on the wire explicitly, so the receiver does not have to guess it.
                'currency'         => 'CZK',
            ], JSON_THROW_ON_ERROR),
            'headers' => ['event_type' => 'ordering.order_placed'],
        ];
    }
}
:::

The pair “own DTO plus a translation layer at the boundary” is the [Anti-Corruption Layer](/context-mapping#acl) from Context Mapping, only implemented through a serializer instead of a client class. The other relationships from the Context Map have an equally direct counterpart in a microservices architecture:

| Context Map relationship | Mechanism between services |
|---|---|
| Anti-Corruption Layer | Own integration event DTO and a serializer that translates the foreign payload into it |
| Open Host Service + Published Language | A public API or a published event schema with backward compatibility |
| Conformist | Taking over the publisher's schema unchanged, typically for reporting or a pass-through context without its own logic over the adopted data |
| Separate Ways | No integration – the data is acquired again, because translation would cost more |

:::code{language="php" filename="billing-svc/src/Infrastructure/Messaging/IntegrationEventSerializer.php" highlights="27,28,29,30"}
<?php

declare(strict_types=1);

namespace App\Billing\Infrastructure\Messaging;

use App\Billing\Application\IntegrationEvent\OrderCancelledReceived;
use App\Billing\Application\IntegrationEvent\OrderPlacedReceived;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

final readonly class IntegrationEventSerializer implements SerializerInterface
{
    /**
     * Mapping of the event_type header -> integration event class.
     * When the publisher adds a new event_type, we add a line here;
     * until we do, decoding fails.
     *
     * A decoding failure MUST be a MessageDecodingFailedException.
     * Since Symfony 8.1, the receiver sends the message with it along the regular
     * retry/failure path to the failure transport. On 8.0, AmqpReceiver only rejects it,
     * so it survives only in a dead-letter exchange configured on the queue.
     * Any other exception crashes the worker, the message stays unacked, and after a restart
     * it comes back again – an endless loop over a single faulty message.
     */
    private const TYPE_MAP = [
        'ordering.order_placed'    => OrderPlacedReceived::class,
        'ordering.order_cancelled' => OrderCancelledReceived::class,
    ];

    public function decode(array $encodedEnvelope): Envelope
    {
        $headers = $encodedEnvelope['headers'] ?? [];
        $eventType = $headers['event_type']
            ?? throw new MessageDecodingFailedException('Missing event_type header');

        $targetClass = self::TYPE_MAP[$eventType] ?? throw new MessageDecodingFailedException(
            sprintf('Unknown event_type: %s', $eventType)
        );

        try {
            $payload = json_decode($encodedEnvelope['body'], true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new MessageDecodingFailedException('Body is not valid JSON', 0, $e);
        }
        if (!is_array($payload)) {
            throw new MessageDecodingFailedException('Body is not a JSON object');
        }

        // Mapping the publisher's payload to our subscriber-side DTO.
        // Each event type carries different fields, hence the branching here. Defensive –
        // no fields from the payload that we would not use.
        try {
            $message = match ($targetClass) {
                OrderPlacedReceived::class => new OrderPlacedReceived(
                    eventId: $payload['eventId'],
                    occurredAt: $payload['occurredAt'],
                    orderId: $payload['orderId'],
                    customerId: $payload['customerId'],
                    totalAmountCents: $payload['totalAmountCents'],
                    currency: $payload['currency'] ?? 'CZK',
                ),
                OrderCancelledReceived::class => new OrderCancelledReceived(
                    eventId: $payload['eventId'],
                    occurredAt: $payload['occurredAt'],
                    orderId: $payload['orderId'],
                    reason: $payload['reason'] ?? null,
                ),
            };
        } catch (\TypeError|\ErrorException $e) {
            // A missing field arrives as null, a field of a different type does not pass
            // strict_types – both crash the DTO constructor with a TypeError.
            // ErrorException is added by Symfony's ErrorHandler in debug mode
            // from the “Undefined array key” warning. A faulty message, not a worker crash.
            throw new MessageDecodingFailedException(
                sprintf('Invalid payload for event_type %s', $eventType), 0, $e,
            );
        }

        return new Envelope($message);
    }

    public function encode(Envelope $envelope): array
    {
        // The subscriber does not encode – the publisher does that on its side.
        // Consequence for the configuration: a transport with this serializer must not have
        // a retry_strategy, because a retry sends the envelope back through encode().
        // Failures are therefore handled by failure_transport with the default serializer.
        throw new \LogicException('IntegrationEventSerializer is decode-only.');
    }
}
:::

The serializer is the only place in the subscriber that knows the publisher's format. A change of the payload on the publisher's side affects only this spot; the rest of the code works with its own class.

### The integration event handler {#symfony-handler-heading}

After deserialization, a regular Messenger handler takes over the message and converts it into a local command of its own BC:

:::code{language="php" filename="billing-svc/src/Application/Handler/OrderPlacedReceivedHandler.php"}
<?php

declare(strict_types=1);

namespace App\Billing\Application\Handler;

use App\Billing\Application\Command\CreateInvoiceForOrder;
use App\Billing\Application\IntegrationEvent\OrderPlacedReceived;
use App\Inbox\Application\InboxRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class OrderPlacedReceivedHandler
{
    // The consumer's name in the inbox; the pair (event_id, consumer) is unique.
    public const string CONSUMER = 'billing.create_invoice';

    public function __construct(
        private MessageBusInterface $commandBus,
        private InboxRepository $inbox,
    ) {}

    public function __invoke(OrderPlacedReceived $event): void
    {
        // A quick shortcut for obvious duplicates. It is not authoritative –
        // a parallel delivery can slip through between the check and the write.
        // Details in /outbox-pattern#inbox
        if ($this->inbox->isProcessed(Uuid::fromString($event->eventId), self::CONSUMER)) {
            return;
        }

        // The eventId travels into the command. The command handler writes the pair
        // (eventId, CONSUMER) to the inbox in the same transaction as the invoice;
        // the doctrine_transaction middleware on command.bus takes care of the transaction.
        // A unique index on (event_id, consumer) rejects a duplicate, and the whole
        // transaction is rolled back.
        try {
            $this->commandBus->dispatch(new CreateInvoiceForOrder(
                eventId: $event->eventId,
                orderId: $event->orderId,
                customerId: $event->customerId,
                amountCents: $event->totalAmountCents,
                currency: $event->currency,
            ));
        } catch (HandlerFailedException $e) {
            // Without this catch, a genuine duplicate ends up in the failed transport.
            // The rollback is correct, but the message needs to be acknowledged, not retried.
            foreach ($e->getWrappedExceptions() as $wrapped) {
                if (!$wrapped instanceof UniqueConstraintViolationException) {
                    throw $e;
                }
            }
        }
    }
}
:::

The pattern guarantees four properties:

- **No shared code between services** – billing-svc has no package in its `composer.json` that would define ordering-svc classes.
- **Payload versioning** – the publisher adds a field, and the subscriber ignores it until it needs it. No coordinated release is needed. Only a breaking change needs a new `event_type` (for example, `ordering.order_placed.v2`): a renamed or removed field, or a different meaning of a value.
- **Idempotence** – a duplicate delivery (a broker failover, a worker restart) has no effect. The *Inbox* table in billing-svc holds the processed pairs of `eventId` and consumer, with the same interface as in [Idempotent Inbox – the subscriber side](/outbox-pattern#inbox) in the Outbox Pattern chapter. The check in the integration event handler is only a shortcut for obvious duplicates; what is authoritative is the unique index on this pair and the inbox write in the same transaction as the domain change. A check separate from the write does not stop a parallel duplicate. The handler must, however, catch a rejected duplicate and acknowledge the message; otherwise it ends up in the failure transport even though the system behaved correctly.
- **Testability** – the handler is tested with `new OrderPlacedReceived(...)`, without a network stack.

### The economics of microservices in PHP {#php-ekonomika-heading}

The literature on microservices was written around long-running runtimes: the JVM, .NET, Node. PHP in classic php-fpm mode does the math differently, and several recommendations shift as a result. Books on microservices lack this part of the calculation, because their authors did not need it.

The application is *shared-nothing*: it bootstraps on every request and keeps neither an in-process cache nor a connection pool between requests. Each extracted service therefore pays its own bootstrap on its own request. On its own, that is a small thing, but it multiplies with the number of hops in the chain.

The behavior of a synchronous call matters more. Node or Go wait for a response with non-blocking I/O practically for free. A php-fpm child, by contrast, stays occupied for the whole round trip and serves no one else. The number of children is fixed, so a fan-out to three services consumes three times the caller's concurrency capacity. The “synchronous orchestration of everything over REST” anti-pattern from section 19.10 is therefore more expensive in PHP than in the environment the source literature comes from.

There are two ways to mitigate this:

- **Concurrent requests through `HttpClient`.** Symfony `HttpClient` streams responses, so three calls can be sent at once and awaited at the same time. Three serial `->getContent()` calls needlessly add up the latencies.
- **Worker modes.** FrankenPHP, RoadRunner, or Swoole keep the application in memory between requests. The bootstrap goes away, and the cost of a synchronous call drops. The price is that services with request-bound state must implement `Symfony\Contracts\Service\ResetInterface`; otherwise the state leaks into the next request.

A cheap deployment unit works in the opposite direction: there is nothing to compile, the JVM warm-up goes away, and an image builds in minutes. Technically, extracting a service is easier in PHP than in Java, so the cost lies almost entirely in operations. If anything, that strengthens the chapter's main thesis.

In Symfony, operations take a concrete form. Every service that consumes messages needs its own set of workers: `messenger:consume` under Supervisor or systemd, `--memory-limit` and `--time-limit` against growing memory consumption, and `messenger:stop-workers` in every deploy script. Five services mean five such configurations and five places where you can forget to restart the workers after a deploy. Messenger also offers two newer switches for operations: `--keepalive` prevents premature redelivery for long-running handlers, and `--fetch-size` (since Symfony 8.1) reduces the number of queries to the transport during batch processing.

## 19.09 Gradual migration from monolith to microservices {#migrace}

Most real systems do not start out as greenfield microservices. They start as a monolith that begins to hurt over time, and only then comes the question of which part to separate. The section builds on Newman's recommendation in *Building Microservices, 2nd ed.* to avoid rewriting everything at once (a **big-bang rewrite**). A big rewrite fails far more often than the team expects when planning.

### Strangler Fig Pattern {#strangler-fig-heading}

Strangler Fig (Martin Fowler, 2004; under this name since 2019) replaces a system piece by piece: a facade in front of the monolith redirects the traffic of individual Bounded Contexts to newly extracted services, and a rollback remains possible the whole time.

Fowler's current version of the text adds the concept of *transitional architecture*: the facade, the dual write, and the routing layer are temporary scaffolding that does not belong in the target state and is torn down after the migration. Whoever keeps it “just in case” is left with a permanently more complex topology than they need.

The full account of the pattern is in the [Migrating from CRUD to DDD](/migrace-z-crud#strangler-fig) chapter: the principle of coexistence of the old and new parts, the project structure, and a comparison with a direct rewrite. This section covers only what is specific to extraction into separate services: the order of the phases and the criteria for when to stop.

### Three migration phases in practice {#3-faze-heading}

A procedure for a Symfony team that has a monolith without enforced boundaries:

#### Phase 1: Modular monolith (3–12 months) {#faze-1-heading}

**Goal:** identify the Bounded Contexts and enforce their boundaries *inside* one deploy. Nothing is migrated anywhere – the structure is refactored.

- Run [Event Storming](/event-storming) or Domain Storytelling with domain experts. Identify the BCs.
- Reorganize `src/` into a `src/<BC>/` structure. Each BC has its own Domain / Application / Infrastructure.
- Introduce phparkitect rules and enforce them in CI. Without this step, the boundaries are fictional.
- Convert cross-BC integration to Domain Events + Symfony Messenger (sync transport for now).
- Identify schema ownership, that is, which table belongs to which BC. A table that belongs to two BCs means either a Shared Kernel (rarely) or a badly drawn boundary.

#### Phase 2: Strangler Fig – the first extraction (1–3 months for the first service) {#faze-2-heading}

**Goal:** pull the first BC out into a separate service. Choose the one with the strongest reason (typically a read-heavy module with a different load profile or a module with compliance isolation).

- Build a facade (a Symfony API gateway, nginx routing, AWS API Gateway) in front of the monolith.
- Build a new Symfony project as a separate service. Copy (never `git mv`) the code of the target BC from the monolith.
- Data migration: gradually replicate the target BC's tables into the new DB. A dual-write period follows, when both the monolith and the new service write. Switch read traffic over gradually. Dual-write is a deliberate exception here: the [Dual-write problem](/outbox-pattern#dual-write) section of the Outbox Pattern chapter describes it as a problem, because writing to two stores is not atomic. During a migration, it is tolerable as a controlled, time-limited state, with one store as the source of truth and with regular reconciliation that finds and fixes differences. Do not turn it into a permanent solution.
- Move cross-BC events to Messenger's AMQP transport. The subscriber has its own integration event DTO (section 19.08).
- Once things stabilize, delete the remains of the target BC from the monolith.

#### Phase 3: Iterate or stop {#faze-3-heading}

**Goal:** decide whether to continue with the next BC, or stop and live with a hybrid architecture (monolith + 1–2 services). A hybrid is a **full-fledged goal**, not a temporary phase. Many successful systems never reach a pure microservices architecture, because they have no reason to.

- Measure whether the first extraction met expectations (better scaling, faster releases, better ownership). If not, stop and analyze why.
- Continue with the next BC that has a clear justification.
- Invest continuously in the operational platform. Without it, each further extraction hurts productivity.

:::callout{type="anti"}
### Never: a big-bang rewrite {#migrace-warning-heading}

A greenfield rewrite with a planned switchover “in 18 months” usually ends with an unfinished new system next to an aging monolith. The typical course of this failure and the reasons it happens are covered in [Migrating from CRUD to DDD](/migrace-z-crud#big-bang-warning-heading).
:::

## 19.10 Anti-patterns in microservices and DDD {#antivzory}

The five most common anti-patterns when combining DDD and microservices, each with a concrete symptom and fix.

### 1. Microservices first (before identifying BCs) {#antivzor-1-heading}

**Symptom:** the team split the monolith into services before running Event Storming or Domain Storytelling. The service boundaries follow technical layers (auth-svc, user-svc, db-svc) or CRUD entities (order-svc, customer-svc, product-svc), not domain contexts.

**Consequence:** a domain process has to pass through five to ten services and runs into synchronous coupling everywhere. It is a distributed monolith by definition.

**Fix:** stop, identify the real BCs through Event Storming, and map the current services to the target BCs. It often turns out that three existing services belong to one BC. Merge them into a modular monolith, and only then decide whether the BC should get its own service.

### 2. A database shared across services {#antivzor-2-heading}

**Symptom:** service A and service B both read from (or even write to) the same tables. “Simple integration,” “atomicity,” “no time to do it right.”

**Consequence:** any schema change breaks every service that consumes the table. No service owns the data. Every database refactoring means a coordinated migration of all consumers.

**Fix:** split the data by BC. Replace cross-BC reads with an API call (sync) or replication through events (async, eventually consistent). No cross-BC join at the DB level. The canonical form of the anti-pattern with code samples is described in [Anti-Patterns and Common Mistakes](/anti-vzory#sdilena-databaze).

### 3. Synchronous orchestration of everything over REST {#antivzor-3-heading}

**Symptom:** every domain operation is a chain of sync HTTP calls. Handling an order: ordering calls payment, payment calls fraud-detection, fraud-detection calls ai-scoring, ai-scoring calls customer, ... One user request = 12 nested HTTP calls.

**Consequence:** latency adds up to seconds, availability multiplies, and outages trigger a retry storm.

**Fix:** apply the *async-first* rule (section 19.05). State changes through events, validation queries synchronously with a cache, no synchronous side effects (writes) across a service boundary. Use a [saga](/sagy-a-process-managery) to coordinate processes.

### 4. One deployment artifact for N services {#antivzor-4-heading}

**Symptom:** the CI/CD pipeline builds all services together. The release schedule is centralized (“we have a deployment train,” “release window on Tuesday”). A change in one service cannot be deployed without the others.

**Consequence:** all services must be compatible at every moment. Gradual rollout, feature toggles, and quick rollback are all impossible. A coupled deploy is the defining sign of a distributed monolith.

**Fix:** give each service its own pipeline, its own release cycle, and its own rollback. Cross-service compatibility is handled by schema versioning and by versioning integration events (the subscriber accepts both the older and the newer version).

### 5. Nano-services {#antivzor-5-heading}

**Symptom:** a service of 50 lines of code, with its own deploy and its own DB. The “single responsibility principle” applied to a deployment unit. A hundred services for a product with 30 engineers.

**Consequence:** a hundredfold operational overhead. Every service needs monitoring, alerts, CI/CD, a runtime, a knowledge base, an on-call rotation. A team of 30 people has 0.3 engineers per service. Nobody has deep ownership; everyone “maintains.”

**Fix:** aggregate closely related services into one, typically by merging them into the BC they belong to. “Microservice” means an *independently deployable unit*, not a “small service.” Size is secondary. In *Building Microservices, 2nd ed.*, Sam Newman bases service boundaries on information hiding, coupling, and cohesion, that is, on the domain, not on technical gymnastics.

A more general analysis of anti-patterns in DDD (not only in microservices) is in the [Anti-Patterns and Common Mistakes](/anti-vzory) chapter.

## 19.11 Summary {#summary}

A Bounded Context is a **logical boundary of the model**, a microservice a **physical boundary of deployment**. The mapping between them is 1:1, 1:N, or N:1, and the “BC = microservice” slogan serves only as a starting hypothesis.

The chapter carries a single decision: where the boundary between processes runs.
For a team of up to thirty people, a modular monolith guards it most cheaply. In code, phparkitect enforces the dependency rules between BCs
for a fraction of the operational complexity. A BC deserves a separate service
when it meets at least four conditions from section 19.02: its own stream-aligned team, its own data,
an independent release cycle, different scaling needs, a different stack, compliance isolation.
Three or fewer means staying in the monolith.

Once the boundary runs across the network, three rules hold it. Data has one owner:
one schema with two writers is a defect, and a query across the boundary is handled by
API composition, a read model fed by events, or an analytical store. Communication is
async-first. Sync remains only for queries in the request flow and blocking validations, because
tight temporal coupling takes away exactly what microservices were created for. And consistency
between services is ensured by a [saga with compensations](/sagy-a-process-managery), not by 2PC, which
is not usable in this stack.

Symfony Messenger serves both worlds: a sync transport inside the monolith, an AMQP transport
with the Outbox between services. One rule cannot be broken: the publisher and the subscriber
do not share the PHP event class; the subscriber has its own integration event DTO. A shared library
with domain types is among the symptoms of a distributed monolith from section 19.04, just like a shared
database and synchronous calls everywhere. And a distributed monolith is worse than the monolith
you started with.

The way out of a monolith goes through Strangler Fig: one BC after another, with a facade and with a period of concurrent writes in which one store remains the source of truth ([phase 2](#faze-2-heading)).
A big-bang rewrite usually fails. And if you do not have an orchestrator, distributed tracing, service
discovery, and CI/CD per service, the answer to the boundary question is a modular monolith anyway.

## 19.12 Further reading {#further-reading}

- [Sam Newman – *Building Microservices, 2nd ed.* (O'Reilly, 2021)](https://samnewman.io/books/building_microservices_2nd_edition/). The canonical book on microservices. Chapter 1 for the monolith as the default choice, chapters 1–2 for service boundaries, chapter 3 for migration, chapters 4–6 for integration.
- [Chris Richardson – *Microservices Patterns* (Manning, 2018)](https://microservices.io/book). A practical book full of concrete patterns. Chapter 2 (decomposition by business capabilities and subdomains), chapter 3 (interprocess communication), chapter 4 (sagas), chapter 13 (refactoring a monolith).
- [Vaughn Vernon – *Implementing Domain-Driven Design* (Addison-Wesley, 2013)](https://www.amazon.com/Implementing-Domain-Driven-Design-Vaughn-Vernon/dp/0321834577). Chapter 2 for the Bounded Context as a linguistic boundary, chapter 3 for Context Maps, chapter 8 for Domain Events across BCs.
- [James Lewis & Martin Fowler – *Microservices* (2014)](https://martinfowler.com/articles/microservices.html). The text that established the term. Nine characteristics of the architecture and the phrase about the “natural correlation” between a service boundary and a context boundary, from which the slogan examined in section 19.01 arose.
- [Martin Fowler – *MonolithFirst* (2015)](https://martinfowler.com/bliki/MonolithFirst.html). A short essay that formulated the recommendation not to start a greenfield project with microservices.
- [Stefan Tilkov – *Don't start with a monolith* (2015)](https://martinfowler.com/articles/dont-start-monolith.html). The counter-position, published on Fowler's own site six days after *MonolithFirst*. Read both, not only one.
- [Zhamak Dehghani – *How to break a Monolith into Microservices* (2018)](https://martinfowler.com/articles/break-monolith-into-microservices.html). The motto “macro first, then micro” and the most common migration mistake: building a new service and not removing the original path in the monolith.
- [Martin Fowler – *What do you mean by “Event-Driven”?* (2017)](https://martinfowler.com/articles/201701-event-driven.html). Event notification, event-carried state transfer, event sourcing, and CQRS as four different things under one name.
- [Werner Vogels – *Monoliths are not dinosaurs* (2023)](https://www.allthingsdistributed.com/2023/05/monoliths-are-not-dinosaurs.html). A frame for the Prime Video case: architecture is revisited with every order-of-magnitude growth.
- [Martin Fowler – *Strangler Fig Application* (2004, renamed 2019)](https://martinfowler.com/bliki/StranglerFigApplication.html). The original description of the migration strategy, applicable to any legacy system. The current version of the text adds *transitional architecture*, the temporary scaffolding that is torn down after the migration.
- [Matthew Skelton & Manuel Pais – *Team Topologies* (IT Revolution, 2019)](https://www.amazon.com/Team-Topologies-Organizing-Business-Technology/dp/1942788819). Stream-aligned teams, enabling teams, complicated-subsystem teams, platform teams. The key to microservices making sense organizationally.
- [Martin Fowler – *Microservice Trade-Offs* (2015)](https://martinfowler.com/articles/microservice-trade-offs.html). What you gain and what you lose.

:::faq{}
- question: What is the right size for one microservice?
  answer: 'Size is not the primary criterion; independent deployability is. A microservice is the right size when one stream-aligned team can change, deploy, and run it on its own. That can be 500 lines of code or 50,000. In <em>Building Microservices, 2nd ed.</em>, Sam Newman recommends that size follow from the domain (one Bounded Context or a logical part of one), not from a technical ideal of a “small service.” Details in the <a href="#bc-jedna-service">When 1 BC = 1 service (target state) section</a> and in the <a href="#antivzor-5-heading">nano-services</a> anti-pattern.'
- question: Can I have 2 Bounded Contexts in one microservice?
  answer: 'Yes, and it is often the right decision. That is the definition of a <strong>modular monolith</strong> or a small “micro-monolith.” If two BCs share a stream-aligned team and similar scaling needs, running them as two separate services is overhead without benefit. The main condition: the boundary between the BCs <em>inside</em> the service must be enforced by code (typically by phparkitect rules). If the boundaries are bypassed, you have an unstructured monolith, not a modular monolith. Details in the <a href="#modular-monolith">When to choose a modular monolith section</a>.'
- question: When should you move from a monolith to microservices?
  answer: 'When you have a specific pain that microservices actually solve: typically different scaling needs of one module, different compliance regimes, or organizational separation (different stream-aligned teams with different release cycles). Without a specific pain, the move brings only operational complexity. The procedure always goes through Strangler Fig (gradual extraction of one BC at a time), never a big-bang rewrite. Details in the <a href="#migrace">Gradual migration from monolith to microservices section</a>.'
- question: What is a BFF (Backend For Frontend), and where does it belong in DDD?
  answer: 'A BFF is a pattern in which each frontend (web, mobile, partner API) has its <em>own</em> backend aggregator that calls downstream microservices and assembles a view model tailored exactly to that client. In DDD terminology, a BFF is a downstream consumer of the services it calls: it uses their <a href="/context-mapping#ohs">Open Host Service</a> and <a href="/context-mapping#published-language">Published Language</a> and builds an Anti-Corruption Layer against their models. It is not an OHS itself. An OHS is a protocol open to all consumers, whereas a BFF serves a single client. It carries no domain logic; it is an integration layer with its own model of screens, which can be treated as a separate context (typically “Web Frontend”).'
- question: GraphQL Federation as a replacement for microservices integration?
  answer: 'GraphQL Federation lets several services expose their part of the schema and lets a gateway (Apollo Router) merge them into one schema from the client''s point of view. For <em>read</em> operations across microservices, it shields the client from the physical split. For <em>write</em> operations, federation does not solve distributed transactions; you still need a <a href="/sagy-a-process-managery">saga</a>. Federation therefore fits as a facade for reads, not as a replacement for an event-driven architecture.'
- question: Which service owns customer data across BCs?
  answer: 'No “central” Customer service. Each Bounded Context has its own view of the customer that matches its language and context. Ordering sees <code>Customer</code> as a delivery address and a payment preference, Billing as an invoicing party with a VAT ID, Support as an entity with a ticket history. The same <code>customerId</code>, different models. In the bliki entry <em>BoundedContext</em> (2014), Martin Fowler uses the term <em>polysemic concept</em> for this situation: one concept with a different meaning in each context and with an explicit mapping between them. If you decide to designate one BC as the “source of truth” for customer identity, the other BCs take only the <code>customerId</code> from it and model their own attributes themselves. Details in <a href="/context-mapping">Bounded Context and Context Mapping</a>.'
:::
