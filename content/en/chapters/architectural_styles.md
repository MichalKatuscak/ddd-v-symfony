---
route: architectural_styles
path: /en/architectural-styles
title: Architectural Styles
page_title: "Hexagonal vs. Onion vs. Clean Architecture | DDD Symfony"
meta_description: "Layered, Hexagonal, Onion, or Clean Architecture? When to choose which style for DDD in Symfony and how the choice shapes the project structure."
meta_keywords: "Hexagonal Architecture, Ports and Adapters, Onion Architecture, Clean Architecture, Layered Architecture, Vertical Slice, DDD, Symfony, Cockburn, Palermo, Martin, Dependency Rule"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-11-22
breadcrumb_name: Architectural Styles
schema_type: TechArticle
schema_headline: "Architectural Styles: Hexagonal, Onion, and Clean – Which One to Choose"
chapter_number: "09"
category: Architecture
deck: "DDD says <em>what</em> to model. An architectural style says <em>where</em> it belongs in the code. The chapter compares layered architecture, Hexagonal (Cockburn), Onion (Palermo), Clean (Martin), and Vertical Slice, and shows which of them to choose in Symfony 8."
reading_time: 45
difficulty: 3
github_examples: null
---

When a team says “we're moving to DDD,” it usually means two things: *we will model the domain better* and *we will rearrange the directory structure*. The two decisions are in fact **orthogonal**, that is, independent of each other. Domain-Driven Design is a modeling technique; an architectural style determines how the code is organized and which way the dependencies point. DDD works in a layered architecture, in Hexagonal, Onion, Clean, and Vertical Slice alike. The reverse holds too: a hexagonal architecture built on top of an anemic CRUD model has nothing to do with DDD.

What follows is a comparison of four layer-based styles (Layered, Hexagonal, Onion, Clean) and a fifth, feature-oriented one, Vertical Slice, including what each looks like in Symfony 8. No winner comes out of it, because every style has a context in which it pays off. The decision criteria are more useful, and so are the anti-patterns that turn good theory into bad code.

## 09.01 Why an architectural style is not the same as DDD {#proc-styl}

Confusion in the DDD literature most often comes from mixing up two independent decisions. The first is the **modeling technique**: will we use aggregates, value objects, domain events, Ubiquitous Language, and Bounded Contexts? Or will we stay with procedural CRUD, where a controller reads from the database, validates the data, and writes it back? The second is **code organization**: split the project by technical layers, through ports and adapters, into concentric rings, or by feature?

The two decisions can be combined freely. There are projects with a pure CRUD model in a Hexagonal architecture (ports separate HTTP from the database, but inside sits an anemic table row). Elsewhere, rich DDD aggregates live in a classic layered structure (Doctrine entities in the `src/Entity` directory, but with methods such as `$order->confirm()` and `$order->cancel()`, and invariants checked in the constructor). An architectural style affects *testability and composition*; it does not touch the modeling method.

:::callout{type="note"}
### Two orthogonal axes of decision

When designing a project, it helps to keep the two questions apart:

- **The modeling axis** – from CRUD/Transaction Script through the Anemic Domain Model to a rich DDD model (aggregates, value objects, domain events, invariants).
- **The structural axis** – from a simple Layered structure through Hexagonal/Onion/Clean with explicit dependency inversion all the way to Vertical Slice with feature-first organization.

Moving along one axis does not mean moving along the other. Switching to Hexagonal alone will not repair a *badly modeled domain*. DDD, in turn, will not fix *poor isolation from infrastructure* if the entities stay tightly coupled to Doctrine.
:::

In his original book *Domain-Driven Design* (2003) [[1]](https://www.domainlanguage.com/ddd/), Eric Evans devotes only one short chapter to layered architecture. The weight of the book lies in modeling. The layers in it protect the model from technical details; they are not a goal in themselves. Later authors (Vernon, Khononov, Millett & Tune) show DDD in layered, hexagonal, and feature-first styles. All of them work, provided the domain model inside has real substance.

No architectural style helps a trivial domain (CRUD over a few tables, no invariants, no state transitions), because there is nothing to protect. A rich domain that you do not separate from the framework (direct calls to the `EntityManager`, Symfony Request/Response objects, external HTTP clients) produces code that looks “clean” at first glance. Without the whole infrastructure, however, it cannot be tested.

The styles are ordered from the simplest to the most complex; each one comes with its Symfony form, suitable and unsuitable uses, and its most common anti-pattern.

## 09.02 Layered (classic layered architecture) {#layered}

In *Patterns of Enterprise Application Architecture* (2002) [[2]](https://martinfowler.com/eaaCatalog/), Martin Fowler works with three main layers: Presentation, Domain (domain logic), and Data Source. In *Domain-Driven Design* (2003), Eric Evans works with four layers: User Interface (Presentation), Application, Domain, and Infrastructure. He insists on the rule that **a layer may depend only on the layers below it**, never upward. Later DDD literature adopted this division.

### The four standard layers {#layered-vrstvy-heading}

- **Presentation Layer** – interaction with the outside world (HTTP controllers, CLI commands, GraphQL resolvers). In Symfony, these are the classes in `src/Controller/`.
- **Application Layer** – use case orchestration, transactions, DTO mapping. Thin classes, no domain logic; that lives in the domain. In Symfony, they usually sit in `src/Service/` or `src/Application/`.
- **Domain Layer** – aggregates, entities, value objects, domain services, repository *interfaces*. No dependencies on the framework. In Symfony, usually `src/Entity/` + `src/Domain/`.
- **Infrastructure Layer** – Doctrine repository implementations, email gateways, HTTP clients, Messenger transports. In Symfony, `src/Repository/` + `src/Infrastructure/`.

The structures later in the chapter work with only three directories (`Domain/`, `Application/`, `Infrastructure/`) and place controllers in the infrastructure. That is how Matthias Noback described the layers for PHP, and the convention caught on. Of Evans's four layers, UI thereby merges with infrastructure; the rule about the direction of dependencies stays unchanged.

### A typical Symfony structure {#layered-symfony-heading}

:::code{language="bash" filename="src/ (Symfony Layered convention)"}
src/
├── Controller/                      # Presentation
│   ├── OrderController.php
│   └── CustomerController.php
├── Service/                          # Application
│   ├── OrderService.php
│   └── CustomerService.php
├── Entity/                           # Domain (with Doctrine attributes → leak)
│   ├── Order.php
│   ├── OrderLine.php
│   └── Customer.php
├── Repository/                       # Infrastructure
│   ├── OrderRepository.php
│   └── CustomerRepository.php
└── Form/                             # Presentation (input)
    └── OrderType.php
:::

The `Controller/`, `Entity/`, and `Repository/` directories match the default *Symfony skeleton*. MakerBundle fills them: `make:controller` creates a controller, `make:entity` an entity together with its repository, `make:form` a form. A junior team finds its way around the structure without explanation. Every file has its place, and a new use case means a controller, a service, an entity, and a repository.

### An example domain entity in layered DDD {#layered-priklad-heading}

:::code{language="php" filename="src/Entity/Order.php" highlights="10,12,13,16,17,20,23,49,50"}
<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'orders')]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 32)]
    private string $status = 'draft';

    #[ORM\OneToMany(mappedBy: 'order', targetEntity: OrderLine::class, cascade: ['persist'])]
    private Collection $lines;

    public function __construct(string $id)
    {
        $this->id = $id;
        // Without initialization, the first access to the collection fails with
        // "Typed property must not be accessed before initialization".
        $this->lines = new ArrayCollection();
    }

    public function id(): string
    {
        return $this->id;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function confirm(): void
    {
        if ($this->status !== 'draft') {
            throw new \DomainException('Only draft orders can be confirmed.');
        }
        if ($this->lines->isEmpty()) {
            throw new \DomainException('Cannot confirm an empty order.');
        }
        $this->status = 'confirmed';
    }

    public function cancel(): void
    {
        if ($this->status === 'shipped') {
            throw new \DomainException('Cannot cancel a shipped order.');
        }
        $this->status = 'cancelled';
    }
}
:::

The `Order` class has rich behavior (`confirm()`, `cancel()`) and checks invariants, which is solid DDD modeling. Through the `#[ORM\Entity]` and `#[ORM\Column]` attributes, however, it **depends on Doctrine ORM**. The rule “an empty order cannot be confirmed” thus lives in domain code that *knows* it is stored through Doctrine. From the point of view of **Hexagonal/Onion architecture**, this is a *domain leak*: the domain class imports a library from Infrastructure and carries its metadata. Layered accepts this compromise pragmatically, and the book treats it as the default choice (discussed in the [Implementation in Symfony 8](/implementace-v-symfony) chapter). Hexagonal insists on separation through the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern). The bare `\DomainException` stands here in the same spirit. The rest of the book uses named exceptions such as `InvalidOrderStateTransitionException`; the Layered example stays with the shortcut to show what the style actually requires and what it does not.

### When Layered fits {#layered-kdy-heading}

Layered pays off where predictability is worth more than isolation. For a junior team, the Symfony skeleton and the `make:*` commands provide a structure it does not have to invent. In an application with ten to fifty endpoints, an investment in ports and adapters does not pay back. If the product has a short horizon (MVP, prototype, internal tool), vendor lock-in to Doctrine is a theoretical risk, because the migration never comes. For a team fluent in Symfony, an extra layer would only slow the work down without solving any of its real problems.

### When Layered stops being enough {#layered-kdy-ne-heading}

- **The domain model needs tests without a database.** Tests through Doctrine fixtures are slow and brittle.
- **You plan to replace the persistence layer** (e.g., PostgreSQL → DynamoDB, or Doctrine → hand-written SQL). Removing the Doctrine attributes from the entities then means an extensive migration.
- **Domain rules need to live in one place.** In the layered model, they tend to scatter across controllers, the service layer, and entities.
- **The application has several input channels** (HTTP API, CLI, message queue, GraphQL). An Application Service written around the HTTP Request object fits CLI input badly.

### A typical Layered controller in Symfony {#layered-controller-heading}

Orchestration code in a Layered architecture: the controller loads a Doctrine entity from the repository and passes it to an Application Service, which calls the domain method and flushes the changes. No ports, no DTO mappers, and no explicit interfaces between layers.

:::code{language="php" filename="src/Controller/OrderController.php"}
<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\OrderRepository;
use App\Service\OrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class OrderController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $repository,
        private readonly OrderService $service,
    ) {
    }

    #[Route('/orders/{id}/confirm', methods: ['POST'])]
    public function confirm(string $id): JsonResponse
    {
        $order = $this->repository->find($id);
        if ($order === null) {
            throw $this->createNotFoundException("Order {$id} not found.");
        }

        $this->service->confirm($order);

        return new JsonResponse(['status' => $order->status()]);
    }
}
:::

The code is readable, short, and typical for Symfony. You pay the price in tests. You test `OrderController::confirm()` either through `WebTestCase` with a full application boot, or with mocks of both `OrderRepository` and `OrderService`. In a Hexagonal structure, calling the use case without the controller is enough.

:::callout{type="warn"}
### Anti-pattern: Anemic Domain Model {#layered-anti-heading}

The typical risk of a Layered architecture: the *Entity* degenerates into a structure for Doctrine with getters and setters and no logic. The logic moves into the *Service* layer, and giant `OrderService` classes with dozens of methods appear. Martin Fowler popularized this anti-pattern under the name [Anemic Domain Model](https://martinfowler.com/bliki/AnemicDomainModel.html) back in 2003, and the DDD literature agrees in rejecting it. Details in the [Anti-Patterns and Common Mistakes](/anti-vzory) chapter.

The symptom: the `Order` class has only `$status`, `setStatus()`, and `getStatus()`, but nowhere is there a check whether the transition from “draft” to “confirmed” is valid. Instead, `OrderService::confirmOrder()` contains: `if ($order->getStatus() !== 'draft') { throw …; } $order->setStatus('confirmed');`. The model has turned into a database table in PHP.
:::

## 09.03 Hexagonal Architecture (Ports & Adapters, Cockburn 2005) {#hexagonal}

In the classic three-layer structure (UI / Logic / Database), tests of application logic necessarily went either through the UI or through the database. That bothered Alistair Cockburn, and in 2005, in the article *Hexagonal Architecture (Ports and Adapters)* [[3]](https://alistair.cockburn.us/hexagonal-architecture/), he proposed a different arrangement. In it, the application core (the domain) communicates with the outside world exclusively through well-defined **ports** (interfaces). Concrete technologies (HTTP, SQL, email, message queues) implement these ports as **adapters**.

The number six in the hexagon means nothing. Cockburn chose it so that whoever draws the diagram has enough room around the core for ports and adapters and is not bound by a one-dimensional layered scheme [[3]](https://alistair.cockburn.us/hexagonal-architecture/). An octagon or a triangle would have served equally well.

Since 2024, the pattern also has a book: *Hexagonal Architecture Explained*, which Cockburn wrote with Juan Manuel Garrido de Paz. Among other things, the book was a response to interpretations that had drifted from the original.

### Two types of ports {#hexagonal-typy-portu-heading}

- **Driving (inbound, primary) port** – what the application *can do*. It defines how the outside world calls the domain. In DDD terms, it corresponds to an *Application Service* or *Use Case* interface. Examples: `ForPlacingOrders`, `ForCancellingOrders`, `ForGettingOrderHistory`. The *For* prefix follows Cockburn's convention: a port is named after the purpose of the conversation. Thanks to it, the port names do not collide with the `PlaceOrder` command from the [CQRS](/cqrs) chapter.
- **Driven (outbound, secondary) port** – what the application *needs*. It defines the interface for external dependencies. In DDD, these are repository interfaces, gateways to external systems, and domain event publishers. Examples: `OrderRepository`, `EmailSender`, `EventPublisher`.

Adapters implement ports: a **driving adapter** (Symfony controller, CLI command, Messenger handler) calls an inbound port; a **driven adapter** (Doctrine repository, SMTP mailer, RabbitMQ publisher) implements an outbound port. The domain itself knows no adapter and no concrete technology.

### How many ports make sense {#hexagonal-granularita-heading}

In the original, a port is not a synonym for the interface of a single dependency. Cockburn defines it as a “purposeful conversation,” a thematic channel into which several adapters for different technologies typically plug [[3]](https://alistair.cockburn.us/hexagonal-architecture/). On their number, he adds that the extreme variant “a port for every use case” leads to hundreds of ports in a larger application. He himself leans toward two to four. In his sample system, he names four: the weather data feed, the administrator, notifications to subscribers, and the subscriber database.

PHP practice goes a different way. Repositories, mailers, and event publishers each get their own interface, one to one, because that matches how autowiring and test doubles are written in Symfony. The rest of this guide uses this finer granularity too. It is not Cockburn's definition, though: for him, one port covers the whole conversation, which PHP practice splits into several interfaces.

One boundary holds in both readings. In a 2020 interview, Cockburn names as the main mistake in practice “one technology per port, or a port per technology” [[4]](https://jmgarridopaz.github.io/content/interviewalistair.html). This defeats the purpose of a port, which is replacing the technology without changing the core. A `RedisOrderCache` interface violates the pattern; `OrderCache` with a Redis adapter and an in-memory adapter for tests does not.

The mechanism beneath ports was named **Configurable Dependency** by Gerard Meszaros in a 2011 conversation with Cockburn. The concrete implementation of such a dependency is decided only when the application is assembled from the outside [[4]](https://jmgarridopaz.github.io/content/interviewalistair.html). In Symfony, the Service Container plays this role.

### A Symfony structure following Hexagonal {#hexagonal-symfony-heading}

:::code{language="bash" filename="src/ (Symfony Hexagonal structure)"}
src/
├── Ordering/                           # Bounded Context
│   ├── Domain/                         # Domain core (no framework deps)
│   │   ├── Model/
│   │   │   ├── Order.php               # Aggregate Root – PLAIN PHP
│   │   │   └── OrderLine.php
│   │   ├── ValueObject/
│   │   │   └── OrderId.php
│   │   ├── Event/
│   │   │   └── OrderConfirmed.php
│   │   └── Port/                       # Outbound ports (interfaces)
│   │       ├── OrderRepository.php
│   │       └── EventPublisher.php
│   ├── Application/                    # Inbound ports + use cases
│   │   ├── UseCase/
│   │   │   ├── ForPlacingOrders.php    # Inbound port (interface)
│   │   │   └── PlaceOrderHandler.php   # Use case implementation
│   │   └── Dto/
│   │       └── PlaceOrderInput.php
│   └── Infrastructure/                 # Adapters (driving + driven)
│       ├── Http/                       # Driving adapter
│       │   └── PlaceOrderController.php
│       ├── Cli/                        # Driving adapter
│       │   └── PlaceOrderCommand.php
│       └── Persistence/                # Driven adapter
│           ├── DoctrineOrderRepository.php
│           ├── OrderMapper.php         # Translation domain ↔ ORM
│           └── OrderOrmEntity.php      # Doctrine entity for persistence
└── SharedKernel/
    └── Domain/
        └── DomainException.php
:::

The structure implies the following:

- The `Domain/` directory contains no imports from Doctrine, Twig, or any other library, only plain PHP and its own types. The only part of Symfony allowed is the `Symfony\Component\Uid` component, through which `OrderId::generate()` creates the identity.
- The repository interface (`OrderRepository`) lives in `Domain/Port/`; its implementation (`DoctrineOrderRepository`) lives in `Infrastructure/Persistence/`. The domain depends on the interface, the infrastructure implements it.
- The domain entity (`Order`) **is not a Doctrine entity**. Mapping is handled by a separate `OrderOrmEntity` + mapper (the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern)), so the domain stays clean. *Note: Hexagonal Architecture insists on this separation. The more pragmatic approach, which the rest of the guide uses as the default, allows attributes directly on the aggregate (see the [mapping decision](/implementace-v-symfony#mapping-volba-heading)).*
- Input into the application passes through an *inbound port* (`ForPlacingOrders`). The HTTP controller and the CLI command do not depend on the domain directly, but on this port.

You will not find the split of the core into `Domain/` and `Application/` in the original. Cockburn describes only the inside and the outside of the hexagon; according to Garrido de Paz, the division into an application layer and a domain layer is a DDD topic, not a topic of hexagonal architecture [[4]](https://jmgarridopaz.github.io/content/interviewalistair.html). The structure above is therefore a composition of two patterns, not one.

### Example: an outbound port and its adapter {#hexagonal-priklad-heading}

:::code{language="php" filename="src/Ordering/Domain/Port/OrderRepository.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Port;

use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;

// Port/ is the hexagonal name for the directory the rest of the book calls Repository/.
interface OrderRepository
{
    /** @throws OrderNotFoundException */
    public function get(OrderId $id): Order;

    public function save(Order $order): void;

    // A customer's list of orders does not belong here: screens are served
    // by a read model (CQRS chapter), the repository loads the aggregate for a change.
}
:::

:::code{language="php" filename="src/Ordering/Infrastructure/Persistence/DoctrineOrderRepository.php" highlights="13,17,23,24,26,39,40"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Persistence;

use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Port\OrderRepository;
use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OrderMapper $mapper,
    ) {
    }

    public function get(OrderId $id): Order
    {
        $orm = $this->em->find(OrderOrmEntity::class, $id->value)
            ?? throw OrderNotFoundException::withId($id);

        return $this->mapper->toDomain($orm);
    }

    public function save(Order $order): void
    {
        // The example covers insert. On update, a real implementation first
        // finds the existing OrderOrmEntity via find() and overwrites its fields –
        // persist() of a new instance would end in a primary key collision.
        //
        // The flush is here because the controller calls the port directly. Once
        // commands go through a command bus with the doctrine_transaction middleware,
        // that middleware owns the transaction and the flush disappears from here.
        // Without one or the other, the API returns 201 and nothing stays in the database.
        $orm = $this->mapper->toOrm($order);
        $this->em->persist($orm);
        $this->em->flush();
    }
}
:::

The domain class `Order` is plain PHP without a single Doctrine attribute. `OrderOrmEntity` is a separate persistence class with Doctrine mapping, and `OrderMapper` translates between the two. The price is a duplicate class and hand-written mapping. In return, the domain model can be tested in memory without a database, and a change of the persistence layer does not affect it.

### Example: an inbound port and its HTTP adapter {#hexagonal-inbound-heading}

A driving (inbound) port defines what the application can do. In DDD terms, it is the contract of an Application Service. In Symfony 8, it usually maps to a CQRS command/query handler (covered in detail in the [CQRS](/cqrs) chapter) dispatched through a Messenger bus. The port can also be written explicitly as an interface with a single handler as its implementation.

:::code{language="php" filename="src/Ordering/Application/UseCase/ForPlacingOrders.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\UseCase;

use App\Ordering\Application\Dto\PlaceOrderInput;
use App\Ordering\Application\Dto\PlaceOrderOutput;

/**
 * Inbound port (driving) – the contract of the application capability
 * “place an order”. The HTTP adapter, the CLI command, and tests
 * all call through this port; the concrete implementation is in the handler.
 */
interface ForPlacingOrders
{
    public function handle(PlaceOrderInput $input): PlaceOrderOutput;
}
:::

Both DTOs are ordinary immutable structures without behavior. With them, the port delimits what goes in and what comes out:

:::code{language="php" filename="src/Ordering/Application/Dto/PlaceOrderInput.php + PlaceOrderOutput.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\Dto;

final readonly class PlaceOrderInput
{
    /** @param list<array{productId: string, quantity: int, unitPriceInCents: int}> $items */
    public function __construct(
        public string $customerId,
        public array $items,
    ) {}
}

final readonly class PlaceOrderOutput
{
    public function __construct(
        public string $orderId,
        public string $status,
    ) {}
}
:::

The HTTP adapter does not know the concrete handler class, only the port interface. The container binds the port to the implementation (see the [Symfony Service Container and autowiring](#hexagonal-symfony-di-heading) section below). In tests, the handler can therefore be swapped for a fake without the whole application layer.

:::code{language="php" filename="src/Ordering/Infrastructure/Http/PlaceOrderController.php" highlights="8,16,30"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Http;

use App\Ordering\Application\Dto\PlaceOrderInput;
use App\Ordering\Application\UseCase\ForPlacingOrders;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class PlaceOrderController
{
    public function __construct(
        private readonly ForPlacingOrders $useCase,
    ) {
    }

    #[Route('/api/orders', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true, flags: JSON_THROW_ON_ERROR);

        $input = new PlaceOrderInput(
            customerId: $payload['customerId'],
            items: $payload['items'],
        );

        $output = $this->useCase->handle($input);

        return new JsonResponse([
            'orderId' => $output->orderId,
            'status' => $output->status,
        ], 201);
    }
}
:::

### Symfony Service Container and autowiring {#hexagonal-symfony-di-heading}

Symfony autowiring fills in dependencies by type. For interfaces, the container manages on its own if, while loading `services.yaml`, it discovers an interface and exactly one implementation of it. It then [creates the alias automatically](https://symfony.com/doc/current/service_container/autowiring.html). In the hexagonal structure above, both `OrderRepository` and `DoctrineOrderRepository` lie under `src/`, so a type-hint on the port works without a single line of configuration.

A manual **alias** is needed in two situations. Either there is more than one implementation, or the directory with the interface or the implementation does not fall under `resource`, typically because of an exclusion (see [Per-context configuration in Symfony 8](#symfony-config-heading)). An alias written even where it would arise by itself is not a mistake: it documents the choice of the default adapter. The first option is an entry in `config/services.yaml`:

:::code{language="yaml" filename="config/services.yaml (excerpt: port alias)" highlights="10,11"}
services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'

    # Explicit binding of the port to the default adapter
    App\Ordering\Domain\Port\OrderRepository:
        alias: App\Ordering\Infrastructure\Persistence\DoctrineOrderRepository

    # Can be overridden for tests in config/services_test.yaml
:::

The second option is the `#[AsAlias]` attribute directly on the implementation. The alias then lives in the Infrastructure layer, where it belongs:

:::code{language="php" filename="src/Ordering/Infrastructure/Persistence/DoctrineOrderRepository.php (with AsAlias)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Persistence;

use App\Ordering\Domain\Port\OrderRepository;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(id: OrderRepository::class)]
final class DoctrineOrderRepository implements OrderRepository
{
    // ... see the implementation above
}
:::

The use case in the Application layer then declares its dependency with a plain type-hint on the domain interface and does not know that a Doctrine adapter exists:

:::code{language="php" filename="src/Ordering/Application/UseCase/PlaceOrderHandler.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Application\UseCase;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Port\OrderRepository;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Ordering\Application\Dto\PlaceOrderInput;
use App\Ordering\Application\Dto\PlaceOrderOutput;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;

final class PlaceOrderHandler implements ForPlacingOrders
{
    public function __construct(
        private readonly OrderRepository $orders,
    ) {
    }

    public function handle(PlaceOrderInput $input): PlaceOrderOutput
    {
        // The DTO carries primitives from the HTTP layer; converting them to value objects
        // belongs here, in the application layer. The domain does not accept primitives.
        $order = Order::place(
            OrderId::generate(),
            CustomerId::fromString($input->customerId),
        );

        foreach ($input->items as $item) {
            $order->addItem(
                ProductId::fromString($item['productId']),
                $item['quantity'],
                new Money($item['unitPriceInCents'], Currency::CZK),
            );
        }

        $this->orders->save($order);

        return new PlaceOrderOutput($order->id->value, $order->status->value);
    }
}
:::

An `#[Autowire(service: DoctrineOrderRepository::class)]` attribute directly in the handler's constructor is an anti-pattern in the Application layer. It requires importing an Infrastructure class and thereby violates the Dependency Rule that the whole structure protects. The use case would know the concrete adapter, and swapping the implementation (a test `InMemoryOrderRepository`) would mean touching application code instead of configuration. The alias belongs in `services.yaml` or on the implementation, never in the inner layers.

As soon as a port has more than one implementation, the automatic alias disappears and the container reports an ambiguity. The default adapter is then set by an alias, and the second implementation becomes available through a named autowiring alias:

:::code{language="yaml" filename="config/services.yaml (excerpt: named alias)"}
services:
    # Default adapter of the port
    App\Ordering\Domain\Port\OrderRepository:
        alias: App\Ordering\Infrastructure\Persistence\DoctrineOrderRepository

    # Second implementation under a named alias
    App\Ordering\Domain\Port\OrderRepository $readOnlyOrders:
        alias: App\Ordering\Infrastructure\Persistence\ReadOnlyOrderRepository
:::

A constructor refers to the named alias with the `#[Target('readOnlyOrders')]` attribute. Binding by parameter name without the attribute works too, but renaming the parameter breaks it. The test environment overrides the default alias in `config/services_test.yaml`, so `InMemoryOrderRepository` replaces the Doctrine adapter without touching application code.

### A second port: the domain event publisher {#hexagonal-event-port-heading}

The repository is the most visible outbound port, but not the only one. A second frequent candidate is publishing domain events. The application layer calls `EventPublisher::publish($event)` and does not care who consumes the events. The implementation can be Symfony Messenger, RabbitMQ, an in-memory dispatcher for tests, or even a no-op in simple scenarios.

:::code{language="php" filename="src/Ordering/Domain/Port/EventPublisher.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Port;

interface EventPublisher
{
    // Events are typed as `object`. The canonical AggregateRoot::record()
    // in this book requires no event base class, so binding the port
    // to a common ancestor would not let even OrderPlaced through.
    public function publish(object $event): void;

    /**
     * @param iterable<object> $events
     */
    public function publishAll(iterable $events): void;
}
:::

:::code{language="php" filename="src/Ordering/Infrastructure/Messaging/MessengerEventPublisher.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Messaging;

use App\Ordering\Domain\Port\EventPublisher;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerEventPublisher implements EventPublisher
{
    public function __construct(
        private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function publish(object $event): void
    {
        $this->eventBus->dispatch($event);
    }

    public function publishAll(iterable $events): void
    {
        foreach ($events as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::

For tests, an `InMemoryEventPublisher` that only collects the events into an array is enough. The test then verifies what the use case published, without Messenger, RabbitMQ, or any other infrastructure. It runs in single-digit milliseconds, not hundreds.

:::code{language="php" filename="tests/Ordering/Doubles/InMemoryEventPublisher.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Doubles;

use App\Ordering\Domain\Port\EventPublisher;

final class InMemoryEventPublisher implements EventPublisher
{
    /** @var list<object> */
    private array $published = [];

    public function publish(object $event): void
    {
        $this->published[] = $event;
    }

    public function publishAll(iterable $events): void
    {
        foreach ($events as $event) {
            $this->publish($event);
        }
    }

    /**
     * @return list<object>
     */
    public function published(): array
    {
        return $this->published;
    }
}
:::

### When Hexagonal fits {#hexagonal-kdy-heading}

- **A domain with rich behavior** – where testing the domain without a database is worth the investment.
- **Several input channels.** HTTP API, CLI, a Messenger consumer, and GraphQL are merely different driving adapters over the same inbound port.
- **A planned change of technology** – a migration from Doctrine ORM to DBAL or to a cloud database comes down to a new adapter.
- **Applications with 50–500 endpoints** – where the overhead of ports is amortized by the number of use cases.

### When Hexagonal makes no sense {#hexagonal-kdy-ne-heading}

For CRUD over a few tables, a port, an adapter, and a mapper for every entity are overhead with no return. Hexagonal does not help a team that has not mastered Dependency Injection either; without dependency inversion, the structure is only cosmetic. And it does not pay off for a product with a short horizon either.

:::callout{type="warn"}
### Anti-pattern: Anemic Hexagonal {#hexagonal-anti-heading}

The team reads Cockburn's article and sets up an exemplary structure with `Domain/Port/`, `Application/UseCase/`, and `Infrastructure/Adapter/`. The domain class, however, still carries only `$status: string` and setters, and all the logic sits in the handler. Hexagonal without DDD modeling is a ritual around an empty domain.

A second common anti-pattern: **port = repository, everything else is merely a service**. The team defines only `OrderRepository` as a port, while the email mailer, the external HTTP client, and the event publisher live in `App\Service\` without interfaces. The domain then depends on a *concrete* mailer. That violates the Hexagonal principle as much as Doctrine attributes on an entity do.
:::

## 09.04 Onion Architecture (Palermo 2008) {#onion}

Jeffrey Palermo introduced Onion Architecture in a series of blog posts [[5]](https://jeffreypalermo.com/2008/07/the-onion-architecture-part-1/). The first three parts came out in 2008, the fourth (*Part 4 – After Four Years*) in 2013. The pattern modifies the layered architecture: it puts the domain model at the center, and dependencies may point only *inward*, never outward. The name **Dependency Rule** was given to this rule only later, by Robert C. Martin (see [Clean Architecture](#clean)). The metaphor is an onion with concentric rings.

### The four concentric Onion layers {#onion-vrstvy-heading}

1. **Domain Model (the core)** – entities, value objects, aggregates, domain events. It depends on nothing, not even on the framework or persistence.
2. **Domain Services** – stateless classes with domain logic that does not belong to any particular entity. They depend only on the Domain Model. In his text, Palermo places mainly the repository interfaces in the first ring around the model; the layer name comes from his diagram [[5]](https://jeffreypalermo.com/2008/07/the-onion-architecture-part-1/).
3. **Application Services** – use case orchestration, transactions, DTO mapping. They depend on Domain Services and the Domain Model.
4. **UI / Infrastructure** – controllers, repository implementations, external gateways. The outer layer depends on Application Services.

The key word is **concentric**. The layers are not stacked on top of each other (UI at the top, DB at the bottom) but nested: the core in the middle, the outside world around it. This removes one problem of the classic layered architecture, where Domain may depend on Infrastructure (for example, read from the database). Onion does not allow that. The core declares repositories as interfaces, and the UI/Infrastructure layer implements them.

In the *After Four Years* part, Palermo summed up the pattern in four tenets [[6]](https://jeffreypalermo.com/2013/08/onion-architecture-part-4-after-four-years/). The application is built around an independent object model. Inner layers define interfaces, outer layers implement them. Every coupling points toward the center. And the core can be compiled and run without the infrastructure. In the same post, he rejects the common reading that it is a “DDD architecture”: in his view, Onion works with or without DDD patterns, with CQRS as well as with plain forms over data, and it can do without an IoC container too. The reading through aggregates and domain services that follows here is therefore one possible interpretation, not the definition of the pattern.

### The difference from Hexagonal {#onion-vs-hexagonal-heading}

Onion and Hexagonal rest on the same idea: isolate the domain and turn the dependencies inward. In a typical implementation in Symfony, they are indistinguishable. Three subtle differences:

- **Inner layering.** Onion explicitly distinguishes Domain Services and Application Services as two separate layers. Hexagonal is topologically more spare – port + adapter, no inner layering.
- **Static vs. dynamic view.** Onion describes layers and who depends on whom. Hexagonal takes a dynamic view: ports, adapters, and the path data takes through them.
- **Driving vs. driven ports.** In Onion, the UI layer holds both the HTTP controller (driving) and the Doctrine repository (driven). From the Hexagonal point of view, that is imprecise – a driving adapter *calls* the application, a driven adapter *is called* by the domain.

If your project uses the Hexagonal vocabulary (port, adapter, driving, driven) but has two layers of services inside (Domain Service, Application Service), you are building a Hexagonal+Onion hybrid. That is fine. Hardly anyone implements a single style “purely.”

### Example: Domain Service vs. Application Service {#onion-priklad-heading}

A Domain Service contains *domain logic* that does not belong to an aggregate (typically because it works with several aggregates at once or needs data the aggregate does not have). An Application Service is an *orchestrator*. It controls the transaction, loads aggregates from repositories, calls the domain logic, and publishes the outputs.

:::code{language="php" filename="src/Pricing/Domain/Service/PriceCalculator.php"}
<?php

declare(strict_types=1);

namespace App\Pricing\Domain\Service;

use App\Pricing\Domain\Model\Cart;
use App\Pricing\Domain\Model\Customer;
use App\Pricing\Domain\Model\DiscountPolicy;
use App\SharedKernel\Domain\Money;

/**
 * Domain Service – calculating the price needs data from several aggregates
 * (Cart, Customer, DiscountPolicy). The logic is purely domain logic,
 * no framework, no persistence.
 */
final class PriceCalculator
{
    public function calculate(
        Cart $cart,
        Customer $customer,
        DiscountPolicy $policy,
    ): Money {
        $subtotal = $cart->subtotal();
        $discount = $policy->applyTo($subtotal, $customer->loyaltyTier());
        $net = $subtotal->subtract($discount);
        $vat = $net->percentage(21);

        return $net->add($vat);
    }
}
:::

:::code{language="php" filename="src/Pricing/Application/Service/CalculateCartPrice.php" highlights="22,23,24,33,34,36,38"}
<?php

declare(strict_types=1);

namespace App\Pricing\Application\Service;

use App\Pricing\Domain\Port\CartRepository;
use App\Pricing\Domain\Port\CustomerRepository;
use App\Pricing\Domain\Port\DiscountPolicyRepository;
use App\Pricing\Domain\Service\PriceCalculator;
use App\Pricing\Domain\ValueObject\CartId;
use App\SharedKernel\Domain\Money;

/**
 * Application Service – orchestration of the “Calculate cart price” use case.
 * The actual logic is in the Domain Service; the application layer only controls
 * the transaction and loads aggregates from repositories.
 */
final class CalculateCartPrice
{
    public function __construct(
        private readonly CartRepository $carts,
        private readonly CustomerRepository $customers,
        private readonly DiscountPolicyRepository $policies,
        private readonly PriceCalculator $calculator,
    ) {
    }

    public function execute(string $cartId): Money
    {
        // get() throws CartNotFoundException / CustomerNotFoundException
        // from Domain\Exception when the aggregate does not exist.
        $cart = $this->carts->get(CartId::fromString($cartId));
        $customer = $this->customers->get($cart->customerId());

        $policy = $this->policies->forCustomer($customer);

        return $this->calculator->calculate($cart, $customer, $policy);
    }
}
:::

The two classes differ in how they access data. `PriceCalculator` does not know any repository and takes objects that are *already loaded*. `CalculateCartPrice` reaches them through ports and controls both loading and handing over the data. If you merge both responsibilities into one class, you lose the ability to test the price calculation in isolation, without a database.

### Onion structure in Symfony {#onion-symfony-heading}

:::code{language="bash" filename="src/ (Symfony Onion structure)"}
src/
├── Pricing/                            # Bounded Context
│   ├── Domain/                         # Inner ring (the core)
│   │   ├── Model/
│   │   │   ├── Cart.php
│   │   │   ├── Customer.php
│   │   │   └── DiscountPolicy.php
│   │   ├── ValueObject/
│   │   │   └── CartId.php
│   │   ├── Port/                       # Repository interfaces
│   │   │   ├── CartRepository.php
│   │   │   ├── CustomerRepository.php
│   │   │   └── DiscountPolicyRepository.php
│   │   └── Service/                    # 2nd ring – Domain Services
│   │       └── PriceCalculator.php
│   ├── Application/                    # 3rd ring – Application Services
│   │   └── Service/
│   │       ├── CalculateCartPrice.php
│   │       └── ApplyCouponToCart.php
│   └── Infrastructure/                 # Outer ring – UI and infra
│       ├── Persistence/
│       │   └── DoctrineCartRepository.php
│       └── Http/
│           └── CartPriceController.php
└── SharedKernel/
    └── Domain/
        └── Money.php
:::

Symfony autowiring works for Onion the same way as for Hexagonal. The Application Service depends on the Domain Service and the ports, the outer HTTP adapter on the Application Service. No class in `Domain/` contains `use Doctrine\…`; from Symfony, the core imports only the `Symfony\Component\Uid` component, which generates identifiers. The other `use` statements in the core point to classes from `Domain/`, from the shared kernel (`SharedKernel/Domain/`), and to identifiers of other contexts (`App\*\Domain\ValueObject\*Id`).

### When Onion fits {#onion-kdy-heading}

- **Domains with extensive Domain Services** – a pricing engine, risk scoring, tax calculation, where a lot of logic works with several aggregates at once.
- **Teams that like explicit layering** – Onion has a clear name for every layer, and static analysis in CI guards the direction of dependencies. In PHP, [Deptrac](https://github.com/deptrac/deptrac) is used for this, typically with exactly the Domain / Application / Infrastructure layers; the procedure is in the [Testing DDD](/testovani-ddd#architektonicke-testy) chapter.
- **Enterprise applications with 100+ use cases** – where splitting Domain Services from Application Services prevents monolithic “God service” classes.

### When Onion makes no sense {#onion-kdy-ne-heading}

A domain with a handful of domain services cannot sustain two layers of services; Hexagonal is then enough. The second obstacle is the team's experience. The boundary between a Domain Service and an Application Service is not intuitive, and misplacing a single class drags an infrastructure dependency all the way into the core.

## 09.05 Clean Architecture (Robert C. Martin 2012) {#clean}

Robert C. Martin (“Uncle Bob”) summed up the common traits of Hexagonal, Onion, his own Screaming Architecture, DCI, and BCE (Boundary-Control-Entity by Ivar Jacobson) in a single model. The result was the 2012 blog post *Clean Architecture* [[7]](https://blog.cleancoder.com/uncle-bob/2012/08/13/the-clean-architecture.html). Five years later, he expanded it into the book *Clean Architecture: A Craftsman's Guide to Software Structure and Design* (Prentice Hall, 2017). The book adds chapters on component boundaries and package organization to the pattern.

### The four rings of Clean Architecture {#clean-prsteny-heading}

1. **Entities** – domain objects with the deepest invariants. They correspond to DDD aggregates and value objects. They depend on nothing.
2. **Use Cases** – application-specific business rules. In a typical implementation, each use case is a class with one public method (`execute()` or `handle()`). They depend only on Entities.
3. **Interface Adapters** – Controllers (for input), Presenters (for output), Gateways (for outbound). They translate between the format of the use case and the format of the outside world.
4. **Frameworks & Drivers** – Symfony, Doctrine, HTTP clients, database drivers. The outer ring, where everything framework-specific lives.

**Dependency Rule**: source code dependencies point only inward. An outer layer may refer to classes of an inner layer, never the other way around. If an inner layer needs something from an outer one (e.g., to save an order), it uses *Dependency Inversion*: it defines the interface on its own side, and the outer layer implements it.

The number four is not binding, though. Martin himself writes that the rings are a schematic and an application may need more of them [[7]](https://blog.cleancoder.com/uncle-bob/2012/08/13/the-clean-architecture.html). The second rule concerns what crosses a boundary: simple data structures, never ORM entities or database rows. The Request and Response DTOs in the examples below are exactly that.

### What Clean adds over Onion and Hexagonal {#clean-co-pridava-heading}

Hexagonal and Onion do not name individual use cases separately: Hexagonal talks about “inbound ports,” Onion about “Application Services.” Clean Architecture elevates the use case to a **first-class concept**. Every use case is one class with one method and its own Request/Response DTO, so the code itself forms the list of the application's capabilities.

In DDD terms: a Use Case from Clean Architecture ≈ a DDD Application Service ≈ a CQRS command handler. With Symfony Messenger as the command bus (see the [CQRS](/cqrs) chapter), your `PlaceOrderHandler` plays the role of the Clean Use Case.

### Example: a Use Case with Request/Response DTOs {#clean-priklad-heading}

:::code{language="php" filename="src/Ordering/UseCase/PlaceOrder/PlaceOrderRequest.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\UseCase\PlaceOrder;

/**
 * Request DTO – input into the use case, framework-agnostic.
 * No Symfony Request, no Doctrine entities, no HTTP details.
 */
final readonly class PlaceOrderRequest
{
    /**
     * @param list<array{productId: string, quantity: int, unitPriceInCents: int}> $items
     */
    public function __construct(
        public string $customerId,
        public array $items,
        public string $shippingAddress,
    ) {
    }
}
:::

:::code{language="php" filename="src/Ordering/UseCase/PlaceOrder/PlaceOrderResponse.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\UseCase\PlaceOrder;

/**
 * Response DTO – output from the use case. No view, no JSON.
 * The adapter (controller, CLI command) formats the output itself.
 */
final readonly class PlaceOrderResponse
{
    public function __construct(
        public string $orderId,
        public string $status,
        public int $totalAmount,
    ) {
    }
}
:::

:::code{language="php" filename="src/Ordering/UseCase/PlaceOrder/PlaceOrderUseCase.php" highlights="29,35,50,51,52"}
<?php

declare(strict_types=1);

namespace App\Ordering\UseCase\PlaceOrder;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\Port\CustomerRepository;
use App\Ordering\Domain\Port\EventPublisher;
use App\Ordering\Domain\Port\OrderRepository;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Currency;
use App\SharedKernel\Domain\Money;

final class PlaceOrderUseCase
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CustomerRepository $customers,
        private readonly EventPublisher $events,
    ) {
    }

    public function execute(PlaceOrderRequest $request): PlaceOrderResponse
    {
        // A nonexistent customer ends with CustomerNotFoundException from get().
        $customer = $this->customers->get(CustomerId::fromString($request->customerId));

        // The canonical Order::place() takes only the identity and the owner; items
        // are added through a method that checks the invariant for each of them.
        $order = Order::place(
            OrderId::generate(),
            $customer->id, // a reference to another aggregate goes through its ID
        );

        foreach ($request->items as $item) {
            $order->addItem(
                ProductId::fromString($item['productId']),
                $item['quantity'],
                new Money($item['unitPriceInCents'], Currency::CZK),
            );
        }

        $this->orders->save($order);

        // Synchronous publishing is enough for development. In production, an
        // Outbox belongs here, otherwise the event is lost on a crash between the write and publishing.
        foreach ($order->releaseEvents() as $event) {
            $this->events->publish($event);
        }

        return new PlaceOrderResponse(
            orderId: $order->id->value,
            status: $order->status->value,
            totalAmount: $order->totalAmount()->amountInCents,
        );
    }
}
:::

`PlaceOrderUseCase` is the *single entry point* of this application capability. The HTTP controller, the CLI command, the Messenger handler, the GraphQL resolver, and the test all use the same contract: `PlaceOrderRequest` in, `PlaceOrderResponse` out.

### Adapter: a Symfony HTTP controller as an Interface Adapter {#clean-controller-heading}

The controller below is a **variant** of the one from the hexagonal section, not a second file. It has the same namespace, the same class name, and the same `/api/orders` route, so only one of them can exist in a project.

:::code{language="php" filename="src/Ordering/Infrastructure/Http/PlaceOrderController.php (Clean Architecture variant)"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Http;

use App\Ordering\UseCase\PlaceOrder\PlaceOrderRequest;
use App\Ordering\UseCase\PlaceOrder\PlaceOrderUseCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class PlaceOrderController
{
    public function __construct(
        private readonly PlaceOrderUseCase $useCase,
    ) {
    }

    #[Route('/api/orders', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true, flags: JSON_THROW_ON_ERROR);

        $useCaseRequest = new PlaceOrderRequest(
            customerId: $payload['customerId'],
            items: $payload['items'],
            shippingAddress: $payload['shippingAddress'],
        );

        $response = $this->useCase->execute($useCaseRequest);

        return new JsonResponse([
            'orderId' => $response->orderId,
            'status' => $response->status,
            'totalAmount' => $response->totalAmount,
        ], 201);
    }
}
:::

The controller does exactly three things: it decodes the HTTP input into a `PlaceOrderRequest`, calls the use case, and formats the output back into JSON. No domain logic, no decision-making. The same use case serves a CLI command of a few lines and a Messenger handler, and a PHPUnit test can call it directly without the framework.

:::callout{type="note"}
### Mapping between DTOs and the model in Symfony 8 {#clean-objectmapper-heading}

The most common objection to both Clean and the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern) is manual mapping, where every field is copied twice. Symfony 8 has the `symfony/object-mapper` component for this. It appeared in 7.3 as experimental and has been stable since 7.4, released together with 8.0. The conversion is driven by the `#[Map(target: ...)]` attribute on the source class and a call to `ObjectMapperInterface::map()`; the [documentation](https://symfony.com/doc/current/object_mapper.html) lists hexagonal architecture explicitly among its use cases.

The cost of mapping does not drop to zero, though. The component saves copying fields, but the essential decision about what crosses the boundary and in what shape remains yours.
:::

### When Clean fits {#clean-kdy-heading}

- **Applications with an explicit list of use cases** – where every capability has its own name and contract (e.g., ERP systems, financial applications).
- **Several input channels.** HTTP API, CLI, Messenger, and GraphQL share the same use cases.
- **A more experienced team** – where the extra layering and the DTO ping-pong do not slow development down.
- **Applications where an audit of “what the application can do” matters** – the Use Case classes are that list.

### When Clean makes no sense {#clean-kdy-ne-heading}

In an application with thirty endpoints, the DTO ping-pong (Request → Domain → Response) does not pay off. Clean also relies on dependency inversion even more than Hexagonal, so a team without practice in Dependency Injection gets lost in it. Over a thin domain, the use cases end up as nothing more than ritual.

:::callout{type="pattern"}
### How a Clean Use Case relates to a CQRS command handler {#clean-pattern-heading}

A Use Case in Clean corresponds to a CQRS command handler (the [CQRS](/cqrs) chapter):

- `PlaceOrderRequest` ≈ command DTO
- `PlaceOrderResponse` ≈ command result (often void or an ID)
- `PlaceOrderUseCase::execute()` ≈ `PlaceOrderHandler::__invoke()` (the Messenger form of the handler); Martin calls such a class an *interactor*
- The Symfony Messenger bus has no direct counterpart in Clean Architecture; it only delivers the command to the right handler

A Symfony 8 project with Messenger as the command bus therefore has use cases in the spirit of Clean Architecture without an additional layer. To convert, rename the Use Case to `*Handler` and turn the Request into a command (`PlaceOrderRequest` → `PlaceOrder`). Many DDD projects work as a combination of *Hexagonal + CQRS + Clean Use Cases* in one hybrid style.
:::

## 09.06 Vertical Slice Architecture (and horizontal vs. vertical splitting) {#vertical-slice}

Layer-based architectures have a hidden cost: an ordinary use case spreads across 5–7 files (controller, service, domain service, repository interface, repository implementation, DTO, mapper), and changing a single function touches every one of them. *Vertical Slice Architecture*, which Jimmy Bogard described in 2018 [[8]](https://www.jimmybogard.com/vertical-slice-architecture/), is a response to that.

Vertical Slice Architecture organizes code **by feature, not by layer**. Each feature gets its own directory, where everything it needs lives: the command/query, the handler, the validator, the read model, the controller. A slice is a vertical “column” through all the technical layers of the application.

### Horizontal splitting – the traditional layered approach {#horizontalni-deleni}

Traditional layered DDD splits a project **by technical layers**. Each layer has its own directory, and files of a similar type lie together. A typical `src/`:

:::code{language="bash" filename="src/ (traditional DDD structure)"}
src/
├── Presentation/                # Presentation layer
│   └── Controller/UserController.php
├── Application/                 # Application layer
│   ├── Service/UserService.php
│   └── DTO/UserDTO.php
├── Domain/                      # Domain layer
│   ├── Model/User.php
│   ├── Repository/UserRepository.php
│   └── Service/DomainUserService.php
└── Infrastructure/              # Infrastructure layer
    ├── Repository/DoctrineUserRepository.php
    └── Persistence/Doctrine/Mapping/User.orm.xml
:::

The layers lie horizontally on top of each other; each one provides services to the one above it. The domain building blocks (entities, value objects, aggregates, domain services) are the same as in any other architectural style.

### Vertical splitting – Vertical Slice {#vertikalni-deleni}

A vertical slice reverses the split. The unit is not a layer but a **feature**. Each function (user registration, placing an order, generating an invoice) has its own directory with everything its implementation needs. The shared domain model stays in `{BC}/Domain/`; the application and presentation logic and part of the infrastructure are split per feature.

:::code{language="bash" filename="src/ (Vertical Slice structure)"}
src/
├── UserManagement/             # Bounded Context
│   ├── Domain/                 # Shared domain model of the BC
│   │   ├── Model/User.php
│   │   ├── ValueObject/{UserId, Email}.php
│   │   ├── Event/UserRegistered.php
│   │   └── Repository/UserRepository.php
│   ├── Infrastructure/         # Shared infrastructure of the BC
│   │   └── Repository/DoctrineUserRepository.php
│   ├── Registration/           # Feature: Registration
│   │   ├── Command/{RegisterUser, RegisterUserHandler}.php
│   │   └── Controller/RegistrationController.php
│   └── Profile/                # Feature: Profile
│       ├── Query/{GetUserProfile, GetUserProfileHandler}.php
│       ├── Controller/ProfileController.php
│       └── ViewModel/UserProfileViewModel.php
└── SharedKernel/Domain/Exception/DomainException.php
:::

Coupling between features goes down, and cohesion inside each of them goes up [[8]](https://www.jimmybogard.com/vertical-slice-architecture/). Bounded Contexts and the shared domain model remain in place.

In his article, Bogard goes further than this structure shows. He objects to the mandatory chain “the controller must call a service, which must use a repository,” and argues that most abstractions fall away inside a slice. In his view, the domain logic pattern is chosen per slice: a trivial slice can be a Transaction Script, a complex one a rich model [[8]](https://www.jimmybogard.com/vertical-slice-architecture/).

This book's convention is deliberately softer. The domain model stays shared within the Bounded Context, and slices cut only the application, presentation, and part of the infrastructure layer. The reason is invariants. An aggregate that each slice models in its own way stops being the single place where the domain rules hold.

:::callout{type="note"}
### Structure conventions in this book {#konvence-heading}

Most examples in the book use vertical slices with these conventions:

- `{BC}/Domain/` – the domain layer shared within the Bounded Context (Model, ValueObject, Event, repository interfaces, Service).
- `{BC}/Infrastructure/` – infrastructure implementations (Doctrine repositories, event bus adapters).
- `{BC}/{Feature}/` – a feature slice with `Command/`, `Query/`, and `Controller/` directly inside.
- `SharedKernel/` – genuinely shared components: domain types (`Money`, `AggregateRoot`, exceptions) as well as technical interfaces (the bus). Only the domain part forms a Shared Kernel in Evans's sense; see [Bounded Context and Context Mapping](/context-mapping#shared-kernel).
:::

### What Vertical Slice changes {#vs-rozdil-heading}

- **Directory structure** – instead of top-level `Controller/, Service/, Domain/, Infrastructure/`, you have `Ordering/PlaceOrder/, Ordering/CancelOrder/, Ordering/GetOrderHistory/` next to the shared `Ordering/Domain/`.
- Dependencies between features drop to a minimum. Each feature is almost self-contained; only aggregates, value objects, and the buses (event bus, command bus) are shared.
- The diff of one feature usually sits in one directory, so the reviewer sees the whole use case in one place during code review. It reaches outside the slice only when it changes the shared domain model.
- An acceptance test covers the whole slice at once (HTTP request → response) without mocking individual layers.

### Comparing horizontal and vertical splitting {#srovnani-deleni}

| Aspect | Horizontal (layered) | Vertical slice |
|---|---|---|
| **Code organization** | By technical layers | By functions (features) |
| **Coupling** | Strong between layers | Strong within a feature, weak between features |
| **Changing one use case** | Edits in 5–7 files across layers | Edits in the slice directory, and in the shared `Domain/` when a rule changes |
| **Testability** | Requires more mocks (layers among themselves) | Fewer mocks, dependencies are local |
| **Scaling to microservices** | Requires reorganizing all layers | A feature can be moved as a whole |
| **Understanding at the start** | Easier (more traditional) | Requires understanding the slice as a unit |
| **Fit for CQRS** | CQRS requires extra work | Supports CQRS naturally [[9]](https://learn.microsoft.com/en-us/dotnet/architecture/microservices/microservice-ddd-cqrs-patterns/apply-simplified-microservice-cqrs-ddd-patterns) |

### When to choose which approach {#kdy-vs}

The **horizontal (layered) approach** pays off for a team with long experience in layered architecture and no plans for CQRS. It suits an application with 10–30 endpoints and low domain complexity. It also fits where the domain model carries invariants shared by many functions and must enforce them uniformly. And it serves a team that prefers an explicit separation of technical layers over organization by function.

A **vertical slice** pays off when:

- The application has 50+ functions with independent use cases.
- The team plans CQRS or has already introduced it (Symfony Messenger as the command/query bus).
- The application will later be split into microservices, and a feature can be extracted as a whole.
- You prefer fast iteration with minimal coordination between layers.

### A third axis of splitting: the module {#modul-osa}

Layers and slices are not the only units of division. Martin Fowler writes that once one of the layers grows large, the top level should be split into domain-oriented modules, with layering only inside them [[10]](https://martinfowler.com/bliki/PresentationDomainDataLayering.html). In his view, then, layering is not the right top-level decomposition. In the same text, he warns against organizing teams by layer.

A modular monolith carries the idea through to the deployment level. Kamil Grzybek describes a module by three properties [[11]](https://www.kamilgrzybek.com/blog/posts/modular-monolith-primer). It is independent and interchangeable. It covers a complete business capability, so modules are vertical slices, not technical layers. And it has a defined interface: everything it shares with the outside becomes its public API. Simon Brown approaches the same thing from the packaging side and, in [package by component](https://simonbrown.je/modular-monolith/), recommends relying on the compiler rather than on the team's discipline.

PHP offers no such support, so the boundaries of a module are guarded by static analysis and code review. In practice, this means one directory per module, a set of command and query messages as the public API, and a ban on imports into the internals of another module. Details in the [DDD and Microservices](/ddd-a-microservices#modular-monolith) chapter.

### Vertical Slice and Hexagonal are orthogonal {#vs-vs-hexagonal-heading}

Hexagonal/Onion/Clean describe *how to structure the dependencies inside one feature*. Vertical Slice determines *how to organize features relative to each other*. The two approaches can be combined. Each vertical slice can use a Hexagonal port-adapter structure inside, that is, have its own port, its own adapter, and its own domain service. Or it does not have to. Some slices are so trivial that a single class is enough.

The **Hexagonal + Vertical Slice** combination is a widespread default choice in Symfony projects. A Bounded Context has a shared domain model (aggregates, value objects, repository interfaces), and the application layer is split into feature slices. Each slice has its own command/handler (or query/handler) and its own HTTP controller. The combination balances testability with a clear structure.

## 09.07 Practical comparison – what to choose in Symfony 8 {#srovnani}

The choice of style depends on the size of the application, the team's experience, the planned horizon of the product, and how much it pays to invest in isolation. The decision matrix below summarizes the typical criteria. Its numbers are the author's rule of thumb, not measured data. They serve to compare the styles with each other, not as a threshold on which a decision could rest by itself.

:::diagram{fig="09.7-A" title="Layered vs. Hexagonal vs. Onion vs. Clean – layers and dependency direction" src="images/diagrams/13_architectural_styles/styles_comparison.svg"}
:::

:::diagram{fig="09.7-B" title="Four architectural styles applied to DDD" src="images/diagrams/13_architectural_styles/hexagonal_vs_onion.svg"}
:::

| Factor | Layered | Hexagonal | Onion | Clean | Vertical Slice |
|---|---|---|---|---|---|
| **Learning curve** | low | medium | medium | high | low |
| **Suitability for juniors** | ✓✓✓ | ✓ | ✓ | ✗ | ✓✓ |
| **Domain isolation in tests** | low | high | high | high | medium |
| **Coupling to Doctrine** | tight (attributes on the entity) | loose (through an adapter) | loose | loose | depends on the slice |
| **Several input channels** | demanding (duplication) | natural | natural | natural | natural |
| **Boilerplate (DTOs, mappers)** | low | medium | medium | high | low |
| **Recommended project size** | < 50 endpoints | 50–500 | 100+ | enterprise (200+) | 50–500 |
| **Fit with CQRS** | requires changes | high (port = command bus) | medium | high (use case = handler) | very high |
| **Changing one feature** | 5–7 files | 4–6 files | 5–7 files | 6–8 files | 1 directory (+ `Domain/` when a rule changes) |

### Recommended default for Symfony 8 {#srovnani-vyber-heading}

For a mid-sized project, the default choice is:

**Hexagonal + Vertical Slice with CQRS through Symfony Messenger.**

Concretely: the Bounded Context has its own directory (`src/Ordering/`). Inside `Domain/` lie the aggregates, value objects, and repository *interfaces* (ports); `Infrastructure/` contains the Doctrine adapters. Each feature has its own slice (`PlaceOrder/`, `CancelOrder/`) with a command/query, a handler (= Clean Use Case), and an HTTP controller. This combination offers:

- **Domain tests without a database** – the aggregates are plain PHP, only the ports are mocked.
- **Straightforward code review** – the diff of one feature is usually in one directory.
- **CLI/HTTP/Messenger parity** – the Symfony Messenger bus dispatches the same command from any adapter.
- **Idiomatic Symfony** – Messenger is a first-class component, so you do not have to write your own bus.

This is not a universal truth. An internal administrative application with 20 endpoints is served well enough by the plain Layered structure from the Symfony skeleton, even with a ten-year horizon. The team will most likely iterate faster with it. For an enterprise CRM with 500+ use cases and 15 developers, on the other hand, Clean Architecture with an explicit catalog of use cases pays off.

:::callout{type="pattern"}
### Three questions before choosing a style {#srovnani-rozhodnuti-heading}

1. **How many use cases will there be in a year?** Roughly: up to 50, Layered; 50–500, Hexagonal or Vertical Slice; over 200, Clean or a hybrid.
2. **Does it pay to isolate the domain from Doctrine?** If you want tests without a database or plan to migrate the persistence layer, reach for Hexagonal or one of the other styles. If Doctrine stays for good and tests through fixtures are enough for you, Layered will do.
3. **How many input channels does the application have?** For HTTP alone, Layered is fine. With a combination of HTTP, CLI, Messenger, and GraphQL, Hexagonal or Clean pays off markedly.
:::

## 09.08 Hybrid approach – Hexagonal core, Layered edges {#hybrid}

A real project rarely needs a single style for the whole codebase. More often, it pays to **differentiate the investment by subdomain type**. The Core Domain gets full Hexagonal with clean aggregates and ports. A Supporting Subdomain makes do with Layered DDD and simplified modeling. A Generic Subdomain is a thin adapter to an external SaaS. This matches Evans's recommendation from the *DDD* book: modeling effort belongs *where it brings a competitive advantage*, not everywhere equally.

The classification of subdomains (Core / Supporting / Generic) is covered in detail in the [Subdomains: Core, Supporting, Generic](/subdomeny) chapter.

### Example: an online store with differentiated architecture {#hybrid-priklad-heading}

The classification of the contexts follows the online store from the [Mapping subdomains to Bounded Contexts](/subdomeny#subdomeny-na-bc) section of the Subdomains chapter. Its competitive advantage lies in pricing and promotions, which is why Pricing gets full Hexagonal. Order management is a Supporting Subdomain there.

:::code{language="bash" filename="src/ (hybrid layout of the online store)"}
src/
├── Pricing/                            # CORE DOMAIN – full Hexagonal
│   ├── Domain/
│   │   ├── Model/                      # Rich model of prices and discounts
│   │   │   ├── Cart.php
│   │   │   └── DiscountPolicy.php
│   │   ├── ValueObject/
│   │   │   └── CartId.php
│   │   ├── Event/
│   │   │   └── CouponApplied.php
│   │   ├── Service/
│   │   │   └── PriceCalculator.php     # Domain Service
│   │   └── Port/                       # Ports (interfaces)
│   │       ├── CartRepository.php
│   │       └── EventPublisher.php
│   ├── Application/
│   │   └── UseCase/
│   │       ├── ApplyCouponToCart/
│   │       │   ├── ApplyCouponToCart.php        # Command
│   │       │   └── ApplyCouponToCartHandler.php
│   │       └── CalculateCartPrice/
│   │           ├── CalculateCartPrice.php       # Query
│   │           └── CalculateCartPriceHandler.php
│   └── Infrastructure/
│       ├── Persistence/
│       │   ├── DoctrineCartRepository.php
│       │   └── CartOrmEntity.php       # Persistence-friendly mapping
│       └── Http/
│           └── CartPriceController.php
│
├── Ordering/                           # SUPPORTING – Layered DDD
│   ├── Controller/                     # Symfony skeleton structure
│   │   └── OrderController.php
│   ├── Service/
│   │   └── OrderService.php
│   ├── Entity/                         # Doctrine entity directly
│   │   └── Order.php
│   └── Repository/
│       └── OrderRepository.php
│
├── Notifications/                      # GENERIC – thin adapter to SaaS
│   ├── Service/
│   │   └── NotificationService.php
│   └── Provider/
│       ├── SendGridAdapter.php         # Wrapper over an external HTTP API
│       └── TwilioAdapter.php
│
└── SharedKernel/                       # Concepts shared between BCs
    ├── Domain/
    │   ├── Money.php
    │   └── DomainException.php
    └── Bus/
        ├── CommandBus.php              # Interface
        └── EventBus.php
:::

### Rules of the hybrid approach {#hybrid-pravidla-heading}

- The **Core Domain** gets full Hexagonal, Vertical Slice, and CQRS. This is where the modeling effort, the time for refactoring, and the investment in tests belong.
- **Supporting Subdomains** have a Layered structure – controller, service, entity, repository. Such a structure is quick to write and is enough for this type of subdomain.
- **Generic Subdomains** are thin adapters. No aggregates, no domain services – only a wrapper around an external library or SaaS API.
- **Styles are not mixed inside one Bounded Context.** One BC = one style. Hybrid means “different BCs have different styles,” not “one BC is half Hexagonal and half Layered.”

### Cost vs. benefit of the hybrid approach {#hybrid-cena-zisk-heading}

The cost: the team must know several styles and when to use which. A hybrid therefore needs at least one senior who guards the architecture. Conventions *necessarily* differ between BCs, and that can confuse readers of the code.

The benefit: the highest ROI on modeling effort. In the Core Domain (where the competitive advantage is decided), you have a clean model and fast tests. In the Generic part (where vendor lock-in is not a problem, because you do not switch SaaS providers every month anyway), you do not invest in isolation that would never pay back.

:::callout{type="pattern"}
### Pattern: Differentiated investment {#hybrid-pattern-heading}

In *Implementing Domain-Driven Design* (2013) [[12]](https://www.amazon.com/Implementing-Domain-Driven-Design-Vaughn-Vernon/dp/0321834577), Vaughn Vernon recommends differentiating the investment. The greatest modeling effort belongs to the Core Domain; Supporting and Generic Subdomains deserve less. For a Supporting Subdomain, full tactical design pays off only under three conditions: the team can handle it, the model is innovative, and it is meant to last for years. Where they do not hold, a pragmatic structure is enough. This test is this book's own construction, not a rule taken from Vernon.

The hybrid approach is pragmatic, and the DDD literature recommends it. Pressure for “a uniform architecture everywhere” works against it.
:::

## 09.09 Anti-patterns across styles {#antivzory}

Most problems stem not from the choice of style but from its implementation. The following six anti-patterns recur most often in Symfony projects.

### Anti-pattern 1: The Hexagonal cult {#anti-1-heading}

The team reads Cockburn's article, and every CRUD endpoint gets a port + adapter. `GET /api/products/{id}` has a port `FindProductById`, an adapter `FindProductByIdHttpAdapter`, a repository port `ProductRepository`, an adapter `DoctrineProductRepository`, a mapper `ProductMapper`, and a use case `FindProductByIdUseCase`. For the most trivial operation, you have six files instead of two.

**Remedy:** Apply Hexagonal only where there is domain logic. For pure CRUD endpoints (no invariants, no state transitions, no domain rule), a direct Doctrine query in the controller is enough. An architectural style is used when it adds value; it is not an obligation.

### Anti-pattern 2: Domain leakage through Doctrine attributes {#anti-2-heading}

The classic Layered problem carried over into Hexagonal. The team has `Domain/Port/OrderRepository`, but the `Domain/Model/Order.php` class has `#[ORM\Entity]`, `#[ORM\Column]`, and `#[ORM\OneToMany]`. The domain still depends on the Doctrine library, and the goal of isolation falls apart.

**Remedy (for Hexagonal/Onion):** Introduce a separate persistence class (`OrderOrmEntity`) and a mapper, that is, the [Persisted Object Pattern](/implementace-v-symfony#persisted-object-pattern). The cost is a duplicate class and explicit mapping, the gain a clean domain. If the project does not really need the Hexagonal boundary, attributes directly on the aggregate are a pragmatic compromise (see the [mapping decision](/implementace-v-symfony#mapping-volba-heading)).

### Anti-pattern 3: Anemic Hexagonal / Anemic Clean {#anti-3-heading}

A structurally perfect Hexagonal over an anemic domain full of getters, setters, and logic pushed off into handlers. The detailed description is in the [Anti-pattern: Anemic Hexagonal](#hexagonal-anti-heading) callout in section 09.03; the same applies to Clean.

**Remedy:** Before introducing an architectural style, check whether your domain model has real behavior. If it does not, solve the modeling first. Hexagonal over an anemic model brings no isolation; it only complicates code review.

### Anti-pattern 4: A port per technology {#anti-4-heading}

The port is called `RedisOrderCache`, `SendGridMailer`, or `RabbitMqPublisher`. The interface copies the name of the library it wraps, and often the shape of its API too. Cockburn calls this the main mistake he sees with his pattern in practice [[4]](https://jmgarridopaz.github.io/content/interviewalistair.html). One technology per port cancels the whole point of a port, which is replacing the technology without changing the core. The opposite extreme is described in the [Anti-pattern: Anemic Hexagonal](#hexagonal-anti-heading) callout. There, only the repository is a port, and the domain's other outgoing dependencies have no interface at all.

**Remedy:** Name the port after the conversation the domain conducts, not after the technology on the other end: `OrderCache`, `Mailer`, `EventPublisher`. Each of them can have several adapters underneath, including an in-memory variant for tests. The remaining outgoing dependencies (`PaymentGateway`, `EmailSender`) get interfaces too, not only the repository.

### Anti-pattern 5: Premature dependency inversion {#anti-5-heading}

The team reads up on the “Dependency Inversion Principle” and starts inverting dependencies even where it makes no sense. Interfaces with a single implementation appear that are never mocked. Reading the code gets worse (“I have to jump to the interface and then find the implementation”), without any gain in testability.

**Remedy:** Dependency inversion is worth it only where at least one of two reasons exists: (1) you want to mock that dependency in tests, (2) you plan several implementations (Doctrine + InMemory, SendGrid + Twilio). When neither holds, the interface is unnecessary.

### Anti-pattern 6: Architecture astronaut {#anti-6-heading}

The team invests months in a “perfect architecture,” an eight-layer Clean with explicit BCE roles, formal use case catalogs, presenter classes, and gateway hierarchies. The end user is still waiting for the first feature. The architecture has become a goal in itself.

**Remedy:** *Architecture has to return the investment.* Every layer, pattern, and abstraction must bring the project a concrete gain. If you cannot explain in five minutes what real problem a given abstraction solves, it probably solves none and should be removed.

More anti-patterns (Anemic Domain Model, God Service, Smart UI, Leaky Abstractions) are covered in detail in the separate [Anti-Patterns and Common Mistakes](/anti-vzory) chapter.

## 09.10 Symfony 8 specifics of all styles {#symfony-specifika}

Whichever style you choose, in Symfony 8 you work with the same tools: the Service Container, Messenger, Doctrine, Form, and Security. Only the conventions of their use differ.

### Bundle vs. namespace organization {#symfony-bundles-heading}

Symfony used to rely on bundles as the unit of modularity. The official [Best Practices](https://symfony.com/doc/current/best_practices.html) today advise the opposite: **do not create bundles for your own application logic**, and structure `src/` directly through namespaces under `App\`. A bundle is suitable only for reusable libraries published as Composer packages, not for application modules. The rule applies to all architectural styles: for application code, bundles offer nothing that namespaces and autowiring cannot handle.

### Per-context configuration in Symfony 8 {#symfony-config-heading}

If you have several Bounded Contexts (Ordering, Billing, Customer, …), each can have its own YAML configuration in `config/packages/contexts/`. This is useful especially in the hybrid approach, where different BCs have different levels of isolation. Example: only the Core Domain BC has explicit port bindings, the other BCs rely on autowiring.

:::code{language="yaml" filename="config/services.yaml (excerpt: imports and exclusions)" highlights="14,16,17,18"}
# config/services.yaml
imports:
    - { resource: 'packages/contexts/ordering.yaml' }
    - { resource: 'packages/contexts/billing.yaml' }
    - { resource: 'packages/contexts/customer.yaml' }

services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'
        exclude:
            - '../src/Kernel.php'
            - '../src/**/Domain/Model/'        # Domain models are not services
            - '../src/**/Domain/Event/'        # Neither are events
            - '../src/**/Application/Dto/'     # Nor DTOs
:::

Domain models are **excluded from auto-registration in the Service Container**. Aggregates, value objects, and domain events *are not services*; they are data. If they stayed in the container, nothing would break: Symfony [removes unused private services when compiling the container](https://symfony.com/doc/current/service_container.html), and nobody injects anything into an entity. The exclusion is hygiene. The container is smaller, the configuration more readable, and nobody autowires an aggregate as a dependency by mistake.

The exclusion has one side effect. An excluded directory also drops out of the automatic aliasing of interfaces described [above](#hexagonal-symfony-di-heading). A port that lies in such a directory then needs an alias written by hand.

### Symfony Messenger as the command bus {#symfony-messenger-heading}

For all styles except Layered, Symfony Messenger is a suitable tool for the command bus and the event bus. In Layered, the application service is typically called directly from the controller, so it needs no bus. In Hexagonal and Clean Architecture, a use case is usually dispatched as a command, and the handler is either a driving adapter or the use case itself. The configuration of the individual buses:

:::code{language="yaml" filename="config/packages/messenger.yaml (excerpt – full configuration in the CQRS chapter)"}
# config/packages/messenger.yaml
framework:
    messenger:
        # With more than one bus, default_bus is mandatory, otherwise the container
        # rejects the whole configuration.
        default_bus: command.bus

        buses:
            command.bus:
                middleware:
                    # Requires symfony/validator, otherwise the container fails
                    # with “The Validation middleware is only available…”.
                    - validation
                    - doctrine_transaction
            query.bus:
                middleware:
                    - validation
            event.bus:
                default_middleware:
                    enabled: true
                    allow_no_handlers: true   # Events may have 0+ consumers

        transports:
            async_events: '%env(MESSENGER_TRANSPORT_DSN)%'

        routing:
            # Domain events stay synchronous; the integration form goes out
            # (see the Outbox Pattern chapter).
            App\Ordering\Application\IntegrationEvent\OrderPlacedIntegrationEvent: async_events
:::

Apart from validation, `query.bus` makes do with the default behavior. Thanks to the default `allow_no_handlers: false`, a query without a handler gives itself away right at dispatch. The second switch, `allow_no_senders`, must stay at its default value `true`. With `false`, every message without a transport throws `NoSenderForMessageException`, which means every synchronous query.

Three buses (command, query, event) are usual in a DDD application with CQRS. The Messenger configuration for DDD is covered in detail in the [CQRS](/cqrs) chapter and in the [Implementation in Symfony 8](/implementace-v-symfony) chapter.

## 09.11 Summary {#summary}

- **An architectural style ≠ DDD.** DDD is a modeling technique; an architectural style is a decision about code organization. They can be combined freely – DDD works in Layered, Hexagonal, Onion, Clean, and Vertical Slice.
- **The four layer-based styles rest on the same idea, isolating the domain, but differ in vocabulary and granularity.** Hexagonal talks about ports and adapters, Onion about concentric layers, Clean about use cases as a first-class concept. In practice, they are often combined into one hybrid style.
- **Vertical Slice is orthogonal to the layer-based styles.** It describes how to organize features relative to each other, not how to structure the dependencies inside a feature. Hexagonal + Vertical Slice + CQRS is a widespread default choice in Symfony 8 projects.
- **The hybrid approach (different styles for different subdomains) is pragmatic, and the DDD literature recommends it.** Modeling effort belongs in the Core Domain; Supporting and Generic make do with a simpler structure. Every layer of the architecture must give back to the project what it costs.

:::faq{}
- question: Hexagonal vs. Onion – what is the practical difference?
  answer: 'In a typical Symfony implementation, they are almost indistinguishable: both have interfaces in the domain and implementations in the infrastructure, and dependencies point inward. Three subtle differences: Hexagonal explicitly separates driving (inbound) and driven (outbound) ports; Onion sets up Domain Services and Application Services as two separate layers; Onion is a “static” model of dependencies, Hexagonal a “dynamic” model of data flow. If your project uses the Hexagonal vocabulary (port, adapter) but has both a Domain Service and an Application Service inside, you are building a hybrid. That is fine. Details in the <a href="#onion">Onion Architecture (Palermo 2008) section</a>.'
- question: Can I use Hexagonal without DDD?
  answer: 'Yes, technically it works. Hexagonal addresses <em>how to structure dependencies</em>, while DDD describes <em>how to model the domain</em>. They are orthogonal dimensions. You can have Hexagonal over an anemic CRUD model and use no DDD principles at all. The practical gain is limited, though. Without a rich domain model inside, Hexagonal is only layered ritual that makes code review harder and slows development down. The “Anemic Hexagonal” anti-pattern is common in real projects. Details in the <a href="#anti-3-heading">Anti-pattern 3: Anemic Hexagonal / Anemic Clean section</a>.'
- question: How do I migrate from Layered to Hexagonal in an existing Symfony project?
  answer: 'With the Strangler Fig Pattern: instead of a big rewrite, proceed in parts. Pick one Bounded Context (ideally the Core Domain) and one feature in it. For that feature, introduce a port (an interface in Domain/Port/) and an adapter (the implementation in Infrastructure/), and split the original Doctrine entity into a clean domain class + a persistence OrmEntity + a mapper. Test. Iterate on the next feature. Once the whole Core Domain is done, a second BC can stay in Layered (the hybrid approach). Migrating everything at once carries a high risk of regressions. The Strangler Fig Pattern is covered in detail in the <a href="/migrace-z-crud">Migrating from CRUD to DDD</a> chapter.'
- question: What exactly is a “port,” and how does it differ from an ordinary PHP interface?
  answer: 'A port is an interface with an explicit architectural role: it defines the boundary between the domain and the outside world. Technically, it is an ordinary PHP <code>interface</code>, but by convention it lives in the <code>Domain/Port/</code> directory, has no framework dependencies, and has a meaningful name from the domain language (<code>OrderRepository</code>, not <code>OrderRepositoryInterface</code>). Cockburn distinguishes driving ports (the outside world calls the domain) and driven ports (the domain calls the outside world). In Symfony, a port is connected to its implementation by an alias, but for an interface with a single discovered implementation, the alias is created automatically. You write it by hand (in <code>services.yaml</code> or with the <code>#[AsAlias]</code> attribute) only when there is more than one implementation or when the directory is excluded from <code>resource</code>. Details in the <a href="#hexagonal">Hexagonal Architecture (Ports & Adapters, Cockburn 2005) section</a>.'
- question: Does Clean Architecture pay off in a small Symfony application?
  answer: 'Most likely not. Clean Architecture requires DTO ping-pong: Request DTO → Use Case → Response DTO → the adapter translates back. That is noticeable overhead, three to four extra classes for every function. In a small application with 20–30 endpoints, it is a pure loss. It pays off only in applications with an explicit list of use cases (200+ capabilities). There, being able to show “what the application can do” matters, and there tend to be several input channels (HTTP, CLI, Messenger, GraphQL). For a small Symfony application, Layered or Hexagonal with less ritual is enough. Details in the <a href="#srovnani">Practical comparison – what to choose in Symfony 8 section</a>.'
- question: How does Vertical Slice fit in with Hexagonal/Onion/Clean?
  answer: 'Vertical Slice is orthogonal to the layer-based styles. Hexagonal/Onion/Clean describe <em>how to structure the dependencies inside one feature</em>; Vertical Slice describes <em>how to organize features relative to each other</em>. These two dimensions can be combined. Each vertical slice can use a Hexagonal port-adapter structure inside, or it does not have to. In Symfony projects, the combination <strong>Hexagonal + Vertical Slice + CQRS through Symfony Messenger</strong> is widespread. The Bounded Context has a shared domain model, but the application layer is split into feature slices. Details in the <a href="#vertical-slice">Vertical Slice Architecture (and horizontal vs. vertical splitting) section</a>.'
:::

## 09.12 Further reading and citations {#further-reading}

1. Eric Evans – [*Domain-Driven Design: Tackling Complexity in the Heart of Software*](https://www.domainlanguage.com/ddd/) (2003). The original definition of DDD and the recommendation of a layered architecture.
2. Martin Fowler – [*Patterns of Enterprise Application Architecture*](https://martinfowler.com/eaaCatalog/) (2002). Service Layer, Domain Model, Data Mapper, and other fundamental patterns.
3. Alistair Cockburn – [*Hexagonal Architecture (Ports and Adapters)*](https://alistair.cockburn.us/hexagonal-architecture/) (2005). The original article on Hexagonal architecture.
4. Juan Manuel Garrido de Paz – [*Interview with Alistair Cockburn*](https://jmgarridopaz.github.io/content/interviewalistair.html) (2020). Cockburn clarifies the granularity of ports and the most common mistakes in interpreting the pattern.
5. Jeffrey Palermo – [*The Onion Architecture: Part 1*](https://jeffreypalermo.com/2008/07/the-onion-architecture-part-1/) (2008). The first of four blog posts introducing the Onion model.
6. Jeffrey Palermo – [*Onion Architecture: Part 4 – After Four Years*](https://jeffreypalermo.com/2013/08/onion-architecture-part-4-after-four-years/) (2013). The four tenets of the pattern and its distance from DDD, CQRS, and IoC containers.
7. Robert C. Martin – [*The Clean Architecture*](https://blog.cleancoder.com/uncle-bob/2012/08/13/the-clean-architecture.html) (2012). The original article on Clean Architecture, which generalizes Hexagonal and Onion.
8. Jimmy Bogard – [*Vertical Slice Architecture*](https://www.jimmybogard.com/vertical-slice-architecture/) (2018). A feature-first approach to organizing code.
9. Microsoft – [*Apply simplified CQRS and DDD patterns in a microservice*](https://learn.microsoft.com/en-us/dotnet/architecture/microservices/microservice-ddd-cqrs-patterns/apply-simplified-microservice-cqrs-ddd-patterns) (.NET microservices architecture guide). How a feature-oriented structure naturally supports CQRS.
10. Martin Fowler – [*PresentationDomainDataLayering*](https://martinfowler.com/bliki/PresentationDomainDataLayering.html) (2015). The argument for modules at the top level and layers only inside them.
11. Kamil Grzybek – [*Modular Monolith: A Primer*](https://www.kamilgrzybek.com/blog/posts/modular-monolith-primer) (2019). The definition of a module and its public API in a modular monolith.
12. Vaughn Vernon – [*Implementing Domain-Driven Design*](https://www.amazon.com/Implementing-Domain-Driven-Design-Vaughn-Vernon/dp/0321834577) (2013). A practical guide to DDD with examples of architectural styles.
13. Herberto Graça – [*DDD, Hexagonal, Onion, Clean, CQRS, … How I put it all together*](https://herbertograca.com/2017/11/16/explicit-architecture-01-ddd-hexagonal-onion-clean-cqrs-how-i-put-it-all-together/) (2017). A hybrid view of combining the styles.
14. Martin Fowler – [*Anemic Domain Model*](https://martinfowler.com/bliki/AnemicDomainModel.html) (2003). The classic article describing the anemic model anti-pattern.
15. **Cockburn, A. & Garrido de Paz, J. M.** (2024). *Hexagonal Architecture Explained: How the Ports & Adapters Architecture Simplifies Your Life, and How to Implement It.* Humans & Technology Press. ISBN 978-1-7375197-8-2. The book treatment of the pattern by its author.
16. **Martin, R. C.** (2017). *Clean Architecture: A Craftsman's Guide to Software Structure and Design.* Prentice Hall. The book-length expansion of the 2012 article.
