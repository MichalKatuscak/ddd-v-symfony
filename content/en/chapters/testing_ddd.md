---
route: testing_ddd
path: /en/testing
title: Testing DDD
page_title: "Testing DDD Code in Symfony | DDD Symfony"
meta_description: "Testing DDD code in Symfony: unit tests of aggregates, Doctrine integration tests, in-memory repositories, domain event tests, and architecture tests (Deptrac)."
meta_keywords: "DDD testing, PHPUnit, unit tests, integration tests, functional tests, InMemory repository, test doubles, domain events, Deptrac, phparkitect, KernelTestCase, WebTestCase, Symfony tests, test pyramid, coverage, messenger-test, async testing"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Testing DDD
schema_type: TechArticle
schema_headline: "Testing DDD Code in Symfony"
chapter_number: "17"
category: Practice
deck: "Testing DDD code in Symfony: unit tests of the domain layer, InMemory repositories, integration tests with Doctrine, functional API tests, domain event tests, and architecture tests."
reading_time: 31
difficulty: 3
github_examples: Chapter08_Testing
---

## 17.01 Testing philosophy in DDD {#filozofie-testovani}

In DDD, the domain layer depends on neither the framework nor the database, so it can be tested directly from PHPUnit
without booting the Symfony kernel. That is the main practical difference from traditional layered architectures,
where unit tests need the container and each of them pays for the bootstrap. Without the kernel, a single test is an
order of magnitude faster, and the whole domain suite is worth running after every change, not only in CI. The building
blocks of the domain layer are described in the [DDD Building Blocks](/zakladni-koncepty) chapter: entities, value objects,
aggregates, and domain events.

:::diagram{fig="17.1-A" title="Test pyramid for a DDD application – the ratio and content of each layer" src="images/diagrams/18_testing_ddd/test_pyramid.svg"}
:::

:::callout{type="note"}
### Why DDD is easy to test

Domain classes (entities, value objects, aggregates) are plain PHP objects with no dependency on the framework. They need neither the Symfony container, Doctrine, nor the HTTP stack. They receive dependencies exclusively through the constructor (constructor injection), never from static global objects, so a test can swap them for test doubles. The logic sits in domain objects, not scattered across controllers and templates, and the tests therefore cover the behavior that matters. Value objects and aggregates also guard their invariants already in the constructor or in factory methods, so both the valid and the invalid state can be tested.
:::

### Test pyramid for DDD

The test pyramid (a concept popularized by Mike Cohn in *Succeeding with Agile*, 2009
[[1]](https://www.mountaingoatsoftware.com/blog/the-forgotten-layer-of-the-test-automation-pyramid))
splits a test suite into three layers. They differ in speed, in the degree of isolation, and in how much code a single test covers:

:::callout{type="note"}
### Layers of the test pyramid

- **Unit tests – domain layer (base of the pyramid, the most tests)**
  They test isolated domain objects: value objects, entities, aggregates, and domain services.
  They need neither a database nor the framework. They are fast (hundreds of tests per second).
  Goal: verify domain rules and invariants.
- **Integration tests – infrastructure layer (middle of the pyramid)**
  They test how domain code works with infrastructure: Doctrine repositories, email senders, messaging systems.
  They require a database or other external resources. They are slower, but they verify mapping and persistence.
  Goal: verify that the infrastructure implements the domain interfaces correctly.
- **Functional tests – application layer / API (top of the pyramid, the fewest tests)**
  They test whole use cases through the HTTP layer or directly through application services.
  They simulate the users of the application. They are the slowest and the most brittle.
  Goal: verify the integration of all layers in the main scenarios.
:::

### The ratio of layers is not a constant

The pyramid says there should be fewer slow tests than fast ones. It does not say in what ratio. Fowler therefore
sets an opposite against it, the **ice-cream cone**: a suite dominated by slow tests through the UI. It falls apart for three
reasons: the build takes a long time, a small change to the system breaks many tests at once, and running headless in a pipeline
is problematic [[2]](https://martinfowler.com/bliki/TestPyramid.html). Ham Vocke keeps the shape of the pyramid,
but the names of Cohn's layers do not matter to him. He insists on two things: tests should have different
granularity, and the higher up the pyramid, the fewer of them there should be. He takes integration tests narrowly – each one verifies
a single integration point and replaces the rest with test doubles [[3]](https://martinfowler.com/articles/practical-test-pyramid.html).

For a DDD project, this yields a rule of thumb: the center of gravity of the suite follows the thickness of the domain logic. A Bounded Context
with a rich model can carry a wide base of unit tests. A context that only translates HTTP requests
into database queries has no such base, and its guarantee rests on integration tests. Kent C. Dodds builds on the same
reasoning with the **Testing Trophy** alternative, which puts the largest investment into the integration layer
[[4]](https://kentcdodds.com/blog/the-testing-trophy-and-testing-classifications). It is formulated
for JavaScript, but the question of how much logic is actually tested in isolation applies to PHP too.

:::callout{type="note"}
### Testing strategy – what to test on each layer

- **Domain layer:** Validation logic of value objects, entity invariants, transactional consistency of aggregates, emitting domain events, domain exceptions.
- **Application layer:** Command handlers and query handlers with fake (InMemory) repositories; the test verifies the repository state and the dispatched events after the use case runs. Translating a unique constraint into a domain exception belongs in an integration test against the database.
- **Infrastructure layer:** Correct Doctrine mapping, repository queries, transactions, calls to external APIs.
- **Presentation layer:** Correct HTTP status codes, response format, authentication, and authorization.
:::

## 17.02 Unit tests of the domain layer {#unit-testy-domeny}

Unit tests of the domain layer cover the largest share of the code and run in milliseconds. All they need is
PHPUnit and the domain classes themselves; they need no kernel, database, or fixtures.

The examples in this chapter target PHPUnit 13 and PHP 8.4. This time the version matters more than usual. PHPUnit 12
removed support for metadata in doc comments, so `@dataProvider`, `@covers`, `@test`, and `@group` are no
longer instructions for the framework – they remain ordinary comments. Metadata is written with attributes from the
`PHPUnit\Framework\Attributes` namespace: `#[DataProvider]`, `#[TestWith]`, `#[CoversClass]`, `#[Group]`, `#[Test]`
[[5]](https://docs.phpunit.de/en/12.4/attributes.html). A test with `@dataProvider` carried over from a tutorial for
PHPUnit 9 ends with an error about a missing method argument. `@test` is trickier: a method without the `test` prefix
silently stops running.

### Testing value objects

A value object test verifies three things: invalid input throws the corresponding exception, two instances
with the same value are equal via `equals()`, and the object stays immutable – a different value means
a new instance.

:::callout{type="pattern"}
### Example: a test for the Email value object (PHPUnit)

:::code{language="php" filename="tests/UserManagement/Domain/ValueObject/EmailTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Domain\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use App\UserManagement\Domain\ValueObject\Email;

final class EmailTest extends TestCase
{
    public function testCreatesValidEmail(): void
    {
        $email = new Email('jan.novak@example.com');

        $this->assertSame('jan.novak@example.com', $email->value);
    }

    public function testNormalizesToLowercase(): void
    {
        // Normalization is done by the named factory, not the constructor
        $email = Email::fromUserInput('Jan.Novak@EXAMPLE.COM');

        $this->assertSame('jan.novak@example.com', $email->value);
    }

    #[DataProvider('invalidInputs')]
    public function testThrowsExceptionForInvalidInput(string $input): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Email($input);
    }

    /**
     * Since PHPUnit 11, a data provider must be static and public.
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'no at sign'     => ['not-an-email'];
        yield 'empty string'   => [''];
        yield 'missing domain' => ['jan@'];
        yield 'inner space'    => ['jan novak@example.com'];
    }

    public function testEqualityBySameValue(): void
    {
        $email1 = new Email('jan@example.com');
        $email2 = new Email('jan@example.com');

        $this->assertTrue($email1->equals($email2));
    }

    public function testInequalityForDifferentValues(): void
    {
        $email1 = new Email('jan@example.com');
        $email2 = new Email('petr@example.com');

        $this->assertFalse($email1->equals($email2));
    }

    public function testImmutabilityViaNewInstance(): void
    {
        $original = new Email('jan@example.com');
        // Value objects are immutable – a change requires a new instance
        $different = new Email('petr@example.com');

        $this->assertSame('jan@example.com', $original->value);
        $this->assertSame('petr@example.com', $different->value);
        $this->assertFalse($original->equals($different));
    }
}
:::
:::

Named keys in the data provider show up in the PHPUnit output, so a failing case is visible
without reading the test: `EmailTest::testThrowsExceptionForInvalidInput@missing domain with data ('jan@')`.
For one or two inputs, the `#[TestWith([''])]` attribute directly above the method is enough; a separate
provider pays off from three cases up.

### Testing entities

An entity test verifies what the entity does, not what its properties look like. It calls a public method, checks
the resulting state through other public methods, and, for forbidden operations, expects a specific domain exception.
Accessing private properties through reflection is a sign that the test follows the implementation instead of the behavior.

:::callout{type="pattern"}
### Example: a test for the User entity

:::code{language="php" filename="tests/UserManagement/Domain/Model/UserTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Domain\Model;

use PHPUnit\Framework\TestCase;
use App\UserManagement\Domain\Event\UserRegistered;
use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserName;

final class UserTest extends TestCase
{
    private UserId $userId;
    private Email $email;

    protected function setUp(): void
    {
        $this->userId = UserId::generate();
        $this->email  = new Email('jan@example.com');
    }

    public function testRegistrationRecordsExactlyOneUserRegistered(): void
    {
        $user = User::register($this->userId, new UserName('Jan Novák'), $this->email, HashedPassword::fromPlainText('StrongPassword123'));

        $events = $user->releaseEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(UserRegistered::class, $events[0]);
        $this->assertSame($this->userId->value, $events[0]->userId); // the event carries primitives
        $this->assertSame('jan@example.com', $events[0]->email);
    }

    public function testRegistrationExposesGivenValues(): void
    {
        $user = User::register($this->userId, new UserName('Jan Novák'), $this->email, HashedPassword::fromPlainText('StrongPassword123'));

        $this->assertTrue($this->userId->equals($user->id));
        $this->assertTrue($this->email->equals($user->email()));
        $this->assertSame('Jan Novák', (string) $user->name());
    }

    public function testRenamesUser(): void
    {
        $user = User::register($this->userId, new UserName('Jan Novák'), $this->email, HashedPassword::fromPlainText('StrongPassword123'));

        $user->rename(new UserName('Jan Nový'));

        $this->assertSame('Jan Nový', (string) $user->name());
    }

    public function testRenameWithSameNameChangesNothing(): void
    {
        $user = User::register($this->userId, new UserName('Jan Novák'), $this->email, HashedPassword::fromPlainText('StrongPassword123'));
        $user->releaseEvents(); // empties the buffer – registration recorded UserRegistered

        $user->rename(new UserName('Jan Novák'));

        // Idempotence: the aggregate ignores the same name and records nothing
        $this->assertSame('Jan Novák', (string) $user->name());
        $this->assertCount(0, $user->releaseEvents());
    }

    public function testChangesEmailAddress(): void
    {
        $user     = User::register($this->userId, new UserName('Jan Novák'), $this->email, HashedPassword::fromPlainText('StrongPassword123'));
        $newEmail = new Email('new@example.com');

        $user->changeEmail($newEmail);

        $this->assertTrue($newEmail->equals($user->email()));
    }

    public function testEmailRemainsUnchangedWhenSameValueProvided(): void
    {
        $user = User::register($this->userId, new UserName('Jan Novák'), $this->email, HashedPassword::fromPlainText('StrongPassword123'));
        $user->releaseEvents(); // empties the buffer – registration recorded UserRegistered

        $user->changeEmail(new Email('jan@example.com'));

        // Same email – the aggregate changed nothing and recorded nothing
        $this->assertTrue($this->email->equals($user->email()));
        $this->assertCount(0, $user->releaseEvents());
    }
}
:::
:::

:::callout{type="note"}
**Note:** The test targets the canonical `User` from the
[Implementation in Symfony 8](/implementace-v-symfony) chapter, which has no account activation.
The extended model with `VerificationToken`, the `activate()` method, and the
`UserAlreadyActivatedException` exception is introduced in the [Migrating from CRUD to DDD](/migrace-z-crud) chapter,
and its test is there too.
:::

### Testing aggregates

An aggregate protects the consistency of a group of entities and emits domain events. An aggregate test therefore verifies
two things: the transactional invariants (rules that hold for the whole aggregate after every operation) and that
the operation emitted the expected events in the right order.

:::callout{type="pattern"}
### Example: a test for the Order aggregate

:::code{language="php" filename="tests/Ordering/Domain/Model/OrderTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Domain\Model;

use PHPUnit\Framework\TestCase;
use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Money;
use App\SharedKernel\Domain\Currency;
use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Ordering\Domain\Event\OrderItemAdded;
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;

final class OrderTest extends TestCase
{
    public function testAddsItemToOrder(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());

        $order->addItem(ProductId::generate(), 2, new Money(49900, Currency::CZK));

        $events = $order->releaseEvents();

        $this->assertSame(99800, $order->totalAmount()->amountInCents); // 49,900 × 2
        $this->assertSame(Currency::CZK, $order->totalAmount()->currency);
        $this->assertInstanceOf(OrderItemAdded::class, $events[1]);     // [0] is OrderPlaced
        $this->assertSame(2, $events[1]->quantity);
    }

    public function testThrowsExceptionWhenConfirmingEmptyOrder(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());

        $this->expectException(EmptyOrderException::class);

        $order->confirm();
    }

    public function testConfirmsOrderSuccessfully(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());
        $order->addItem(ProductId::generate(), 1, new Money(10000, Currency::CZK));

        $order->confirm();

        $this->assertSame(OrderStatus::Confirmed, $order->status);
    }

    public function testThrowsExceptionWhenConfirmingAlreadyConfirmedOrder(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());
        $order->addItem(ProductId::generate(), 1, new Money(10000, Currency::CZK));
        $order->confirm();

        $this->expectException(InvalidOrderStateTransitionException::class);

        $order->confirm();
    }

    public function testReleasesRecordedEventsInOrder(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());
        $order->addItem(ProductId::generate(), 1, new Money(10000, Currency::CZK));
        $order->confirm();

        $events = $order->releaseEvents();

        $this->assertCount(3, $events); // OrderPlaced + OrderItemAdded + OrderConfirmed
        $this->assertInstanceOf(OrderPlaced::class, $events[0]);
        $this->assertInstanceOf(OrderItemAdded::class, $events[1]);
        $this->assertInstanceOf(OrderConfirmed::class, $events[2]);
    }
}
:::
:::

## 17.03 Testing domain events {#testovani-domain-events}

Domain events are how an aggregate talks to the rest of the system. A test therefore verifies directly what
the aggregate emits after an operation: the event type, its data, and the order within a single transaction. Relying on
a side effect of the event dispatcher is brittle and adds a needless dependency to a unit test. For systems
that use events as the source of truth, the [Event Sourcing](/event-sourcing) chapter describes complementary strategies
for testing auditability and projection rebuilds.

:::callout{type="note"}
### The “Record and Verify Events” pattern

Aggregates collect emitted events internally in a private array (see the `AggregateRoot` base class or trait).
The `releaseEvents()` method returns all accumulated events and clears the array. A unit test thus needs
no event dispatcher or bus: it calls a domain operation and checks the content of the returned events.
:::

:::callout{type="pattern"}
### Example: a trait for testing domain events

:::code{language="php" filename="tests/Shared/Domain/DomainEventAssertions.php + tests/Ordering/Domain/Model/OrderEventsTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Shared\Domain;

/**
 * Reusable trait for verifying domain events in unit tests.
 * Usage: `use DomainEventAssertions;` in a TestCase class.
 *
 * Events are typed as `object`, not as a common base class.
 * The canonical `AggregateRoot::record(object $event)` requires
 * no ancestor. Only the events from the Event Sourcing chapter extend
 * `DomainEvent`, so binding the assertions to it would limit them to that model.
 */
trait DomainEventAssertions
{
    /**
     * Asserts that the event collection contains exactly one event of the given type.
     *
     * @param array<object> $events
     */
    protected function assertSingleEventOfType(string $expectedType, array $events): object
    {
        $matching = array_filter($events, fn(object $e) => $e instanceof $expectedType);

        $this->assertCount(
            1,
            $matching,
            sprintf('Expected exactly one event of type %s, found %d.', $expectedType, count($matching))
        );

        return array_values($matching)[0];
    }

    /**
     * Asserts that the event collection contains no event of the given type.
     *
     * @param array<object> $events
     */
    protected function assertNoEventOfType(string $unexpectedType, array $events): void
    {
        $matching = array_filter($events, fn(object $e) => $e instanceof $unexpectedType);

        $this->assertCount(
            0,
            $matching,
            sprintf('Expected no event of type %s, but found one.', $unexpectedType)
        );
    }

    /**
     * Asserts the exact order of emitted events.
     *
     * @param array<class-string>  $expectedTypes
     * @param array<object> $events
     */
    protected function assertEventSequence(array $expectedTypes, array $events): void
    {
        $actualTypes = array_map(fn(object $e) => $e::class, $events);

        $this->assertSame(
            $expectedTypes,
            $actualTypes,
            'The order of domain events does not match the expectation.'
        );
    }
}

// --- Second file: an example of using the trait in a test ---
// PHPUnit finds tests by the Test.php suffix, so in practice this is a file of its own.

namespace App\Tests\Ordering\Domain\Model;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Money;
use App\SharedKernel\Domain\Currency;
use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Tests\Shared\Domain\DomainEventAssertions;

final class OrderEventsTest extends \PHPUnit\Framework\TestCase
{
    use DomainEventAssertions;

    public function testOrderPlacedEventContainsCorrectData(): void
    {
        $orderId    = OrderId::generate();
        $customerId = CustomerId::generate();
        $order      = Order::place($orderId, $customerId);
        $order->addItem(ProductId::generate(), 3, new Money(25000, Currency::CZK));

        $events       = $order->releaseEvents();
        $createdEvent = $this->assertSingleEventOfType(OrderPlaced::class, $events);

        // Verifying the event data
        $this->assertTrue($orderId->equals($createdEvent->orderId));
        $this->assertTrue($customerId->equals($createdEvent->customerId));
        $this->assertNotNull($createdEvent->occurredAt);
    }

    public function testNoOrderConfirmedEventWhenOrderNotConfirmed(): void
    {
        $order = Order::place(OrderId::generate(), CustomerId::generate());
        $order->addItem(ProductId::generate(), 1, new Money(10000, Currency::CZK));

        $events = $order->releaseEvents();

        $this->assertNoEventOfType(OrderConfirmed::class, $events);
    }
}
:::
:::

### Given-when-then over an event stream

In an event-sourced aggregate, the state is derived from history, so the test is written differently. The input is not
a constructor but a stream of events: **given** is the history, **when** is the call of a domain method, and **then**
is the events recorded by exactly that operation. The `EventSourcedAggregate` base class with the `recordEvent()`
and `reconstituteFromEvents()` methods is defined in the
[PHP: the EventSourcedAggregate base class](/event-sourcing#es-aggregate-base-heading) section of the Event Sourcing chapter.

Reconstruction from history applies the state but records nothing – `releaseEvents()` returns an empty array afterward.
The assertion therefore relates only to what the tested operation added.

:::callout{type="pattern"}
### Example: a given-when-then test of an event-sourced aggregate

:::code{language="php" filename="tests/Ordering/Domain/OrderEventSourcingTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Domain;

use PHPUnit\Framework\TestCase;
use App\Ordering\EventSourced\Order;
use App\Ordering\EventSourced\OrderItem;
use App\Ordering\EventSourced\Event\OrderConfirmed;
use App\Ordering\EventSourced\Event\OrderPlaced;
use App\Ordering\EventSourced\Event\OrderItemAdded;
use App\Ordering\EventSourced\Exception\EmptyOrderException;
use App\SharedKernel\Domain\Event\DomainEvent;

final class OrderEventSourcingTest extends TestCase
{
    public function testConfirmingOrderWithItemRecordsOrderConfirmed(): void
    {
        // given
        $order = $this->given(
            OrderPlaced::create('order-1', 'customer-1'),
            OrderItemAdded::create('order-1', new OrderItem(
                productId: 'product-1',
                quantity: 2,
                unitPriceInCents: 49900,
            )),
        );

        // when
        $order->confirm();

        // then
        $this->assertRecorded([OrderConfirmed::class], $order);
        $this->assertSame(3, $order->version()); // two historical events + one new
    }

    public function testConfirmingEmptyOrderRecordsNothing(): void
    {
        $order = $this->given(OrderPlaced::create('order-1', 'customer-1'));

        try {
            $order->confirm();
            $this->fail('Expected EmptyOrderException.');
        } catch (EmptyOrderException) {
            // expected
        }

        $this->assertRecorded([], $order);
    }

    /** given: the stream history the aggregate is reconstituted from. */
    private function given(DomainEvent ...$history): Order
    {
        return Order::reconstituteFromEvents($history);
    }

    /**
     * then: types of the events recorded only by the tested operation.
     *
     * @param array<class-string> $expected
     */
    private function assertRecorded(array $expected, Order $order): void
    {
        $actual = array_map(fn (DomainEvent $event) => $event::class, $order->releaseEvents());

        $this->assertSame($expected, $actual);
    }
}
:::
:::

The second test guards a rule that weighs more here than in a state-stored aggregate: a failed operation must not
leave an event in the buffer. In an event-sourced aggregate, the events are the state itself. If `confirm()` recorded `OrderConfirmed`
before checking the invariant, the repository would write the event to the stream on the next save, and the history would claim something that never happened.

## 17.04 Test doubles and InMemory repositories {#test-doubles}

A test double is the general name for a replacement of a real dependency in a test. The taxonomy of five types – dummy, stub,
spy, mock, and fake – was introduced by Gerard Meszaros in *xUnit Test Patterns: Refactoring Test Code*
(Addison-Wesley, 2007) [[6]](http://xunitpatterns.com/); Fowler brought it to wider attention with the article
*Mocks Aren't Stubs* [[7]](https://martinfowler.com/articles/mocksArentStubs.html). With PHPUnit you work
mainly with four of them (stub, mock, fake, spy). Each leads to a different style of test and a different resilience
to refactoring.

:::callout{type="note"}
### Types of test doubles and their use in DDD

- **Stub** – Returns prepared answers without logic. It fits when a dependency has to return a specific value, but it does not matter whether and how many times it was called. Example: `$stub->method('findById')->willReturn($user)`.
- **Mock** – A stub with call verification. It verifies that a specific method was called with specific arguments exactly n times. Suitable for verifying side effects (a repository call, sending an email). Example: `$mock->expects($this->once())->method('save')`.
- **Fake** – A full but simplified implementation of an interface (typically in-memory). It does not depend on a database but behaves like the real implementation. For DDD repositories, this is the recommended choice: tests stay readable without configuring mocks.
- Less common is the **spy**: it resembles a mock, but the verification happens only after the action (post-assertion style).
:::

:::callout{type="note"}
### Why a fake (InMemory) for repositories, not a mock

- Tests are more readable because they need no `expects()->method()->with()->willReturn()` configuration.
- An InMemory repository can be shared between a command handler and a query handler in one test, so the test verifies the real flow of data.
- When an interface signature changes, the IDE and static analysis warn you immediately, unlike mocks configured through strings.
- A mock guards an implementation detail (which methods get called); a fake guards behavior (what happens to the data).
:::

Behind this recommendation stands Fowler's distinction between two ways of verification. *State verification* checks
the state of the system after an action; *behavior verification* checks that the expected calls to collaborators took place.
Of the five types of doubles, only the mock insists on behavior verification – the others usually make do with checking state.
A fake repository belongs to the style Fowler calls
classical TDD: real objects wherever possible, and doubles only at the boundaries of the system.

:::callout{type="pattern"}
### Example: the InMemoryUserRepository implementation

:::code{language="php" filename="tests/UserManagement/Infrastructure/Repository/InMemoryUserRepository.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Infrastructure\Repository;

use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\Repository\UserRepository;

/**
 * InMemory implementation of UserRepository for tests that run without a database.
 * Simulates the behavior of the Doctrine repository without needing a database.
 */
final class InMemoryUserRepository implements UserRepository
{
    /** @var array<string, User> */
    private array $storage = [];

    public function save(User $user): void
    {
        // An approximation of the unique index on the `email` column. In production,
        // the database enforces it and the handler translates UniqueConstraintViolationException;
        // the fake enforces it itself so that the test does not need a running DB.
        $existing = $this->findByEmail($user->email());
        if ($existing !== null && !$existing->id->equals($user->id)) {
            throw DuplicateEmailException::with($user->email());
        }

        $this->storage[(string) $user->id] = $user;
    }

    public function findById(UserId $id): ?User
    {
        return $this->storage[(string) $id] ?? null;
    }

    public function findByEmail(Email $email): ?User
    {
        foreach ($this->storage as $user) {
            if ($user->email()->equals($email)) {
                return $user;
            }
        }

        return null;
    }

    public function remove(User $user): void
    {
        unset($this->storage[(string) $user->id]);
    }

    /** Helper method for assertions in tests. */
    public function count(): int
    {
        return count($this->storage);
    }

    /** @return array<User> */
    public function all(): array
    {
        return array_values($this->storage);
    }
}
:::
:::

:::callout{type="pattern"}
### Example: a command handler test with InMemoryRepository

:::code{language="php" filename="tests/UserManagement/Registration/Command/RegisterUserHandlerTest.php (variant with InMemoryRepository)"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Registration\Command;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use App\UserManagement\Registration\Command\RegisterUser;
use App\UserManagement\Registration\Command\RegisterUserHandler;
use App\UserManagement\Domain\Exception\DuplicateEmailException;
use App\UserManagement\Domain\ValueObject\Email;
use App\Tests\UserManagement\Infrastructure\Repository\InMemoryUserRepository;

final class RegisterUserHandlerTest extends TestCase
{
    private InMemoryUserRepository $userRepository;
    private RegisterUserHandler $handler;

    protected function setUp(): void
    {
        $this->userRepository = new InMemoryUserRepository();
        // The handler calls flush() to translate the unique violation. The fake repository
        // does not deal with it, so a stub EntityManager that does nothing is enough.
        //
        // Mind the boundary of this test: the fake throws DuplicateEmailException
        // straight from save(), whereas production gets it only from flush() as a
        // UniqueConstraintViolationException, which the handler then translates.
        // The test thus verifies the handler's reaction to the exception, not the translation.
        // The translation needs an integration test against a real database.
        //
        // The event bus is a stub too. dispatch() has the return type Envelope, which is
        // final, so PHPUnit cannot fake it automatically – without willReturn(),
        // the stub would return null and the call would fail with a TypeError. What the handler dispatches
        // is not verified by this test; that is what messenger-test later in the chapter is for.
        $eventBus = $this->createStub(MessageBusInterface::class);
        $eventBus->method('dispatch')->willReturn(new Envelope(new \stdClass()));

        $this->handler = new RegisterUserHandler(
            $this->userRepository,
            $this->createStub(EntityManagerInterface::class),
            $eventBus,
        );
    }

    public function testRegistersNewUser(): void
    {
        $command = new RegisterUser(
            name: 'Jan Novák',
            email: 'jan@example.com',
            password: 'StrongPassword123!'
        );

        ($this->handler)($command);

        $this->assertSame(1, $this->userRepository->count());

        $user = $this->userRepository->findByEmail(new Email('jan@example.com'));
        $this->assertNotNull($user);
        $this->assertSame('jan@example.com', $user->email()->value);
        $this->assertSame('Jan Novák', (string) $user->name());
    }

    public function testNormalizesEmailBeforeRegistration(): void
    {
        $command = new RegisterUser(name: 'Jan Novák', email: 'Jan@Example.com', password: 'StrongPassword123');

        ($this->handler)($command);

        // The handler passed the input through Email::fromUserInput(); the stored email is lowercase
        $this->assertNotNull($this->userRepository->findByEmail(new Email('jan@example.com')));
    }

    public function testThrowsExceptionWhenEmailAlreadyTaken(): void
    {
        $command = new RegisterUser(name: 'Jan Novák', email: 'jan@example.com', password: 'StrongPassword123');
        ($this->handler)($command); // first registration

        $this->expectException(DuplicateEmailException::class);

        ($this->handler)($command); // duplicate registration
    }

    public function testDoesNotPersistUserWhenEmailAlreadyTaken(): void
    {
        $command = new RegisterUser(name: 'Jan Novák', email: 'jan@example.com', password: 'StrongPassword123');
        ($this->handler)($command);

        try {
            ($this->handler)($command);
        } catch (DuplicateEmailException) {
            // expected
        }

        $this->assertSame(1, $this->userRepository->count());
    }
}
:::
:::

Here the InMemory repository only approximates email uniqueness: it checks it in memory and throws
`DuplicateEmailException` right away. The final guarantee comes from the unique constraint in the database –
the canonical handler translates its violation into the same exception
(see [the race condition in the naive variant](/implementace-v-symfony#register-race-heading)).
The test verifies the handler's behavior, not the handling of concurrency, which is why a stub `EntityManager` is enough.

:::callout{type="warn"}
### Overusing mocks

Mocking every dependency leads to *overspecified* tests.
Such tests verify implementation details rather than behavior, and they stop passing with every refactoring,
even when the behavior of the system has not changed. For repositories, InMemory fake implementations have proven themselves; mocks
belong only where side effects are verified (sending an email, calling an external API).
:::

### Test data: a builder instead of a repeated constructor

The tests in the previous examples repeat the same call in every method:
`User::register($id, new UserName('Jan Novák'), $email, HashedPassword::fromPlainText('StrongPassword123'))`. For the test,
one argument matters; the rest is there because the constructor requires it. Once a fifth
parameter appears, all tests change at once.

The solution is the **Test Data Builder** by Steve Freeman and Nat Pryce from *Growing Object-Oriented
Software, Guided by Tests* (Addison-Wesley, 2009)
[[8]](http://www.growing-object-oriented-software.com/). The builder has a field for each constructor
parameter, initialized to a safe value, chainable methods for overriding these fields,
and a `build()` method that assembles the target object from them. Optionally, it adds a static factory method
so that the test makes it obvious at first sight what is being built; the authors show it on an `OrderBuilder`
with an `anOrder()` method. They sum up the benefit in three points: the builder wraps the syntactic noise around creating
objects, keeps the default case simple and special cases only slightly more complex, and shields tests from changes
to the object's structure – after adding a parameter, a single place changes. The example below shows the builder on the `Order` aggregate, which is where the authors demonstrate it.

:::callout{type="pattern"}
### Example: a Test Data Builder for the Order aggregate

:::code{language="php" filename="tests/Ordering/Domain/Builder/OrderBuilder.php"}
<?php

declare(strict_types=1);

namespace App\Tests\Ordering\Domain\Builder;

use App\Ordering\Domain\Model\Order;
use App\SharedKernel\Domain\Currency;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\SharedKernel\Domain\Money;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;

final class OrderBuilder
{
    private OrderId $orderId;
    private CustomerId $customerId;

    /** @var list<array{ProductId, int, Money}> */
    private array $items = [];

    private bool $confirmed = false;

    private function __construct()
    {
        // Safe defaults – the test sets only what it cares about
        $this->orderId    = OrderId::generate();
        $this->customerId = CustomerId::generate();
    }

    public static function anOrder(): self
    {
        return new self();
    }

    public function forCustomer(CustomerId $customerId): self
    {
        $this->customerId = $customerId;

        return $this;
    }

    public function withItem(int $quantity = 1, ?Money $unitPrice = null): self
    {
        $this->items[] = [
            ProductId::generate(),
            $quantity,
            $unitPrice ?? new Money(49900, Currency::CZK),
        ];

        return $this;
    }

    public function confirmed(): self
    {
        $this->confirmed = true;

        return $this;
    }

    public function build(): Order
    {
        $order = Order::place($this->orderId, $this->customerId);

        // An order without items cannot be confirmed, so a default item is the safe value
        $items = $this->items !== []
            ? $this->items
            : [[ProductId::generate(), 1, new Money(49900, Currency::CZK)]];

        foreach ($items as [$productId, $quantity, $unitPrice]) {
            $order->addItem($productId, $quantity, $unitPrice);
        }

        if ($this->confirmed) {
            $order->confirm();
        }

        return $order;
    }
}

/*
 * Usage in a test – it belongs inside the test method. If these lines
 * stayed at file level, PHP would execute them when autoloading the class,
 * and every test using the builder would also build one extra order on the side.
 *
 * $order = OrderBuilder::anOrder()
 *     ->forCustomer(CustomerId::generate())
 *     ->withItem(quantity: 3, unitPrice: new Money(25000, Currency::CZK))
 *     ->confirmed()
 *     ->build();
 *
 * // building the aggregate emitted events; the test empties the buffer
 * $order->releaseEvents();
 */
:::
:::

The builder is mutable, so each test calls `anOrder()` again; an instance shared between tests is
a source of order dependencies that are hard to track down.

An older related pattern is the **Object Mother** (Peter Schuh, Stephanie Punke, *ObjectMother: Easing Test
Object Creation In XP*, XP Universe, 2001): a named factory method returns a ready-made fixture,
for example `OrderMother::confirmedOrder()`. It reads well as long as the variants do not multiply. Fowler criticizes it
for two things [[9]](https://martinfowler.com/bliki/ObjectMother.html): many tests bind to the exact data
of a single fixture, and after the classes change, all mothers have to be migrated at once. The builder dissolves this pressure
by letting the caller compose the variant.

In Symfony, fixtures that are meant to end up in the database are handled by `zenstruck/foundry`
[[10]](https://github.com/zenstruck/foundry). The notation `OrderFactory::new()->confirmed()->create()`
is the same pattern wrapped in a Doctrine integration. Domain unit tests do not need persistence and make do
with a builder; factories belong in the integration and functional tests of the next two sections.

## 17.05 Integration tests with Doctrine {#integracni-testy}

Integration tests answer a question that unit tests cannot cover: whether the Doctrine mapping, repository
queries, and transactions really do what their interface promises. The default choice is the same
database engine as in production, running in a container. SQLite in-memory is faster, but it differs
in its type system, in the behavior of unique constraints, and in transaction semantics – precisely in what
an integration test is supposed to verify. It remains a deliberate shortcut for fast feedback during local development,
not the configuration CI stands on.

The Doctrine and the InMemory implementations fulfill the same interface contract: `findById(UserId $id): ?User`
returns `null` when nothing is found, the same as the InMemory variant from the [section on test doubles](#test-doubles).
The book keeps both conventions, each for a different case. A command handler that necessarily needs the aggregate
by its identity calls `get()` and gets a domain exception when it is not found
(`OrderNotFoundException::withId()` from `Domain\Exception`). Returning `null` is left to the `find…()` methods
where absence is not an error, for example `findByEmail()` during registration.

:::callout{type="note"}
### KernelTestCase vs. WebTestCase

- **KernelTestCase** – Boots the Symfony kernel without the HTTP layer. It fits for testing
  Doctrine repositories, services from the DI container, and other infrastructure components. Faster than WebTestCase.
- **WebTestCase** – Boots the kernel and a simulated HTTP client. Suitable for functional tests
  of controllers and API endpoints. Slower, but it tests the whole stack.
:::

:::callout{type="note"}
### A transaction and a rollback after each test

The most direct way to isolate integration tests is to wrap each test in a database transaction
and roll it back when it finishes. The
`dama/doctrine-test-bundle` bundle provides this [[11]](https://github.com/dmaicher/doctrine-test-bundle): it registers
a PHPUnit extension and wraps each test in a transaction using a decorator over `Connection`, without touching
the test code. Without transactional isolation, each test would leave data behind in the database and the tests would
affect each other.
:::

The bundle needs two registrations: in `config/bundles.php` (see [Configuration and running](#pokryti-a-best-practices))
and in the PHPUnit configuration as a bootstrap extension:

:::callout{type="pattern"}
### Example: registering the DAMA extension in phpunit.dist.xml

:::code{language="xml" filename="phpunit.dist.xml (excerpt: extensions)"}
<extensions>
    <bootstrap class="DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension"/>
</extensions>
:::
:::

:::callout{type="warn"}
### Where transactional isolation stops working

The bundle holds a single static DBAL connection for the whole run of the process and rolls back after each test.
That leads to its main limitation: in MySQL and MariaDB, **DDL statements** (`ALTER TABLE`, `DROP TABLE`)
implicitly commit the transaction, so the subsequent rollback fails with a message about a nonexistent savepoint.
Tests that change the schema belong outside this suite – the schema is prepared before the test run, not inside it.

The bundle requires the `use_savepoints` option only on DBAL lower than 4. The book targets Doctrine ORM 3
with DBAL 4, where it is not set.
:::

:::callout{type="pattern"}
### Example: an integration test of DoctrineUserRepository

:::code{language="php" filename="tests/UserManagement/Infrastructure/Repository/DoctrineUserRepositoryTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Infrastructure\Repository;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\UserManagement\Domain\Model\User;
use App\UserManagement\Domain\ValueObject\UserId;
use App\UserManagement\Domain\ValueObject\Email;
use App\UserManagement\Domain\ValueObject\HashedPassword;
use App\UserManagement\Domain\ValueObject\UserName;
use App\UserManagement\Infrastructure\Repository\DoctrineUserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Integration test for DoctrineUserRepository.
 * Requires a running database (configured via DATABASE_URL in .env.test).
 * The transactional rollback is handled by dama/doctrine-test-bundle.
 *
 * The repository is taken directly from the container, so it must be
 * public in the test environment – see services_test.yaml below the example. The test
 * container does not hand out a private service that the compilation removed,
 * and get() ends with a ServiceNotFoundException.
 */
final class DoctrineUserRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrineUserRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
        $this->repository    = self::getContainer()->get(DoctrineUserRepository::class);
    }

    public function testPersistsAndRetrievesUser(): void
    {
        $userId = UserId::generate();
        $email  = new Email('integration@example.com');
        $user   = User::register($userId, new UserName('Test User'), $email, HashedPassword::fromPlainText('StrongPassword123'));

        $this->repository->save($user);
        // save() only persists; the write to the DB is triggered by flush(). In this book,
        // the handler owns the flush, so the test has to call it itself.
        $this->entityManager->flush();
        $this->entityManager->clear(); // clears the identity map – otherwise the read would not hit the DB

        $retrieved = $this->repository->findById($userId);

        $this->assertNotNull($retrieved);
        $this->assertTrue($userId->equals($retrieved->id));
        $this->assertTrue($email->equals($retrieved->email()));
    }

    public function testReturnsNullForNonExistentUser(): void
    {
        $this->assertNull($this->repository->findById(UserId::generate()));
    }

    public function testFindsByEmailAddress(): void
    {
        $email = new Email('search@example.com');
        $user  = User::register(UserId::generate(), new UserName('Test User'), $email, HashedPassword::fromPlainText('StrongPassword123'));

        $this->repository->save($user);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $found = $this->repository->findByEmail($email);

        $this->assertNotNull($found);
        $this->assertTrue($email->equals($found->email()));
    }

    public function testFindByEmailSeesUserOnlyAfterFlush(): void
    {
        $email = new Email('exists@example.com');
        $user  = User::register(UserId::generate(), new UserName('Test User'), $email, HashedPassword::fromPlainText('StrongPassword123'));

        // findOneBy() queries the database; a persisted but unwritten User is not there yet.
        $this->repository->save($user);
        $this->assertNull($this->repository->findByEmail($email));

        $this->entityManager->flush();

        $this->assertNotNull($this->repository->findByEmail($email));
    }
}
:::
:::

The test container (`static::getContainer()`) also hands out private services, but only those the compilation
did not remove. A service that no other service uses directly is missing from it, and `get()` on it fails. A test that
reaches for a concrete implementation therefore makes it public in the test environment:

:::code{language="yaml" filename="config/services_test.yaml"}
services:
    # _defaults is not inherited between files. Without it, this definition replaces
    # the one from services.yaml entirely, the service is built without arguments, and the tests
    # fail with an ArgumentCountError instead of a ServiceNotFoundException.
    _defaults:
        autowire: true
        autoconfigure: true

    # Tests only. In production, the service stays private and is reached
    # through the injected UserRepository interface.
    App\UserManagement\Infrastructure\Repository\DoctrineUserRepository:
        public: true
:::

:::callout{type="warn"}
### Why call `$entityManager->clear()`?

Doctrine keeps an *Identity Map* – an internal cache that returns the same object instance for the same ID
without another database query. Without `clear()`, an integration test could pass even if
the data never made it into the database, because Doctrine would return it from memory. Calling `clear()` between
the write and the read prevents that.
:::

## 17.06 Functional tests of the API and controllers {#funkcni-testy}

A functional test goes through the whole stack: a request arrives at the controller, passes through the application layer, touches
the database, and returns a response. It checks the HTTP status code, the body (typically JSON), the headers, and the behavior on
erroneous input. In DDD, this is the only test layer that verifies that the presentation and application layers
really work together.

:::callout{type="note"}
### WebTestCase in Symfony

`Symfony\Bundle\FrameworkBundle\Test\WebTestCase` provides the `createClient()` method,
which returns an HTTP client that simulates a browser. The client sends GET, POST, PUT, PATCH, and DELETE requests.
The response contains the status code, the body, and the headers – all directly assertable.

Besides the general `assertResponseStatusCodeSame()`, the framework offers dozens of named assertions
(`assertResponseIsSuccessful()`, `assertResponseIsUnprocessable()`, `assertResponseRedirects()`,
assertions over sent emails and Messenger messages). Their full list is in the Symfony
documentation [[12]](https://symfony.com/doc/current/testing.html). Unlike a bare `assertSame()`
over the status code, the framework's assertions also print the response on failure, so you can debug without
an extra `dump()`.
:::

:::callout{type="pattern"}
### Example: a functional test of the registration endpoint

:::code{language="php" filename="tests/UserManagement/Registration/Controller/RegistrationControllerTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Registration\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Functional tests of the registration REST API endpoint.
 * They test the HTTP layer + the whole stack down to the database.
 */
final class RegistrationControllerTest extends WebTestCase
{
    public function testRegistersUserSuccessfully(): void
    {
        $client = static::createClient();

        $client->request(
            method: 'POST',
            uri: '/api/register',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'name'     => 'Jan Novák',
                'email'    => 'new@example.com',
                'password' => 'StrongPassword123!',
            ])
        );

        $this->assertResponseStatusCodeSame(201);
        $this->assertResponseHeaderSame('Content-Type', 'application/json');

        // The command returns nothing, so the controller only confirms the creation.
        $responseData = json_decode($client->getResponse()->getContent(), true);

        $this->assertSame(['status' => 'created'], $responseData);
    }

    public function testReturns422ForInvalidEmail(): void
    {
        $client = static::createClient();

        $client->request(
            method: 'POST',
            uri: '/api/register',
            // Without Accept, the 422 error would be rendered as an HTML page, not JSON.
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode([
                'name'     => 'Jan Novák',
                'email'    => 'not-valid-email',
                'password' => 'StrongPassword123',
            ])
        );

        $this->assertResponseIsUnprocessable();

        // The body has the Problem Details structure (RFC 9457, formerly RFC 7807); violations sit under the `violations` key.
        $responseData = json_decode($client->getResponse()->getContent(), true);

        $this->assertArrayHasKey('violations', $responseData);
        $this->assertSame('email', $responseData['violations'][0]['propertyPath']);
    }

    public function testReturns409WhenEmailAlreadyRegistered(): void
    {
        $client = static::createClient();

        $payload = json_encode(['name' => 'Jan Novák', 'email' => 'existing@example.com', 'password' => 'StrongPassword123!']);

        $client->request('POST', '/api/register',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: $payload
        );
        $this->assertResponseStatusCodeSame(201);

        // second attempt with the same email
        $client->request('POST', '/api/register',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: $payload
        );
        $this->assertResponseStatusCodeSame(409);
    }

    public function testReturns422ForMissingRequiredFields(): void
    {
        $client = static::createClient();

        $client->request(
            method: 'POST',
            uri: '/api/register',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([])
        );

        // The serializer collects missing constructor arguments as violations,
        // so the response is 422, the same as for an invalid format, not 400.
        $this->assertResponseIsUnprocessable();
    }
}
:::
:::

:::callout{type="warn"}
### The scope of functional tests

Functional tests are the slowest and the most brittle, so they cover only the main scenario and the most important
error paths. Edge cases, validation, and domain rules belong in unit tests of the domain layer.
Too many functional tests lengthen the CI/CD pipeline, and developers then become reluctant to run them locally.
:::

## 17.07 Testing asynchronous flows {#testovani-asynchronnich-toku}

Asynchronous processing through Messenger splits a flow into two halves: dispatching a message and processing it
in a worker. The test has to cover both, each separately. The architecture of the buses is described in the
[CQRS](/cqrs#symfony-messenger) chapter, and transactional message handoff in the [Outbox Pattern](/outbox-pattern) chapter.

### In-memory transport

In the test environment, the `in-memory://` transport replaces the real broker. Messages go nowhere;
they stay in the process memory and the test picks them up directly from the container. All it takes is overriding the transport
DSN for the `test` environment:

:::callout{type="pattern"}
### Example: an in-memory transport for tests

:::code{language="yaml" filename="config/packages/test/messenger.yaml"}
framework:
    messenger:
        transports:
            async_commands: 'in-memory://'
            async_events: 'in-memory://'
:::
:::

The examples in this section assume a `UserRegistered` listener that dispatches the `SendWelcomeEmail` command on `command.bus`.
The command is routed by the line `App\UserManagement\Application\Message\SendWelcomeEmail: async_commands`
added to `framework.messenger.routing` from the [CQRS](/cqrs#messenger-config-heading) chapter.

The transport exposes `getSent()`, `getAcknowledged()`, and `reset()`. The cleanup, however, is handled by the framework:
in tests extending `KernelTestCase` or `WebTestCase`, all in-memory transports are reset automatically after each
test [[13]](https://symfony.com/doc/current/messenger.html). The `serialize` option
(in the DSN `in-memory://?serialize=true`) also pushes messages through the serialization layer, so the test also covers what travels over the wire in production.

A functional test then verifies that the endpoint really dispatched the message, without waiting for a worker:

:::callout{type="pattern"}
### Example: assertions over dispatched messages

:::code{language="php" filename="tests/UserManagement/Functional/RegisterUserDispatchTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Functional;

use App\UserManagement\Application\Message\SendWelcomeEmail;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegisterUserDispatchTest extends WebTestCase
{
    public function testRegistrationDispatchesWelcomeEmail(): void
    {
        $client = static::createClient();

        $client->request(
            method: 'POST',
            uri: '/api/register',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['name' => 'Jan Novák', 'email' => 'jan@example.com', 'password' => 'StrongPassword123!'])
        );

        $transport = self::getContainer()->get('messenger.transport.async_commands');
        $sent      = $transport->getSent();

        $this->assertCount(1, $sent);
        $this->assertInstanceOf(SendWelcomeEmail::class, $sent[0]->getMessage());
    }
}
:::
:::

### zenstruck/messenger-test

Bare assertions over the transport work, but they repeat in every test. The
**zenstruck/messenger-test** package wraps them in a readable API: the `InteractsWithMessenger` trait exposes
the transport queue, and the `process()` method processes the queued messages directly in the test, without starting a worker.

The package brings its own transport and insists on its own DSN. The trait does not work over `in-memory://`, so the configuration
from the previous example is rewritten to `test://` for this style of tests
[[14]](https://github.com/zenstruck/messenger-test):

:::callout{type="pattern"}
### Example: a transport for zenstruck/messenger-test

:::code{language="yaml" filename="config/packages/test/messenger.yaml"}
framework:
    messenger:
        transports:
            # The test:// DSN requires the InteractsWithMessenger trait; optional parameters
            # are passed in the query string, for example test://?catch_exceptions=false
            async_commands: 'test://'
            async_events: 'test://'
:::
:::

The two configurations are alternatives, not layers: in a given environment, a transport has one DSN. A suite that
stays with `in-memory://` makes do with `getSent()`; a suite built on zenstruck goes to `test://`
and writes its assertions through the trait.

:::callout{type="pattern"}
### Example: a test of the whole asynchronous flow with zenstruck/messenger-test

:::code{language="php" filename="tests/UserManagement/Functional/RegisterUserFlowTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Functional;

use App\UserManagement\Application\Message\SendWelcomeEmail;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Messenger\Test\InteractsWithMessenger;

final class RegisterUserFlowTest extends WebTestCase
{
    use InteractsWithMessenger;

    public function testRegistrationQueuesAndProcessesWelcomeEmail(): void
    {
        $client = static::createClient();

        $client->request(
            method: 'POST',
            uri: '/api/register',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'name'     => 'Jan Novák',
                'email'    => 'jan@example.com',
                'password' => 'StrongPassword123!',
            ], JSON_THROW_ON_ERROR),
        );

        $this->transport('async_commands')->queue()->assertCount(1);
        $this->transport('async_commands')->queue()->assertContains(SendWelcomeEmail::class);

        $this->transport('async_commands')->process();      // processes the queue in the test
        $this->transport('async_commands')->queue()->assertEmpty();
    }
}
:::
:::

### Testing handler idempotence

An asynchronous transport delivers messages in at-least-once mode: after a worker crash, the same
message can arrive a second time. The handler therefore has to be idempotent: processing it twice may cause only one effect.
The deduplication mechanism is described in [Idempotent Inbox](/outbox-pattern#inbox), where a record is stored
under the pair `eventId` (UUID v7) and `consumer`. The test is short: it calls the handler twice with the same
message and counts the effects.

:::callout{type="pattern"}
### Example: a handler idempotence test

:::code{language="php" filename="tests/UserManagement/Application/SendWelcomeEmailHandlerTest.php"}
<?php

declare(strict_types=1);

namespace App\Tests\UserManagement\Application;

use App\Tests\Double\InMemoryInboxRepository;
use App\Tests\Double\SpyMailer;
use App\UserManagement\Application\Message\SendWelcomeEmail;
use App\UserManagement\Application\MessageHandler\SendWelcomeEmailHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SendWelcomeEmailHandlerTest extends TestCase
{
    public function testHandlesDuplicateDeliveryOnce(): void
    {
        $mailer  = new SpyMailer();
        $handler = new SendWelcomeEmailHandler($mailer, new InMemoryInboxRepository());

        $message = new SendWelcomeEmail(
            eventId: Uuid::fromString('0190a5c2-7b3e-7d4a-9c1e-5f2b8a6d4e10'),
            email: 'jan@example.com',
        );

        ($handler)($message);
        ($handler)($message); // repeated delivery of the same message

        $this->assertSame(1, $mailer->sentCount());
    }
}
:::
:::

### Testing the outbox

The outbox gives two guarantees, and each needs its own integration test. First: after `flush()`, the event
sits in the outbox table, written in the same transaction as the aggregate. Second: the relay publishes it
to the transport and marks it as sent (`sent`). Both variants of the relay process are analyzed in the
[Outbox Pattern chapter](/outbox-pattern#relay).

:::callout{type="pattern"}
### Example: integration tests of the outbox (KernelTestCase)

The test below builds on the outbox from the [Outbox Pattern](/outbox-pattern) chapter – it needs
`PlaceOrderHandler`, `OutboxRepository`, and the relay command from there. The example is therefore an excerpt
of two methods, not a whole file; `setUp()` pulls the services from the container.

:::code{language="php" filename="tests/Ordering/Infrastructure/OutboxFlowTest.php (two test methods)"}
public function testFlushWritesEventToOutbox(): void
{
    ($this->placeOrderHandler)(new PlaceOrder(/* ... */));

    $pending = $this->outboxRepository->fetchPending(limit: 10);

    $this->assertCount(1, $pending);
    // message_type carries the FQCN of the integration event, not a custom alias
    $this->assertSame(OrderPlacedIntegrationEvent::class, $pending[0]->messageType);
}

public function testRelayPublishesPendingEvents(): void
{
    ($this->placeOrderHandler)(new PlaceOrder(/* ... */));

    $tester = new CommandTester($this->outboxDispatchCommand);
    // Without a limit, the relay loop would run for an hour (default --time-limit=3600)
    $tester->execute(['--time-limit' => 1]);

    // The relay sends to the async_events transport (TransportNamesStamp in 15.05);
    // in the test environment, its DSN is in-memory:// from the configuration above
    $transport = self::getContainer()->get('messenger.transport.async_events');

    $this->assertCount(1, $transport->getSent());
    $this->assertCount(0, $this->outboxRepository->fetchPending(limit: 10));
}
:::
:::

The second test deliberately ends with a pair of assertions: the message went out and the queue of pending records is empty.
If the relay published but did not mark the record as sent, the next run would send the event again.

## 17.08 Architecture tests {#architektonicke-testy}

The rule that the domain layer must not depend on infrastructure or on the application layer holds only until the first
rushed code review in which someone pulls a repository from `Infrastructure` into an entity. Architecture
tests prevent this technically: the dependency rules are described declaratively, and a violation fails in CI as
a failed test, not only in review.

### Deptrac

**Deptrac** analyzes dependencies statically. The configuration describes layers and the allowed rules
between them (a ruleset); the tool goes through the code and lists the violations. In CI, it runs as a separate step next to
static analysis.

The history of the package matters, because it determines where to look for documentation. The project started
at sensiolabs-de, continued under the QOSSMIC banner, and today has its own organization. The
`qossmic/deptrac` package is marked as abandoned on Packagist and has been replaced by
`deptrac/deptrac` [[15]](https://github.com/deptrac/deptrac). The 4.x series keeps the configuration in the default
`deptrac.php` file with a typed API; YAML remains supported, but `vendor/bin/deptrac init`
generates PHP.

:::callout{type="pattern"}
### Example: deptrac.php configuration for a DDD project

:::code{language="php" filename="deptrac.php"}
<?php

declare(strict_types=1);

use Deptrac\Deptrac\Contract\Config\Collector\DirectoryConfig;
use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Deptrac\Deptrac\Contract\Config\Layer;
use Deptrac\Deptrac\Contract\Config\Ruleset;

return static function (DeptracConfig $config): void {
    // The baseline is loaded only if it exists. An unconditional call would also break
    // the very command that creates the baseline in the first place – and the reader
    // would get stuck on the very first run.
    if (file_exists(__DIR__ . '/deptrac.baseline.yaml')) {
        $config->baseline('deptrac.baseline.yaml');
    }

    $config
        ->paths('./src')
        ->layers(
            // The negative lookahead is necessary: 'src/.*/Domain/.*' would also swallow
            // src/SharedKernel/Domain, and Deptrac would then report the same classes
            // in two layers at once.
            $domain = Layer::withName('Domain')->collectors(
                DirectoryConfig::create('src/(?!SharedKernel)[^/]+/Domain/.*'),
                // The event-sourced model has its own namespace; otherwise it stays uncovered
                DirectoryConfig::create('src/[^/]+/EventSourced/.*')
            ),
            $application = Layer::withName('Application')->collectors(
                DirectoryConfig::create('src/.*/Application/.*'),
                // use-case slice outside Application/ – handlers such as
                // App\UserManagement\Registration\Command\RegisterUserHandler
                DirectoryConfig::create('src/.*/Registration/Command/.*')
            ),
            $infrastructure = Layer::withName('Infrastructure')->collectors(
                DirectoryConfig::create('src/.*/Infrastructure/.*'),
                // Shared infrastructure sits one level above the contexts
                DirectoryConfig::create('src/Infrastructure/.*')
            ),
            $presentation = Layer::withName('Presentation')->collectors(
                DirectoryConfig::create('src/.*/Controller/.*')
            ),
            $shared = Layer::withName('Shared')->collectors(
                DirectoryConfig::create('src/SharedKernel/.*')
            ),
        )
        ->rulesets(
            // The domain layer reaches only for Shared
            Ruleset::forLayer($domain)->accesses($shared),
            // The application layer stands on the domain and shared components
            Ruleset::forLayer($application)->accesses($domain, $shared),
            // Infrastructure implements the domain interfaces
            Ruleset::forLayer($infrastructure)->accesses($domain, $application, $shared),
            // Controllers talk to the application layer (commands, queries). They may reach
            // the domain because of domain exceptions, which they translate into an HTTP status.
            Ruleset::forLayer($presentation)->accesses($application, $domain, $shared),
            // Shared depends on nothing in the project – a ruleset without accesses()
            Ruleset::forLayer($shared),
        )
    ;
};
:::
:::

In a new project, the rule holds from the first commit. It gets into an existing codebase only through
a **baseline**: `analyse --formatter=baseline` writes the current violations to `deptrac.baseline.yaml`,
the configuration loads it, and the build stays green. New violations then fail, and the old ones are removed gradually.
Without a baseline, the first run ends with a hundred errors and the rule gets thrown out of CI again.

:::callout{type="pattern"}
### Example: running Deptrac in CI

:::code{language="bash" filename="snippet.sh"}
# Installation (dev dependency)
composer require --dev deptrac/deptrac

# Generating a configuration template
vendor/bin/deptrac init

# Running the analysis over the default deptrac.php
vendor/bin/deptrac analyse

# Once, when introducing it: write the current violations to the baseline
vendor/bin/deptrac analyse --formatter=baseline

# Output in case of a violation:
# [ERROR] Found 1 Violation
# App\UserManagement\Domain\Model\User must not depend on
# App\UserManagement\Infrastructure\Repository\DoctrineUserRepository (Infrastructure)
:::
:::

### phparkitect as an alternative

Dependency rules can also be enforced by **phparkitect** (phparkitect/phparkitect)
[[16]](https://github.com/phparkitect/arkitect). It works on a different level than Deptrac: instead of layers,
it describes rules over individual classes, their namespaces, and names, and writes them to a
`phparkitect.php` file. The tool has its own CLI, does not run through PHPUnit, and in CI runs as a separate
step next to the test suite. Installation and an overview of the rules are in the
[Supporting Tactical Patterns](/mene-zname-vzory#mod-phparkitect) chapter; the full configuration for a modular monolith
is shown in the [DDD and Microservices](/ddd-a-microservices#phparkitect-rules-heading) chapter.
Here, hooking it into the pipeline is enough:

:::callout{type="pattern"}
### Example: running phparkitect in CI

:::code{language="bash" filename="snippet.sh"}
composer require --dev phparkitect/phparkitect

# A separate CI pipeline step next to PHPUnit and Deptrac
vendor/bin/phparkitect check

# Introducing it into an existing project: freeze the current violations
vendor/bin/phparkitect generate-baseline   # writes phparkitect-baseline.json
vendor/bin/phparkitect prune-baseline      # removes already fixed violations from the baseline
:::
:::

The choice between the two tools is a matter of team preference. Deptrac describes layers and fits broad
rules between them; phparkitect allows finer rules over individual classes (name suffixes,
specific namespaces). Both fail in CI the same way – as a failed build. Projects that use Pest
have a third option: the built-in `arch()` API writes the same rule as
`arch('domain')->expect('App\Domain')->not->toUse('App\Infrastructure')` and runs directly inside
the test suite [[17]](https://pestphp.com/docs/arch-testing).

## 17.09 Code coverage and recommended practices {#pokryti-a-best-practices}

Code coverage measures what percentage of code lines get executed while the tests run. The metric by itself says nothing
about the quality of the tests: 100% coverage can be reached with tests that only call methods without assertions. It is useful
the other way around, though: where coverage is low, there is code nobody tests, and that is worth a look.

:::callout{type="note"}
### Coverage by layer – what to test where

- **Domain layer (Domain)** – tested in full. All the domain logic lives here, and every invariant, every validation, and every rule should have its own test. An uncovered line in the domain is a question, not a statistic.
- **Application layer (Application)** – unit tests of handlers with InMemory repositories. What stays uncovered are mainly technical branches: logging and exception translation.
- **Infrastructure layer (Infrastructure)** – integration tests where there is custom code. Repository queries, type conversions, and clients of external APIs need a test; generated Doctrine mapping does not.
- **Presentation layer (Presentation)** – functional tests of the main scenario and the most important error paths.

This book does not recommend a specific target percentage. None of the canonical sources sets such a number,
and the metric itself says nothing about test quality. The trend is what helps: a drop in domain coverage between two sprints
means that something was added to it without a test.
:::

:::callout{type="note"}
### Naming tests in DDD

- The test class matches the tested class: `Email` → `EmailTest`, `RegisterUserHandler` → `RegisterUserHandlerTest`.
- Test methods describe behavior in plain words: `testThrowsExceptionForInvalidEmail()`, `testRegistersNewUser()`.
- The structure of test files mirrors the structure of production code: `src/UserManagement/Domain/` → `tests/UserManagement/Domain/`.
- PHPUnit finds tests by the **file** suffix; the default is `Test.php`. The suffix can be changed (with the `--test-suffix` option or the `suffix` attribute of `<directory>` in the XML configuration), but deviating from the convention helps nobody.
:::

:::callout{type="note"}
### Arrange-Act-Assert (AAA)

Each test has three separate phases:

1. **Arrange** – the initial state: objects, dependency configuration, data.
2. **Act** – one tested action: a method call or dispatching a command.
3. **Assert** – the result: output, object state, emitted events.

Each test verifies exactly one thing (one logical claim). Several assertions in one test are fine
as long as together they verify one consistent scenario.
:::

:::callout{type="warn"}
### The most common mistakes when testing DDD

- **Testing getters instead of behavior** – Wrong: `$this->assertSame('jan@example.com', $user->getEmail())` after setting the property directly.
  Right: call a domain operation and check the resulting state.
- **Direct access to private properties through reflection** – Breaks encapsulation. The need to reach into private state in a test is a symptom of a poorly designed class API.
- **Booting the whole Symfony kernel in unit tests** – Slows down the test suite. Unit tests of the domain layer must not call `self::bootKernel()`; booting the kernel belongs in integration tests.
- **Shared state between tests** – Each test must be independent. Shared static variables or global state cause flaky tests whose result depends on the order of execution.
- **Mocking value objects** – Value objects are data classes without dependencies. There is no reason to mock them; the test works with a real instance.
- **Ignoring domain exceptions in tests** – Every domain exception (`EmptyOrderException`, `InvalidOrderStateTransitionException`, etc.) must have a test verifying that the code throws it under the right conditions.
- **A missing test for releaseEvents() after an operation** – If an aggregate emits domain events, every public operation that emits an event must have a test of the type, number, and content of the emitted events.
:::

### Mutation testing

Coverage tells you which lines a test executed. It does not tell you whether the test would notice if they changed. That question
is answered by mutation testing: the tool introduces small changes into the code (inverts a condition, shifts a boundary, deletes
a call) and runs the tests. A mutation that nobody caught points to a line that has coverage but
no assertion. The share of caught mutations is the mutation score.

In PHP, mutations are generated by Infection [[18]](https://infection.github.io/). It pays off most over the domain
layer: the logic there is dense, the tests are fast, and the mutations have something to break. Over infrastructure, a run takes
a long time and the findings tend to be technical.

:::callout{type="pattern"}
### Example: running Infection over the domain layer

:::code{language="bash" filename="snippet.sh"}
composer require --dev infection/infection

# Source directories are set in infection.json5; the threshold is enforced in CI
vendor/bin/infection --threads=max --min-msi=80
:::
:::

### Configuration and running

The four test suites from the previous sections are defined in `phpunit.dist.xml`. PHPUnit looks for its configuration
in the order `phpunit.xml`, `phpunit.dist.xml`, `phpunit.xml.dist`. The older name, `phpunit.xml.dist`, therefore still works,
only with the lowest priority. The extension for transactional isolation
from the [section on integration tests](#integracni-testy) is registered in the same file:

:::callout{type="pattern"}
### Example: phpunit.dist.xml with four test suites

:::code{language="xml" filename="phpunit.dist.xml"}
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         cacheDirectory=".phpunit.cache"
         failOnWarning="true"
         failOnDeprecation="true"
>
    <php>
        <server name="APP_ENV" value="test" force="true"/>
        <server name="KERNEL_CLASS" value="App\Kernel"/>
        <!-- Without muting, functional tests spill monolog into the PHPUnit output -->
        <server name="SHELL_VERBOSITY" value="-1"/>
    </php>

    <!--
        Together, the suites must cover the whole tests/ directory. Whatever falls into
        none of them, PHPUnit silently skips, and CI stays green. The check is
        comparing `vendor/bin/phpunit` and `vendor/bin/phpunit tests` –
        they must report the same number of tests.
    -->
    <testsuites>
        <!-- The domain runs without a kernel – this suite can run after every change -->
        <testsuite name="Domain">
            <directory>tests/*/Domain</directory>
        </testsuite>
        <testsuite name="Application">
            <directory>tests/*/Application</directory>
        </testsuite>
        <testsuite name="Integration">
            <directory>tests/*/Infrastructure</directory>
        </testsuite>
        <testsuite name="Functional">
            <directory>tests/*/Functional</directory>
            <!-- A feature slice keeps its tests next to it, not under Functional/ -->
            <directory>tests/*/*/Controller</directory>
        </testsuite>
    </testsuites>

    <source>
        <include>
            <directory>src</directory>
        </include>
    </source>

    <!-- Transactional isolation of integration and functional tests -->
    <extensions>
        <bootstrap class="DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension"/>
    </extensions>
</phpunit>
:::
:::

The entry in `<extensions>` alone is not enough. The `dama/doctrine-test-bundle` recipe lives in the contrib
repository, so Flex does not run it without confirmation (or without `extra.symfony.allow-contrib`)
and does not register the bundle. The extension then starts, but it **rolls nothing back**. You can tell
by the tests passing once and failing on the second run on the data from the first one.
The bundle therefore belongs in `config/bundles.php`:

:::code{language="php" filename="config/bundles.php"}
<?php

return [
    // …
    DAMA\DoctrineTestBundle\DAMADoctrineTestBundle::class => ['test' => true],
];
:::

:::callout{type="pattern"}
### Example: running the test suites of a DDD project

:::code{language="bash" filename="snippet.sh"}
# Running unit tests of the domain layer (fast, without the kernel)
vendor/bin/phpunit --testsuite=Domain

# Running integration tests (requires a database)
vendor/bin/phpunit --testsuite=Integration

# Running functional tests
vendor/bin/phpunit --testsuite=Functional

# Generating an HTML coverage report (requires Xdebug or PCOV)
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html=coverage/

# Running architecture tests with Deptrac
vendor/bin/deptrac analyse
:::
:::

The test pyramid works in DDD because the domain layer is plain PHP with no dependencies on the framework.
The domain suite can therefore run after every change, not only in CI. Integration and functional tests add
coverage where infrastructure comes in, and architecture tests make sure the isolation of the domain does not disappear
in the next refactoring.

:::faq{}
- question: How should an aggregate be tested – a unit test with a mock repository, or an integration test?
  answer: 'An aggregate is tested primarily with a unit test, because it is plain PHP with no dependencies on the framework or the database. The test creates the aggregate, calls its methods, and verifies the resulting state as well as the domain events raised. A mock repository is not needed, because the aggregate itself does not call the repository. An integration test adds coverage only at the level where persistence comes in, that is, when saving and loading the aggregate. A detailed analysis is in the <a href="#unit-testy-domeny">Unit tests of the domain layer section</a>.'
- question: What is an InMemory repository for, and when should it be preferred over a mock?
  answer: 'An InMemory repository is a full implementation of the repository interface that keeps aggregates in an in-memory array. Unlike a mock, it simulates real behavior (find, save, count), so tests of application services go through the whole use case more faithfully. A mock fits where a specific interaction matters: how many times a method was called and with which arguments. An InMemory repository, by contrast, serves to verify the outcome, not the calls. The variants are analyzed in the <a href="#test-doubles">Test doubles and InMemory repositories section</a>.'
- question: How do you verify that an aggregate publishes the right domain events?
  answer: 'After the method runs, the list of recorded events is read from the aggregate (typically through <code>releaseEvents()</code>), and the test verifies their type, order, and content. It checks that the aggregate raised exactly the events it should and no extra ones. In a functional test, the same events can be captured through the Messenger event bus to verify how other parts of the system react. A practical example is in the <a href="#testovani-domain-events">Testing domain events section</a>.'
- question: Should the private invariants of an aggregate be tested, or only its public interface?
  answer: 'Only the public interface is tested, that is, the behavior of the aggregate through the methods that the application layer actually calls. Private invariants are an implementation detail. Testing them directly ties the test to a specific code structure and gets in the way of refactoring. A well-designed test verifies that after a series of public calls the aggregate is in a valid state, raised the expected events, and threw a specific domain exception when a rule was violated. A detailed analysis is in the <a href="#unit-testy-domeny">Unit tests of the domain layer section</a>.'
- question: What are architecture tests and what do they check?
  answer: 'Architecture tests automatically verify that the code follows the chosen structural rules: for example, that the domain layer does not depend on infrastructure, that aggregates do not call repositories directly, or that controllers do not talk to infrastructure. In PHP, the usual tool for this is Deptrac (the <code>deptrac/deptrac</code> package), which describes the rules declaratively in a <code>deptrac.php</code> file and runs in CI as a separate step next to the test suite. A rule violation shows up as a failed build, not only during code review. The tools and rules are analyzed in the <a href="#architektonicke-testy">Architecture tests section</a>.'
:::
