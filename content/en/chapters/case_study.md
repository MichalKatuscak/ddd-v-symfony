---
route: case_study
path: /en/case-study
title: Case Study
page_title: "Case Study: Implementing DDD in Symfony | DDD Symfony"
meta_description: "A project management system in DDD, step by step: Bounded Contexts, aggregates, CQRS, projections with reconciliation, and an event-driven workflow in Symfony 8."
meta_keywords: "DDD case study, Symfony project, bounded contexts, strategic design, tactical design, aggregates, domain events, CQRS, complete implementation, domain analysis, design, development, testing, real-world project, DDD in practice"
og_type: article
published: "2026-11-22"
modified: 2026-11-22
source_modified: 2026-09-29
breadcrumb_name: Case Study
schema_type: TechArticle
schema_headline: "Case Study: Implementing DDD in Symfony"
chapter_number: "24"
category: Synthesis
deck: "One project from start to finish: a project management system in Symfony 8. Domain analysis, finding the Bounded Contexts, strategic and tactical design, and an implementation with CQRS."
reading_time: 37
difficulty: 4
github_examples: null
---

## 24.01 Introduction {#introduction}

Illustrative scenario: the team, the numbers, and the decisions in this chapter are fictional. They serve as one continuous demonstration of DDD and CQRS in a single project.

A team got the assignment to build a project management system. Users create projects, add tasks, assign
them to team members, change their status, and comment on them. The assignment looks trivial, and a developer's first instinct is a `projects` table,
a `tasks` table with a foreign key, a `comments` table, and a `TaskService` that handles it all. Three months later, `TaskService`
has eight hundred lines, and every change to task assignment breaks reporting. This study shows the other path:
strategic and tactical design following DDD, with CQRS in Symfony 8, from the first workshop to projections with reconciliation.

## 24.02 Requirements {#requirements}

The project management system has the following requirements:

- Users can register and sign in.
- Users can create projects.
- Users can add tasks to projects.
- Users can assign tasks to team members.
- Users can change the status of tasks (To Do, In Progress, Done).
- Users can add comments to tasks.
- Users can follow activity on projects and tasks.
- The system must be scalable and maintainable.

## 24.03 Domain analysis {#discovery}

Architecture starts with a conversation with domain experts, not with code. Before any decision about tables
and classes, the team has to know what happens in the domain and where the boundaries lie. The five Bounded Contexts in the
[Architecture section](#architecture) below did not come out of an architect's head. They emerged from three steps
of *Event Storming*: collecting domain events, grouping them into subdomains, and drawing
the context boundaries. The format comes from Alberto Brandolini; the notation, the course of the workshop, and its
anti-patterns are covered in the chapter [Event Storming and Domain Storytelling](/event-storming).

### Step 1: collecting domain events {#discovery-events-heading}

The first workshop looked for an answer to the question “what happens in the system.” The domain experts formulated,
in chronological order, the events that matter to them, regardless of the structure of the code, the framework, or the database.
The goal is to capture the vocabulary ([Ubiquitous Language](/zakladni-koncepty#ubiquitous-language)),
not the implementation.

- A user registered.
- A user signed in.
- A user created a project.
- The project owner invited another user as a member.
- The invited user accepted the project invitation.
- The project owner removed a member.
- A project member added a task.
- The owner assigned a task to a member.
- The assigned member took over the task (status `To Do` → `In Progress`).
- The assigned member completed the task (`In Progress` → `Done`).
- A project member added a comment to a task.
- The comment's author edited the comment.
- The system recorded the activity for the audit.

The event vocabulary brought an important finding before any code existed. The word “user” has
a different meaning in each context: in **UserManagement** it is an identity with an email and a password,
in **ProjectManagement** it is an owner or a member, in **TaskManagement** the assigned
person responsible for the task, and in **CommentManagement** the author of a text. The split
into Bounded Contexts grew out of this finding.

### Step 2: grouping events into subdomains {#discovery-grouping-heading}

On the second day, the team clustered the events by meaning. For each group, the question was who on the business side is responsible for it.
A group that a single expert understands is a candidate for a subdomain. The result was a map of events to subdomains:

| Subdomain | Event | Domain expert |
|---|---|---|
| **UserManagement** | UserRegistered | Security administrator |
| **UserManagement** | UserSignedIn | Security administrator |
| **ProjectManagement** | ProjectCreated | Project manager |
| **ProjectManagement** | MemberAdded | Project manager |
| **ProjectManagement** | MemberRemoved | Project manager |
| **TaskManagement** | TaskCreated | Team lead |
| **TaskManagement** | TaskAssigned | Team lead |
| **TaskManagement** | TaskStatusChanged | Team lead |
| **CommentManagement** | CommentAdded | Team lead |
| **CommentManagement** | CommentEdited | Team lead |
| **ActivityTracking** | ActivityRecorded | Compliance / internal audit |

The *Domain expert* column helps verify that the context boundaries match
the organizational reality. A context that needs four different experts is probably gluing together unrelated
responsibilities. If, on the other hand, the same expert drives two contexts, they are candidates for merging – or the expert
covers more roles than is healthy.

### Classifying the subdomains {#discovery-subdomain-types-heading}

Five subdomains do not mean five equally important parts of the system. Before turning them into contexts, the team placed each
of them into one of the three categories from the chapter [Subdomains: Core, Supporting, Generic](/subdomeny#tri-kategorie). The classification
decides how much modeling each part deserves.

| Subdomain | Category | Consequence for the design |
|---|---|---|
| **ProjectManagement** | Core | its own model, rich invariants, the most workshop time |
| **TaskManagement** | Core | the task's state machine is what sets the product apart |
| **CommentManagement** | Supporting | a small model, no extra investment in tactical patterns |
| **ActivityTracking** | Supporting | an append-only log without invariants |
| **UserManagement** | Generic | registration, sign-in, password reset – a solved problem |

Classifying **UserManagement** as Generic goes against the first instinct to build custom authentication.
What such a choice costs is shown in [Illustrative scenario: custom auth as a budget trap](/subdomeny#custom-auth-warning-heading). The context
stays in the study because it carries a boundary and a relationship in the Context Map. Its model, however, is thin: an identity,
an email, and delegation to Symfony Security or to an external identity provider. The domain
work concentrates in the two Core contexts.

Without this step, every context gets the same investment in its model, which is the anti-pattern
[“everything is Core”](/subdomeny#vsechno-core-antipattern).

### Step 3: defining the context boundaries {#discovery-boundaries-heading}

The third step turned the subdomains into Bounded Contexts, that is, units in which the vocabulary has one meaning, the model one set of
invariants, and the code one module boundary. There were three criteria for a boundary:

1. **Semantic coherence** – words inside the context have one meaning. If “status” means
   the state of a task in one place and the state of a project in another, that is a signal to split.
2. **Domain ownership** – each context has one domain expert responsible for its rules
   and vocabulary. Without an identifiable owner, decisions about the model are random.
3. **Pace of change** – parts of the system that change together belong in the same context. If a change
   in **TaskManagement** repeatedly forces a change in **CommentManagement**, the boundary
   between them is drawn in the wrong place.

The mapping came out 1:1: each subdomain produced exactly one context. That is the default goal, not an automatic
result. Splitting a subdomain into several contexts pays off only for operational reasons, such as
separate development cycles. The opposite case is more common: several small Supporting and Generic
subdomains fit into one context ([Mapping subdomains to Bounded Contexts](/subdomeny#subdomeny-na-bc)).

In this project, all three criteria pointed the same way. The only opposing signal came from
step 2: **TaskManagement** and **CommentManagement** are driven by the same team lead, which made them
candidates for merging. The team kept them separate for the sake of semantic coherence: a “user” is
the assigned person responsible for the task in one context and the author of a text in the other. The complete map of relationships between the contexts
(Partnership, Customer/Supplier, Open Host Service) is in the [Architecture section](#architecture).
A deeper theoretical basis for identifying contexts is provided by the chapters
[What Is Domain-Driven Design](/co-je-ddd) and
[DDD Building Blocks](/zakladni-koncepty).

:::callout{type="note"}
Event Storming is not a one-off workshop. After the first deployment, events the team did not anticipate show up
(`InvitationExpired`, `TaskBlocked`), as do events that are never used in practice.
The domain model is a *living document*. With every larger increment, it pays to verify that the vocabulary
in the code matches the vocabulary in the team.
:::

## 24.04 Architecture {#architecture}

The strategic level holds five Bounded Contexts and a Context Map of their relationships; the relationship types the
map uses are introduced in the chapter [Bounded Context and Context Mapping](/context-mapping). The tactical level is home to
aggregates, value objects, domain events, and domain services. The code is organized into vertical slices:
each feature contains everything from the command to the view model. A change in task assignment does not show up in reporting,
because the two live in different slices and communicate through explicit contracts.

### Strategic design: Bounded Contexts and Context Map

The domain analysis in [section 24.03](#discovery) produced five contexts:

- **UserManagement** – identity, registration, authentication; the owner of users' access rights.
- **ProjectManagement** – the lifecycle of projects and users' membership in a project.
- **TaskManagement** – tasks, their assignment, and their state transitions.
- **CommentManagement** – comments and feedback on tasks.
- **ActivityTracking** – an audit trail over the events from the other contexts.

:::diagram{fig="24.4-A" title="Context Map: relationships between five Bounded Contexts" src="images/diagrams/15_case_study/context_map.svg"}
:::

Relationships captured in the Context Map:

- **UserManagement ⟷ ProjectManagement** – *Partnership*. The models stay separate:
  UserManagement holds the identity, ProjectManagement the membership in a project. Inviting and accepting a member,
  however, needs both contexts, so their development is planned and released together.
- **ProjectManagement → TaskManagement** – *Customer/Supplier*.
  TaskManagement states what contract about a project's existence and membership it needs.
  When and in what shape it gets delivered is decided by ProjectManagement as the upstream.
- **TaskManagement → CommentManagement** – *Customer/Supplier*. A comment holds a `TaskId`
  and loses its meaning without the task, so the contract is supplied by TaskManagement. CommentManagement raises its needs
  as the downstream, but the upstream decides whether they get delivered. Without this voice, it would
  be a Conformist.
- **All contexts → ActivityTracking** – domain events on a shared bus.
  The diagram describes this relationship as *Open Host Service / Published Language*. That is only
  partly accurate: the published events carry `ProjectId`, `UserId`, and `TaskStatus`, that is, internal types
  of the publishing context. A Published Language, by contrast, is a separate exchange format thanks to which the consumer
  depends on the event's *schema*, not on the publisher's classes. Until a thin integration event
  with primitives exists, this amounts to publishing the internal model to the outside
  ([Open Host Service](/context-mapping#ohs),
  [Published Language](/context-mapping#published-language)).
- **Shared identifiers** – `UserId`, `ProjectId`, and `TaskId` form a minimal
  [Shared Kernel](/context-mapping#shared-kernel). In the diagram they stand in their own package; in the code they live
  in the owning context and the others import them. Evans's condition for the pattern is a commitment to coordinate
  every change; here a single circumstance upholds it: there is only one team. The cost and the alternative are
  in [section 24.07.2](#trade-off-shared-kernel-heading).

Partnership and Customer/Supplier both describe how teams cooperate. Yet a single team develops the study,
and five contexts are more than one team can carry in the long run according to the
[cognitive load rule](/team-topologies#cognitive-load-rule).
The study shows the boundaries of the model, not a team topology. The map says how the contexts will
cooperate once separate teams take them over.

**The boundary between TaskManagement and ProjectManagement is held by a port, not by an Anti-Corruption Layer.** Both
contexts work with the same `ProjectId` and `UserId` classes imported from the owning contexts,
so nothing is translated. What remains is dependency inversion: the `ProjectChecker` port is defined in the TaskManagement
domain, and its infrastructure implementation is an adapter into ProjectManagement.
It becomes an [Anti-Corruption Layer](/context-mapping#acl) in Evans's sense once the
adapter gains a translation between two models, for example when ProjectManagement moves into its own
service with its own response shape. The “ACL” label in the diagram therefore names the target state, not
the current one. The choice between synchronous and asynchronous integration is discussed in
[section 24.07.3](#trade-off-sync-acl-heading).

Asynchronous integration between contexts uses domain events published through Symfony Messenger.
A concrete example of a projection that listens to events from two contexts is in
[section 24.06](#read-model).

### Tactical design and project structure

The tactical level rests on entities and value objects. An entity has an identity that survives changes to its attributes (User, Project, Task). For a value object, only the values matter; it has no identity and does not change (UserId, ProjectId, TaskStatus). Four more building blocks stand on top of them. An aggregate holds a group of objects that the domain changes as a single unit; here that is `Project` and, separately, `Task`. A domain event records what happened and what matters to the domain experts (`ProjectCreated`, `TaskAssigned`). A repository encapsulates the persistence of an aggregate, so the domain code knows nothing about the database. And a domain service carries a rule that belongs to no entity or value object; in this study that is `TaskAssignmentService`, whose existence is discussed in [section 24.07.4](#trade-off-domain-service-heading).

The directory structure mirrors both the strategic and the tactical design. Each Bounded Context has its own domain layer, infrastructure, and feature slices; shared components live in `SharedKernel/`:

:::code{language="bash" filename="snippet.sh"}
src/
├── UserManagement/            # Bounded Context: user management
│   ├── Domain/                # Domain layer
│   │   ├── Model/             # Domain models
│   │   │   └── User.php        # User entity (Aggregate Root)
│   │   ├── ValueObject/       # Value objects
│   │   │   ├── UserId.php
│   │   │   └── Email.php
│   │   ├── Event/             # Domain events
│   │   │   └── UserRegistered.php
│   │   └── Repository/        # Repositories (interfaces)
│   │       └── UserRepository.php
│   ├── Infrastructure/        # Infrastructure layer
│   │   └── Repository/        # Repository implementations
│   │       └── DoctrineUserRepository.php
│   ├── Registration/          # Feature: user registration
│   │   ├── Command/           # Commands
│   │   │   ├── RegisterUser.php
│   │   │   └── RegisterUserHandler.php
│   │   └── Controller/        # Controllers
│   │       └── RegistrationController.php
│   ├── Authentication/        # Feature: authentication
│   │   └── Controller/        # Controllers
│   │       └── SecurityController.php
│   └── GetUser/               # Feature: get a user
│       ├── Query/             # Queries
│       │   ├── GetUser.php
│       │   └── GetUserHandler.php
│       └── ViewModel/         # View models
│           └── UserViewModel.php
├── ProjectManagement/         # Bounded Context: project management
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── Project.php     # Project entity (Aggregate Root)
│   │   │   └── ProjectMember.php
│   │   ├── ValueObject/
│   │   │   ├── ProjectId.php
│   │   │   └── ProjectStatus.php
│   │   ├── Event/
│   │   │   ├── ProjectCreated.php
│   │   │   └── MemberAdded.php
│   │   ├── Exception/         # Named domain exceptions
│   │   │   └── ProjectOwnerCannotBeRemovedException.php
│   │   └── Repository/
│   │       └── ProjectRepository.php
│   ├── Infrastructure/
│   │   └── Repository/
│   │       └── DoctrineProjectRepository.php
│   ├── CreateProject/         # Feature: create a project
│   │   ├── Command/
│   │   │   ├── CreateProject.php
│   │   │   └── CreateProjectHandler.php
│   │   └── Controller/
│   │       └── ProjectController.php
│   └── GetProjects/           # Feature: list of projects
│       ├── Query/
│       │   ├── GetProjects.php
│       │   └── GetProjectsHandler.php
│       ├── Controller/
│       │   └── ProjectsController.php
│       └── ViewModel/
│           └── ProjectViewModel.php
├── TaskManagement/            # Bounded Context: task management
│   ├── Domain/
│   │   ├── Model/
│   │   │   └── Task.php        # Task entity (Aggregate Root)
│   │   ├── ValueObject/
│   │   │   ├── TaskId.php
│   │   │   └── TaskStatus.php
│   │   ├── Event/
│   │   │   ├── TaskCreated.php
│   │   │   ├── TaskAssigned.php
│   │   │   └── TaskStatusChanged.php
│   │   ├── Service/           # Domain services
│   │   │   └── TaskAssignmentService.php
│   │   ├── Port/              # Ports to other contexts
│   │   │   └── ProjectChecker.php
│   │   ├── Exception/
│   │   │   ├── InvalidTaskStateTransitionException.php
│   │   │   └── TaskNotFoundException.php
│   │   └── Repository/
│   │       └── TaskRepository.php
│   ├── Infrastructure/
│   │   └── Repository/
│   │       └── DoctrineTaskRepository.php
│   ├── CreateTask/            # Feature: create a task
│   │   ├── Command/
│   │   │   ├── CreateTask.php
│   │   │   └── CreateTaskHandler.php
│   │   └── Controller/
│   │       └── TaskController.php
│   ├── AssignTask/            # Feature: assign a task
│   │   ├── Command/
│   │   │   ├── AssignTask.php
│   │   │   └── AssignTaskHandler.php
│   │   └── Controller/
│   │       └── AssignController.php
│   ├── ChangeStatus/          # Feature: change a task's status
│   │   ├── Command/
│   │   │   ├── ChangeTaskStatus.php
│   │   │   └── ChangeTaskStatusHandler.php
│   │   └── Controller/
│   │       └── StatusController.php
│   └── GetTask/               # Feature: get a task
│       ├── Query/
│       │   ├── GetTask.php
│       │   └── GetTaskHandler.php
│       └── ViewModel/
│           └── TaskViewModel.php
├── CommentManagement/         # Bounded Context: comment management
│   ├── Domain/
│   │   ├── Model/
│   │   │   └── Comment.php
│   │   ├── ValueObject/
│   │   │   └── CommentId.php
│   │   ├── Event/
│   │   │   └── CommentAdded.php
│   │   └── Repository/
│   │       └── CommentRepository.php
│   ├── Infrastructure/
│   │   └── Repository/
│   │       └── DoctrineCommentRepository.php
│   └── AddComment/            # Feature: add a comment
│       ├── Command/
│       │   ├── AddComment.php
│       │   └── AddCommentHandler.php
│       └── Controller/
│           └── CommentController.php
├── ActivityTracking/          # Bounded Context: activity tracking
│   ├── Domain/
│   │   ├── Model/
│   │   │   └── Activity.php
│   │   ├── ValueObject/
│   │   │   └── ActivityId.php
│   │   └── Repository/
│   │       └── ActivityRepository.php
│   ├── Infrastructure/
│   │   └── Repository/
│   │       └── DoctrineActivityRepository.php
│   └── RecordActivity/        # Feature: record an activity
│       ├── Command/
│       │   ├── RecordActivity.php
│       │   └── RecordActivityHandler.php
│       └── Controller/
│           └── ActivityController.php
└── SharedKernel/              # Shared components
    ├── Domain/                # Shared domain logic
    │   ├── AggregateRoot.php  # Aggregate base class (record/releaseEvents)
    │   ├── Exception/         # Exceptions
    │   │   └── DomainException.php  # Base domain exception
    │   └── Bus/               # Message bus interfaces
    │       ├── CommandBus.php   # Command bus interface
    │       └── QueryBus.php     # Query bus interface
    └── Infrastructure/        # Shared infrastructure
        ├── Bus/               # Message bus implementations
        │   ├── MessengerCommandBus.php  # Command bus implementation
        │   └── MessengerQueryBus.php  # Query bus implementation
        └── Persistence/        # Shared persistence
            └── DoctrineTypes/    # Custom Doctrine types
                └── UuidType.php    # Type for UUIDs
:::

## 24.05 Implementation {#implementation}

:::callout{type="note"}
### What the chapter shows and what it does not {#co-neukazuje-heading}

The study shows **decisions**, not a complete repository to copy. It is a standalone
project (project and task management), not another context of the online store from the previous chapters.
The `Project` and `Task` aggregates share no code with the canonical `Order` or `User`, only
conventions. Anyone who wants to build the study will write roughly as much code again as they see here.
Specifically:

- **Doctrine custom types** for the identifiers (`project_id`, `user_id`, `task_id`)
  and for the member list (`user_id_list`). The mapping uses them; an example of one type
  is in [Implementation in Symfony 8](/implementace-v-symfony#doctrine-custom-types).
- **Repositories** for both aggregates. Their interfaces can be derived from the calling code:
  `save()`, `get()`, `findByMemberId()`, `all()`.
- **Domain exceptions**, including the named factories the handlers refer to.
- **Controllers**. The tree names them, the chapter does not show them; the controller pulls the handler's
  return value out of `HandledStamp`.
- **The `CreateTask` slice** and the Messenger configuration with event routing to a transport.

The `AggregateRoot` base class and the `UserId` and `TaskId` value objects follow
the conventions from [DDD Building Blocks](/zakladni-koncepty#aggregate-root-lifecycle).
:::

### Ubiquitous Language {#ubiquitous-language-heading}

The vocabulary was created with the domain experts at the workshop. The same terms appear in the classes, in conversations
with the product manager, and in tickets:

- **Project** – An organizational unit that groups related tasks and team members.
- **Task** – A unit of work in a project that needs to be completed.
- **Assignee** – The team member to whom a task is assigned.
- **Status** – The state of a task (To Do, In Progress, Done).
- **Comment** – Written feedback on a task.
- **Activity** – A record of an action performed in the system.

### Domain model: Project (aggregate root) {#project-model-heading}

The aggregate carries Doctrine attributes directly on the domain class, which is the pragmatic default
according to the chapter [Implementation in Symfony 8](/implementace-v-symfony#mapping-volba-heading). The class extends
`AggregateRoot` (shared behavior for `record` and `releaseEvents`, see
[Aggregates and domain events: the lifecycle](/zakladni-koncepty#aggregate-root-lifecycle)) and is `final`,
because an aggregate is not meant to be extended. The constructor is `private`,
and the aggregate comes into being through the static factory method `create()`.

`final` on a Doctrine entity requires native lazy objects. They are turned on by
`$config->enableNativeLazyObjects(true)` on PHP 8.4; the method arrived in ORM 3.4.0,
and since 3.5 the old mode with generated proxies is deprecated. Without them, Doctrine needs
a proxy derived from the entity, and `final` does not get through.

A `public readonly` identifier, however, is a separate problem that native lazy objects
do not solve. `find()`, `persist()`, and `flush()` work, but hydrating an already existing
object does not: `$em->refresh($project)` and the first touch of a reference from `$em->getReference()`
both end with `LogicException: Attempting to change readonly property`. During
rehydration, Doctrine writes the property again, and for a `readonly` property with an object value it rejects
the change, because the newly built `ProjectId` is not the same instance. A reference
from `getReference()` runs into the identifier, `refresh()` into every such property,
including `createdAt`. Code that uses `getReference()` gives the identifier an ordinary `private`
property with a getter, as `Task` does below; code that keeps `readonly` objects in an aggregate does not call `refresh()` on it.

:::code{language="php" filename="src/ProjectManagement/Domain/Model/Project.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Domain\Model;

use App\ProjectManagement\Domain\Event\MemberAdded;
use App\ProjectManagement\Domain\Event\MemberRemoved;
use App\ProjectManagement\Domain\Event\ProjectCreated;
use App\ProjectManagement\Domain\Exception\ProjectOwnerCannotBeRemovedException;
use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\SharedKernel\Domain\AggregateRoot;
// UserId lives in UserManagement; the other contexts import it (see section 24.07.2)
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'projects')]
final class Project extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'project_id')]
    public readonly ProjectId $id;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(type: 'user_id')]
    public readonly UserId $ownerId;

    /** @var list<UserId> */
    #[ORM\Column(type: 'user_id_list')]
    private array $memberIds = [];

    #[ORM\Column(type: 'datetime_immutable')]
    public readonly \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    private function __construct(ProjectId $id, string $name, ?string $description, UserId $ownerId)
    {
        $this->id = $id;
        $this->name = $name;
        $this->description = $description;
        $this->ownerId = $ownerId;
        $this->memberIds = [$ownerId];
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function create(ProjectId $id, string $name, ?string $description, UserId $ownerId): self
    {
        $project = new self($id, $name, $description, $ownerId);
        $project->record(new ProjectCreated($id, $name, $description, $ownerId));

        return $project;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    /** @return list<UserId> */
    public function memberIds(): array
    {
        return $this->memberIds;
    }

    public function addMember(UserId $userId): void
    {
        foreach ($this->memberIds as $existingId) {
            if ($existingId->equals($userId)) {
                return; // already a member – idempotent operation
            }
        }
        $this->memberIds[] = $userId;
        $this->updatedAt = new \DateTimeImmutable();

        $this->record(new MemberAdded($this->id, $userId));
    }

    public function removeMember(UserId $userId): void
    {
        if ($this->ownerId->equals($userId)) {
            throw ProjectOwnerCannotBeRemovedException::forProject($this->id);
        }

        $before = count($this->memberIds);
        $this->memberIds = array_values(array_filter(
            $this->memberIds,
            fn(UserId $id) => !$id->equals($userId),
        ));

        if (count($this->memberIds) === $before) {
            return; // was not a member – idempotent operation
        }

        $this->updatedAt = new \DateTimeImmutable();
        $this->record(new MemberRemoved($this->id, $userId));
    }

    public function rename(string $newName): void
    {
        if ($this->name === $newName) {
            return;
        }
        $this->name = $newName;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function changeDescription(?string $newDescription): void
    {
        if ($this->description === $newDescription) {
            return;
        }
        $this->description = $newDescription;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
:::

Exceptions carry the name of the rule that was broken. `ProjectOwnerCannotBeRemovedException` extends
`\DomainException` and offers a static factory method; the shape is shown in the chapter
[Implementation in Symfony 8](/implementace-v-symfony#custom-exception-heading).

The `version` column with `#[ORM\Version]` turns on optimistic locking. The example handlers, however, do not pass
the version anywhere, so a conflict is detected only by Doctrine during `flush()`. Checking the expected version
in the handler (`find($id, LockMode::OPTIMISTIC, $expectedVersion)`) is a step the study leaves out.

`rename()` and `changeDescription()` emit no event. The projection from
[section 24.06](#read-model) never learns about the change, and the read model stays stale until the
reconciler runs. A difference in the name is exactly the kind of discrepancy the reconciler evens out.

:::callout{type="note"}
`UserId` lives in the owning context, UserManagement; the other contexts
import the class. The cost of this choice and the alternative (a separate primitive in each context)
are discussed in [section 24.07.2](#trade-off-shared-kernel-heading). In contexts where
the model would have to diverge (different validation, a different serialized representation), a shared
class would not be enough, and the context would keep its own copy.
:::

### Domain model: Task (aggregate root) {#task-model-heading}

:::code{language="php" filename="src/TaskManagement/Domain/Model/Task.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\Domain\Model;

use App\TaskManagement\Domain\Event\TaskCreated;
use App\TaskManagement\Domain\Event\TaskAssigned;
use App\TaskManagement\Domain\Event\TaskStatusChanged;
use App\TaskManagement\Domain\Exception\InvalidTaskStateTransitionException;
use App\TaskManagement\Domain\ValueObject\TaskId;
use App\TaskManagement\Domain\ValueObject\TaskStatus;
use App\SharedKernel\Domain\AggregateRoot;
// ProjectId and UserId are imported from their owning contexts (see section 24.07.2)
use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tasks')]
final class Task extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'task_id')]
    private TaskId $id; // no readonly: otherwise getReference() ends with a LogicException

    #[ORM\Column(type: 'string', length: 255)]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(type: 'project_id')]
    private readonly ProjectId $projectId;

    #[ORM\Column(type: 'user_id', nullable: true)]
    private ?UserId $assigneeId = null;

    #[ORM\Column(type: 'string', length: 20, enumType: TaskStatus::class)]
    private TaskStatus $status;

    #[ORM\Column(type: 'datetime_immutable')]
    private readonly \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    private function __construct(TaskId $id, string $title, ?string $description, ProjectId $projectId)
    {
        $this->id = $id;
        $this->title = $title;
        $this->description = $description;
        $this->projectId = $projectId;
        $this->status = TaskStatus::Todo;
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function create(TaskId $id, string $title, ?string $description, ProjectId $projectId): self
    {
        $task = new self($id, $title, $description, $projectId);
        $task->record(new TaskCreated($id, $title, $projectId));

        return $task;
    }

    public function id(): TaskId
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function projectId(): ProjectId
    {
        return $this->projectId;
    }

    public function assigneeId(): ?UserId
    {
        return $this->assigneeId;
    }

    public function status(): TaskStatus
    {
        return $this->status;
    }

    public function assign(UserId $assigneeId): void
    {
        $this->assigneeId = $assigneeId;
        $this->updatedAt = new \DateTimeImmutable();

        $this->record(new TaskAssigned($this->id, $assigneeId));
    }

    public function unassign(): void
    {
        $this->assigneeId = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function changeStatus(TaskStatus $status): void
    {
        if (!$this->status->canTransitionTo($status)) {
            throw InvalidTaskStateTransitionException::cannotTransition(
                $this->status->value,
                $status->value,
            );
        }

        $oldStatus = $this->status;
        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();

        $this->record(new TaskStatusChanged($this->id, $oldStatus, $status));
    }

    public function updateTitle(string $title): void
    {
        $this->title = $title;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function updateDescription(?string $description): void
    {
        $this->description = $description;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
:::

### Domain events {#domain-events-heading}

Aggregates record facts that matter to the domain. An event is an immutable record of something that happened
in the past, so all the classes are `final readonly` with public promoted parameters. The
`occurredAt` property carries the moment the event occurred. The default `new \DateTimeImmutable()`, however, takes over the server's
time zone; only an explicitly passed value guarantees UTC. The payload contains the minimal set of identifiers
and values needed to reconstruct the context. The theoretical basis of domain events is in the chapter
[DDD Building Blocks](/zakladni-koncepty#domain-events); the connection to Event
Sourcing is in the chapter [Event Sourcing](/event-sourcing).

:::code{language="php" filename="src/ProjectManagement/Domain/Event/ProjectCreated.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Domain\Event;

use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\UserManagement\Domain\ValueObject\UserId;

final readonly class ProjectCreated
{
    public function __construct(
        public ProjectId $projectId,
        public string $name,
        // The description belongs in the payload even though no invariant guards it.
        // The read model has a column for it, and what the event does not carry, the projection
        // has nowhere to get – and nobody notices, because nothing fails.
        public ?string $description,
        public UserId $ownerId,
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
    }
}
:::

:::code{language="php" filename="src/ProjectManagement/Domain/Event/MemberAdded.php + MemberRemoved.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Domain\Event;

use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\UserManagement\Domain\ValueObject\UserId;

final readonly class MemberAdded
{
    public function __construct(
        public ProjectId $projectId,
        public UserId $userId,
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
    }
}

final readonly class MemberRemoved
{
    public function __construct(
        public ProjectId $projectId,
        public UserId $userId,
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
    }
}
:::

:::code{language="php" filename="src/TaskManagement/Domain/Event/TaskCreated.php + TaskAssigned.php + TaskStatusChanged.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\Domain\Event;

use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\TaskManagement\Domain\ValueObject\TaskId;
use App\TaskManagement\Domain\ValueObject\TaskStatus;
use App\UserManagement\Domain\ValueObject\UserId;

final readonly class TaskCreated
{
    public function __construct(
        public TaskId $taskId,
        public string $title,
        public ProjectId $projectId,
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
    }
}

final readonly class TaskAssigned
{
    public function __construct(
        public TaskId $taskId,
        public UserId $assigneeId,
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
    }
}

final readonly class TaskStatusChanged
{
    public function __construct(
        public TaskId $taskId,
        public TaskStatus $oldStatus,
        public TaskStatus $newStatus,
        public \DateTimeImmutable $occurredAt = new \DateTimeImmutable(),
    ) {
    }
}
:::

:::callout{type="note"}
Here the domain event carries only identifiers and values, not the whole aggregate. The consumer looks up
the rest of the data as needed through a repository or a local projection. Putting a reference
to a live aggregate into an event is an anti-pattern: on repeated processing, it leads to an inconsistent
state if the aggregate has changed in the meantime. A fat event with a copy of the values (Event-Carried State
Transfer) is a different thing and has its place.
:::

### Value objects: identifiers and task status {#value-objects-heading}

The identifiers `ProjectId`, `TaskId`, and `UserId` share the same structure: the constructor only validates
the string it receives, and the static method `generate()` issues a new UUID. The `$value` property carries the raw
string for persistence, and `equals()` compares by value. `TaskStatus` is an enum
whose cases name the states in the domain language. A full discussion of value objects is in the chapter
[DDD Building Blocks](/zakladni-koncepty#value-objects).

:::code{language="php" filename="src/ProjectManagement/Domain/ValueObject/ProjectId.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

final readonly class ProjectId
{
    public function __construct(
        public string $value,
    ) {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf('Invalid ProjectId: "%s".', $value),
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

:::code{language="php" filename="src/TaskManagement/Domain/ValueObject/TaskStatus.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\Domain\ValueObject;

enum TaskStatus: string
{
    case Todo       = 'todo';
    case InProgress = 'in_progress';
    case Done       = 'done';

    public function canTransitionTo(self $next): bool
    {
        return match ([$this, $next]) {
            [self::Todo,       self::InProgress] => true,
            [self::InProgress, self::Done]       => true,
            [self::InProgress, self::Todo]       => true,
            default                              => false,
        };
    }
}
:::

:::callout{type="note"}
`ProjectId::generate()` issues a new UUID v7, which is time-ordered and therefore suitable as a primary key.
`new ProjectId($uuid)` hydrates an existing identifier from the database or from an incoming command.
Validation thus stays in the constructor, generation in a named method. `TaskId` and `UserId`
follow the same convention. The discussion about sharing these VOs between contexts (a shared class vs. duplication)
is in [section 24.07.2](#trade-off-shared-kernel-heading).
:::

The transition table uses `match` over an array of two cases. The comparison is strict and, for arrays, runs
element by element; enum cases are singletons, so the pair `[$this, $next]` hits exactly
one row of the table. The notation is compact, at the price that the reader has to read it twice.

### Command: creating a project (Command Pattern) {#create-project-command-heading}

:::code{language="php" filename="src/ProjectManagement/CreateProject/Command/CreateProject.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\CreateProject\Command;

use Symfony\Component\Validator\Constraints as Assert;

class CreateProject
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(min: 3, max: 255)]
        public readonly string $name,

        public readonly ?string $description,

        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $ownerId
    ) {
    }
}
:::

### Command handler: handling project creation (Application Service) {#create-project-handler-heading}

:::code{language="php" filename="src/ProjectManagement/CreateProject/Command/CreateProjectHandler.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\CreateProject\Command;

use App\ProjectManagement\Domain\Model\Project;
use App\ProjectManagement\Domain\Repository\ProjectRepository;
use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'command.bus')]
final class CreateProjectHandler
{
    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(CreateProject $command): string
    {
        $project = Project::create(
            ProjectId::generate(),
            $command->name,
            $command->description,
            new UserId($command->ownerId),
        );

        $this->projectRepository->save($project); // persist the aggregate
        $this->em->flush();                       // write SQL; the command bus middleware controls the commit

        foreach ($project->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }

        return $project->id->value;
    }
}
:::

The order `save()` → `flush()` → `releaseEvents()` → `dispatch()` is deliberate. Publishing before
the flush means announcing a change the database may still reject. The commit, however, is controlled by the
`doctrine_transaction` middleware only after the handler returns, so the dispatch runs inside an open transaction.
A synchronous listener does not mind; a rollback reverts its writes too. A message on an asynchronous transport,
however, leaves before the commit succeeds. This gap and the route through a transactional table are discussed in
[DDD Building Blocks](/zakladni-koncepty#aggregate-root-lifecycle) and in the chapter
[Outbox Pattern](/outbox-pattern).

The handler generates the `ProjectId` itself and returns it to the caller. A return value from a command handler keeps
the command on a synchronous bus. Once the command moved to an asynchronous transport, the ID would have to originate
with the caller and travel inside the command ([CQRS](/cqrs)).

### Command: assigning a task (Command Pattern) {#assign-task-command-heading}

:::code{language="php" filename="src/TaskManagement/AssignTask/Command/AssignTask.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\AssignTask\Command;

use Symfony\Component\Validator\Constraints as Assert;

class AssignTask
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $taskId,

        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $assigneeId
    ) {
    }
}
:::

### Command handler: handling task assignment (Application Service) {#assign-task-handler-heading}

The `ProjectChecker` port is an interface in the TaskManagement domain. The implementation lives in the infrastructure
and translates the query into a call to the upstream context:

:::code{language="php" filename="src/TaskManagement/Domain/Port/ProjectChecker.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\Domain\Port;

use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\UserManagement\Domain\ValueObject\UserId;

interface ProjectChecker
{
    public function exists(ProjectId $projectId): bool;

    public function isMember(ProjectId $projectId, UserId $userId): bool;
}
:::

:::code{language="php" filename="src/TaskManagement/AssignTask/Command/AssignTaskHandler.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\AssignTask\Command;

use App\TaskManagement\Domain\Exception\AssigneeNotProjectMemberException;
use App\TaskManagement\Domain\Exception\ProjectNotFoundException;
use App\TaskManagement\Domain\Port\ProjectChecker;
use App\TaskManagement\Domain\Repository\TaskRepository;
use App\TaskManagement\Domain\Service\TaskAssignmentService;
use App\TaskManagement\Domain\ValueObject\TaskId;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler(bus: 'command.bus')]
final class AssignTaskHandler
{
    public function __construct(
        private readonly TaskRepository $taskRepository,
        private readonly ProjectChecker $projectChecker,
        private readonly TaskAssignmentService $taskAssignmentService,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(AssignTask $command): void
    {
        $taskId = new TaskId($command->taskId);
        // get() does not return a missing task as null; it throws TaskNotFoundException.
        $task = $this->taskRepository->get($taskId);

        $assigneeId = new UserId($command->assigneeId);

        // Verification through the port – without a direct dependency on ProjectManagement
        if (!$this->projectChecker->exists($task->projectId())) {
            throw ProjectNotFoundException::withId($task->projectId()->value);
        }

        if (!$this->projectChecker->isMember($task->projectId(), $assigneeId)) {
            throw AssigneeNotProjectMemberException::forTask($taskId->value, $assigneeId->value);
        }

        // The domain service holds the assignment rule
        $this->taskAssignmentService->assignTask($task, $assigneeId);

        $this->taskRepository->save($task);
        $this->em->flush();

        foreach ($task->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::

The handler verifies a domain rule: the assignee must be a member of the project. The question of who may assign the task
is not addressed here. Permissions belong to an authorization layer above the handler, which is covered in the chapter
[Authorization in DDD](/autorizace-v-ddd).

### Query: getting a user's projects (Query Pattern) {#get-projects-query-heading}

:::code{language="php" filename="src/ProjectManagement/GetProjects/Query/GetProjects.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\GetProjects\Query;

use Symfony\Component\Validator\Constraints as Assert;

class GetProjects
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public readonly string $userId
    ) {
    }
}
:::

### Query handler: handling the user's projects query (read model) {#get-projects-handler-heading}

:::code{language="php" filename="src/ProjectManagement/GetProjects/Query/GetProjectsHandler.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\GetProjects\Query;

use App\ProjectManagement\Domain\Repository\ProjectRepository;
use App\ProjectManagement\GetProjects\ViewModel\ProjectViewModel;
use App\UserManagement\Domain\ValueObject\UserId;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
class GetProjectsHandler
{
    public function __construct(
        private readonly ProjectRepository $projectRepository
    ) {
    }

    public function __invoke(GetProjects $query): array
    {
        $projects = $this->projectRepository->findByMemberId(new UserId($query->userId));

        $result = [];

        foreach ($projects as $project) {
            $result[] = new ProjectViewModel(
                $project->id->value,
                $project->name(),
                $project->description(),
                $project->ownerId->value,
                count($project->memberIds()),
                0, // the naive version does not know the task count – Task is a separate aggregate (see section 24.06)
                $project->createdAt
            );
        }

        return $result;
    }
}
:::

### Domain service: task assignment {#task-assignment-service-heading}

:::code{language="php" filename="src/TaskManagement/Domain/Service/TaskAssignmentService.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\Domain\Service;

use App\TaskManagement\Domain\Model\Task;
use App\UserManagement\Domain\ValueObject\UserId;

class TaskAssignmentService
{
    // The domain service works exclusively with objects of its own Bounded Context.
    // The handler verifies project membership through the ProjectChecker port.
    public function assignTask(Task $task, UserId $assigneeId): void
    {
        $task->assign($assigneeId);
    }
}
:::

## 24.06 Read models and projections {#read-model}

`GetProjectsHandler` from the [previous section](#implementation) loads projects through the domain repository.
It hydrates aggregates even though it needs only a tabular listing. With small data, that works. Once
the data grows to thousands of projects and tens of thousands of tasks, and the listing is enriched
with member names and task counts, every query means repeated `JOIN`s and hydrating aggregates
for display.

So the project gradually gained a separate read model. The principle: domain events update
a denormalized table that the *query handler* reads from. No `JOIN` between aggregates, no
hydration of domain objects. The deeper theoretical basis is in the chapters
[CQRS](/cqrs) and [Read Models, Projections, and Performance](/vykonnostni-aspekty).

### Read model schema {#read-model-schema-heading}

The `project_list_view` table holds the shape needed for listing a user's projects. It is not normalized: it contains computed values (`member_count`, `task_count`) and the denormalized field
`member_ids` as JSON. It is not the source of truth; it can be rebuilt from the primary tables at any time.
Querying with the `@>` operator and the GIN index both assume a PostgreSQL column of type `jsonb`. `Types::JSON`
creates a `json` column, on which neither `@>` nor a GIN index works; since DBAL 4.3 there is a
`Types::JSONB` type for this. Older versions (DBAL 3.x to 4.2) only have the option `['jsonb' => true]`, which the same
version 4.3 deprecated.

The read model entity does not carry `readOnly: true`. The flag turns off change tracking, so only `persist()`
would get through from the projection, and every `UPDATE` would silently vanish; yet updates are exactly what a projection does most often.

:::code{language="php" filename="src/ProjectManagement/Infrastructure/ReadModel/ProjectListView.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Infrastructure\ReadModel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'project_list_view')]
#[ORM\Index(columns: ['owner_id'], name: 'idx_owner')]
class ProjectListView
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    public string $projectId;

    #[ORM\Column(type: Types::STRING, length: 255)]
    public string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $description = null;

    #[ORM\Column(type: Types::GUID)]
    public string $ownerId;

    // PostgreSQL: jsonb, not json – neither the @> operator nor a GIN index works on json.
    // Types::JSONB requires DBAL 4.3+; older versions: Types::JSON with options ['jsonb' => true].
    #[ORM\Column(type: Types::JSONB)]
    public array $memberIds = [];

    #[ORM\Column(type: Types::INTEGER)]
    public int $memberCount = 0;

    #[ORM\Column(type: Types::INTEGER)]
    public int $taskCount = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $updatedAt;
}
:::

You will not find the GIN index on `member_ids` in the mapping. The `#[ORM\Index]` attribute does know a `flags` parameter,
but `PostgreSQLPlatform` does not translate it, and it never reaches the DDL; the result would be an ordinary B-tree index, which
a query with `@>` would not use anyway. The index is therefore created by a manual migration:

:::code{language="sql" filename="migrations/Version20250424120000.php (excerpt)"}
CREATE INDEX idx_members ON project_list_view USING gin (member_ids);
:::

### Projection: updating the read model from events {#read-model-projection-heading}

The projection listens to domain events from all contexts that affect the shape of the project listing.
It runs as an asynchronous message handler outside the original transaction, so it cannot bring that transaction down.
Each event is handled by a separate method with the `#[AsMessageHandler(bus: 'event.bus')]` attribute; Messenger
routes by the parameter's type hint, so a generic `object` type hint cannot be used.

The projection handles four of the six events the aggregates emit. The chapter does not list the ActivityTracking handler,
so `TaskAssigned` and `TaskStatusChanged` have no consumer in the examples.
On an asynchronous transport they would therefore end up in retry and then in the dead-letter queue. For that reason, the event
bus needs `allow_no_handlers: true`, as described in
[the CQRS chapter](/cqrs#symfony-messenger).

:::code{language="php" filename="src/ProjectManagement/Infrastructure/ReadModel/ProjectListProjection.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Infrastructure\ReadModel;

use App\ProjectManagement\Domain\Event\MemberAdded;
use App\ProjectManagement\Domain\Event\MemberRemoved;
use App\ProjectManagement\Domain\Event\ProjectCreated;
use App\TaskManagement\Domain\Event\TaskCreated;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

class ProjectListProjection
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ManagerRegistry $registry,
    ) {
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onProjectCreated(ProjectCreated $event): void
    {
        if ($this->em->find(ProjectListView::class, $event->projectId->value) !== null) {
            return; // the event has already been processed
        }

        $now = new \DateTimeImmutable();
        $view = new ProjectListView();
        $view->projectId = $event->projectId->value;
        $view->name = $event->name;
        $view->description = $event->description;
        $view->ownerId = $event->ownerId->value;
        $view->memberIds = [$event->ownerId->value];
        $view->memberCount = 1;
        $view->taskCount = 0;
        $view->createdAt = $now;
        $view->updatedAt = $now;
        $this->em->persist($view);

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Concurrency: another worker managed to insert the row between find() and flush().
            // The result is the same one we wanted, so we acknowledge the message.
            //
            // The failed flush, however, closed the EntityManager, and clear() does not reopen it.
            // Without a reset, the next handler in the same process would end with
            // EntityManagerClosed. More detail in the chapter
            // [DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli#a1-transakce).
            $this->registry->resetManager();
        }
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onMemberAdded(MemberAdded $event): void
    {
        $view = $this->em->find(ProjectListView::class, $event->projectId->value);
        if ($view === null) {
            // Out-of-order delivery: MemberAdded arrived before ProjectCreated.
            // The reconciler (see Projection idempotence and reconciliation) finds the missing row and restores it
            // from the source aggregates.
            return;
        }
        $userId = $event->userId->value;
        if (!in_array($userId, $view->memberIds, strict: true)) {
            $view->memberIds[] = $userId;
            $view->memberCount++;
            $view->updatedAt = new \DateTimeImmutable();
            $this->em->flush();
        }
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onMemberRemoved(MemberRemoved $event): void
    {
        $view = $this->em->find(ProjectListView::class, $event->projectId->value);
        if ($view === null) {
            return;
        }
        $userId = $event->userId->value;
        $view->memberIds = array_values(array_filter(
            $view->memberIds,
            static fn(string $id): bool => $id !== $userId
        ));
        $view->memberCount = count($view->memberIds);
        $view->updatedAt = new \DateTimeImmutable();
        $this->em->flush();
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onTaskCreated(TaskCreated $event): void
    {
        $view = $this->em->find(ProjectListView::class, $event->projectId->value);
        if ($view === null) {
            return;
        }
        $view->taskCount++;
        $view->updatedAt = new \DateTimeImmutable();
        $this->em->flush();
    }
}
:::

### Query handler over the read model (revised `GetProjectsHandler`) {#read-model-query-heading}

The naive version from [section 24.05](#get-projects-handler-heading) hydrated domain aggregates
only for display. After the projection was introduced, the `GetProjectsHandler` class was rewritten as a plain
DBAL query over the read table: no aggregates and no domain logic, only selecting columns and mapping them
to `ProjectViewModel`. The class name and the `GetProjects` query stayed the same; only the implementation changed.
Neither the callers nor Symfony Messenger know about the change.

:::code{language="php" filename="src/ProjectManagement/GetProjects/Query/GetProjectsHandler.php (over the read model)"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\GetProjects\Query;

use App\ProjectManagement\GetProjects\ViewModel\ProjectViewModel;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
class GetProjectsHandler
{
    public function __construct(
        private readonly Connection $db
    ) {
    }

    /** @return ProjectViewModel[] */
    public function __invoke(GetProjects $query): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT project_id, name, description, owner_id, member_count, task_count, created_at
             FROM project_list_view
             WHERE member_ids @> :userId
             ORDER BY updated_at DESC',
            ['userId' => json_encode([$query->userId])]
        );

        return array_map(
            static fn(array $row): ProjectViewModel => new ProjectViewModel(
                projectId:   $row['project_id'],
                name:        $row['name'],
                description: $row['description'],
                ownerId:     $row['owner_id'],
                memberCount: (int) $row['member_count'],
                taskCount:   (int) $row['task_count'],
                createdAt:   new \DateTimeImmutable($row['created_at']),
            ),
            $rows
        );
    }
}
:::

### Projection idempotence and reconciliation {#read-model-reconciliation-heading}

Asynchronous delivery through Messenger does not guarantee message order. When the transport splits
messages among several workers, `MemberAdded` can arrive before `ProjectCreated`
for the same project. The projection therefore needs two properties.

**Idempotence.** Processing the same event again must not change the result. In the example above,
three details take care of that. `onProjectCreated` first looks for an existing row and, on a second delivery,
ends without writing; `find()` alone is not enough, though, because another worker can insert the row between it and `flush()`,
which is why the code also catches the primary key violation. `onMemberAdded` does not add
a user twice thanks to the `in_array(..., strict: true)` check. `onMemberRemoved` recalculates
`memberCount` from the current length of the array instead of incrementing it.

A weak spot remains in `onTaskCreated`. Incrementing `taskCount` on a repeated delivery adds
an extra one. Pushing the problem off to Messenger's retry strategy (three retries by default) and from there
to the failure transport is not idempotence, only a failure swept aside. The solution goes through the event's
identity: each event will carry its own `eventId`, and the projection will remember the processed IDs. The current
classes carry only `occurredAt`, so this is a change to the payload. `DeduplicateMiddleware` with the
`DeduplicateStamp` stamp (Messenger since version 7.3) does not replace this change. Its lock holds only from dispatch
until handling, so it stops a duplicate dispatch of a pending message but lets a repeated delivery
through. The full idempotent-receiver pattern is described in the chapter [Outbox Pattern](/outbox-pattern#inbox).

**Reconciler.** When an event arrives out of order (the handler ends without writing because `$view === null`) or gets lost, the projection stays stale. The reconciler is a separate process that
looks for differences between the write and the read model at a regular interval and fills in the missing data.
In the study, it is a Symfony console command run from cron once an hour (the frequency is
a compromise between freshness and database load):

:::code{language="php" filename="src/ProjectManagement/Infrastructure/ReadModel/ReconcileProjectListView.php"}
<?php

declare(strict_types=1);

namespace App\ProjectManagement\Infrastructure\ReadModel;

use App\ProjectManagement\Domain\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'project-list:reconcile',
    description: 'Brings the stale project_list_view read model up to date from the source aggregates.',
)]
final class ReconcileProjectListView
{
    public function __construct(
        private readonly ProjectRepository $projects,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = new \DateTimeImmutable();
        $repaired = 0;

        foreach ($this->projects->all() as $project) {
            $view = $this->em->find(ProjectListView::class, $project->id->value);
            $expectedMembers = array_map(
                static fn($id) => $id->value,
                $project->memberIds(),
            );

            if ($view === null) {
                // Missing view: create it and fill in all fields right away.
                $view = new ProjectListView();
                $view->projectId   = $project->id->value;
                $view->ownerId     = $project->ownerId->value;
                $view->createdAt   = $project->createdAt;
                $view->name        = $project->name();
                $view->description = $project->description();
                $view->memberIds   = $expectedMembers;
                $view->memberCount = count($expectedMembers);
                $view->updatedAt   = $now;
                $this->em->persist($view);
                $repaired++;
                continue;
            }

            // Membership is a set: a different order after out-of-order delivery needs no repair.
            $viewMembers = $view->memberIds;
            $sortedExpected = $expectedMembers;
            sort($viewMembers);
            sort($sortedExpected);

            $needsRepair = $view->name !== $project->name()
                || $view->description !== $project->description()
                || $viewMembers !== $sortedExpected
                || $view->memberCount !== count($expectedMembers);

            if (!$needsRepair) {
                continue;
            }

            $view->name        = $project->name();
            $view->description = $project->description();
            $view->memberIds   = $expectedMembers;
            $view->memberCount = count($expectedMembers);
            $view->updatedAt   = $now;
            $repaired++;
        }

        $this->em->flush();
        $io->writeln(sprintf('Reconciled %d projects.', $repaired));

        return Command::SUCCESS;
    }
}
:::

The command uses the invokable syntax that Symfony has recommended since version 7.3. Extending the
`Command` class remains supported; it is only listed as the older form.

The reconciler does not replace the projection; it only evens out what the projection failed to deliver
for technical reasons. In production, an alert on the number of reconciled records pays off: a high number signals
a systemic problem with the transport, not a minor reshuffling of message order.

What this version does not reconcile: `task_count` (it could be computed from `TaskRepository`), `ownerId`
and `createdAt` on an already existing row, and orphaned rows left after deleted projects. Nor does it handle volume: `$this->projects->all()` hydrates all aggregates at once. With thousands of projects, the loop needs
batching by a few hundred items, `EntityManager::clear()` after each batch, and `--limit`
and `--dry-run` switches.

:::callout{type="note"}
If the project moves to Event Sourcing, the reconciler gets simpler: it rebuilds the view by
replaying events from the event store. In this project, the reconciler reads the write model directly,
because the domain events are not persisted (they are published transiently through Messenger).
Details in the chapter [Event Sourcing](/event-sourcing).
:::

### Consistency implications {#read-model-consistency-heading}

The read model is *eventually consistent*. Between the commit of a write and the projection update, there is a window
(typically milliseconds, seconds when Messenger is under load) in which the returned list does not contain a newly
created project. The team covered it in two ways:

- **Optimistic UI update** – after a successful response to a command, the client adds the record
  to its local state and loads the updated read model only on the next navigation. The user sees
  the result of their action immediately.
- **Read-your-writes through the write model** – for critical queries right after a command (e.g., the
  *Detail of a newly created project* page), the handler reads directly from the write model or from a cache keyed
  by the ID of the operation that just completed. The cost: losing the read model's benefits for this one flow.

:::callout{type="warn"}
The Outbox Pattern is a prerequisite for a reliable projection. Without it, the aggregate write and the event publication
can diverge, and the read model stays out of sync. The examples in this chapter have no outbox: events
go to the transport directly from the handler, before the commit. When the commit fails, the projection receives an event
about a project that does not exist. The pattern and its implementation in Symfony are covered in the chapter [Outbox Pattern](/outbox-pattern).
:::

## 24.07 Challenges and decisions {#trade-offs}

The five decisions below show the places where the team hesitated between two defensible options. Instead of
a “correct” answer, there is a context that determined the choice and a price the team pays for it.
In another project, the same question could turn out differently. The final subsection sums up
what the team would do differently today.

### 1. Eventual consistency across contexts {#trade-off-consistency-heading}

**Question:** should writing an activity in **ActivityTracking** be part of the same transaction
as the originating operation (e.g., writing a project), or an asynchronous reaction to a published event?

**Choice:** asynchronous processing through a Messenger transport. The audit must not become a critical point
of failure for the main use case. That property, however, is only guaranteed by an outbox table, which the examples in this
chapter do not have ([Outbox Pattern](/outbox-pattern)). With it, the project write completes even when
the transport is unavailable, and the activity is recorded as soon as the transport is back up. Without it, the dispatch
inside the transaction fails, and the middleware rolls back the project write too.

**Cost:** a user with the auditor role sees a new activity with a delay. For an audit log, where the reader
is not the author of the action, the delay is acceptable. For real-time notifications, the
compromise would not be enough; there, synchronous integration or a websocket push from the projection helps.

### 2. Shared identifiers as a Shared Kernel {#trade-off-shared-kernel-heading}

**Question:** `UserId` appears in all contexts (project owner, assignee,
comment author). Will there be one shared class that the other contexts import, or will each context keep
its own representation as a primitive string?

**Choice:** one class in the owning context, imported by the others. `UserId` lives
in UserManagement, `ProjectId` in ProjectManagement, `TaskId` in TaskManagement; downstream
contexts use these value objects directly. The pattern has a name:
[Shared Kernel](/context-mapping#shared-kernel), a small jointly owned part of the model that none
of the contexts can change on its own. There is only one team and one deployment, and the risk that the UUID format diverges between contexts
is negligible. The shared class also keeps validation in one place.

**Cost:** a dependency on another context's domain layer. When the owning context extends `UserId` with new
validation, it affects all the others. Refactoring a class shared this way is, in practice, a coordinated release.

**Alternative:** If the team split or the contexts were separated into standalone services,
a primitive string would be safer (each context validates on its own) at the cost of duplication. For a monolith
with a single deployment pipeline, the shared class is more pragmatic.

### 3. Synchronous check through a port vs. asynchronous reaction to an event {#trade-off-sync-acl-heading}

**Question:** when assigning a task (`AssignTask`), **TaskManagement** has to
verify that the user being assigned is a member of the project. A synchronous call to the `ProjectChecker` port, or
a purely asynchronous reaction to `TaskAssignmentRequested` with compensation if the membership does not hold?

**Choice:** a synchronous port. The operation must fail immediately if the user is not a member of the project.
The user waits for the command's response and wants to know right away whether the assignment went through, or why not.

**Cost:** **TaskManagement** has a temporal dependency on **ProjectManagement**.
If the other context is unavailable, the assignment fails. In a monolith, this dependency is invisible; in a world of services,
it adds a network hop and the risk of cascading failures.

**Alternative for a distributed system:** **TaskManagement** would keep a local
“project members” projection updated by events from **ProjectManagement**. Validation would run
against a local table, without a network call. For a monolith, this is premature optimization, but once the contexts
were separated, it is the first refactoring that should take place. When such a separation pays off and what it costs
is discussed in the chapter [DDD and Microservices](/ddd-a-microservices). If validation failed only after the assignment was completed,
a compensation scenario would revert the state, a pattern described in the chapter
[Sagas and Process Managers](/sagy-a-process-managery).

### 4. Domain service vs. logic in the handler {#trade-off-domain-service-heading}

**Question:** `TaskAssignmentService::assignTask()` currently only calls
`Task::assign()`. Does a domain service that only delegates make sense?

**Choice:** keep it as a *place for extension*. Task assignment is a domain concept that
will likely grow in the future: notifying the assignee, checking workload, validating deadlines, integrating
with a calendar. The existing abstraction allows these rules to be added without changing the handler, the controller,
or the aggregate itself.

**Cost:** a currently empty abstraction that may seem superfluous to a reader of the code. The chapter Implementation in Symfony 8
labels a domain service that merely wraps a call to a single aggregate as an
[anti-pattern](/implementace-v-symfony#anti-payment-service-heading): it weakens the aggregate and leads
to an anemic model. The exception made here stands or falls on whether rules around assignment really
get added. If they do not, the anti-pattern applies, and the service should go.

**Alternative:** an inline call in the handler and a refactoring at the moment the first reason for
a domain service appears, that is, YAGNI in practice. Both paths are defensible in DDD, and the choice between them is a matter
of team agreement.

### 5. Size of the Project aggregate {#trade-off-aggregate-size-heading}

**Question:** should `Project` contain a list of tasks (`Task[]`) and be a large
aggregate, or are `Project` and `Task` two separate aggregates connected through
`ProjectId`?

**Choice:** two separate aggregates. `Task` holds `ProjectId` as a reference,
but it is not inside `Project`.

**Reasons:**

- Concurrent task additions by different users do not collide on one aggregate. In a large
  `Project`, they would either clash on the project's version, if the handler bumps it manually, or
  silently bypass the invariant over the collection. Doctrine does not bump the root's version on its own when a child
  changes (see [Anti-Patterns and Common Mistakes](/anti-vzory#agregat-problemy-heading)).
- A project can be loaded without its tasks, so listing projects stays cheap.
- A task's transaction changes only the task. The size of the project has no effect on it.

**Cost:** the invariant “a task belongs to an existing project” is enforced at the handler level
(through `ProjectChecker`), not in the domain model. A direct write to the database (e.g., a data import)
can create a task without a project. A foreign key on `project_id` prevents that at the database level.

**Alternative:** If the application required the invariant “a project must not have more than 50 tasks,”
there are two paths. Move the rule into a domain service with an explicit contract, or
make `Task` a component inside the `Project` aggregate – less scalable, but consistent
with that invariant. The rules for aggregate size and its transactional boundary are covered in
[Aggregate Design](/navrh-agregatu#aggregate-size), and anti-patterns such as the *God Aggregate* in
[Anti-Patterns and Common Mistakes](/anti-vzory).

### What would be done differently today {#trade-off-retro-heading}

The team would do three things differently today.

`rename()` and `changeDescription()` do not emit an event. The read model never learns about the name change
and stays stale until the reconciler runs. The fix is a `ProjectRenamed` event, not an hourly cron job.

The events published to ActivityTracking carry internal value objects of the publishing context.
As long as the monolith runs, nobody feels it. The first consumer outside the repository, however, will freeze the domain model
in whatever shape it happens to be in.

`TaskAssignmentService` is still empty. The extension it was created for never arrived,
so according to [decision 4](#trade-off-domain-service-heading), the anti-pattern applies and the service should go.

A catalog of similar friction points is in the chapter
[DDD in Practice – Where It Hurts](/ddd-v-praxi-kde-to-boli): from Doctrine through message ordering
to Ubiquitous Language drift.

## 24.08 Lessons learned {#lessons}

The design described above yields ten points that hold outside this study as well.

1. **Strategic design decides the outcome** – Identifying the five Bounded Contexts and their relationships at the start of the project revealed that the word “user” means something different in each context. Without a Context Map, this semantic difference would have surfaced only in arguments over pull requests.
2. **Ubiquitous Language sharpens the model** – A common language with the domain experts removed ambiguities in the requirements and was mirrored directly in the names of classes and methods. The tester, the developer, and the product manager all talk about `TaskAssigned` instead of each meaning something else.
3. **Aggregates and transaction boundaries** – Small, clearly delimited aggregates kept the data consistent: each guarded its own invariants and changed in a single transaction.
4. **Domain events for integration** – Where a reaction can tolerate a delay, domain events decoupled the Bounded Contexts from synchronous calls. After a task was created, the aggregate published a `TaskCreated` event; ActivityTracking and ProjectListProjection reacted to it independently, without knowing about each other. Verifying membership when assigning a task stayed synchronous, because it has to fail right away ([decision 3](#trade-off-sync-acl-heading)).
5. **CQRS for separating responsibilities** – Commands change state; queries read without side effects. Each side has its own handler, its own model, and its own tests. Symfony Messenger took on the role of the message bus.
6. **Vertical slice architecture for modularity** – Organizing code by features instead of technical layers meant that a change in one feature usually does not touch the others. Each feature carries its own command, handler, controller, and view model. A new feature usually comes into being by adding a directory, not by modifying existing classes.
7. **Testing the domain model** – Domain objects without framework dependencies can be tested with plain PHPUnit without booting the kernel.
   Unit tests verified the behavior of aggregates and domain services, integration tests the cooperation between parts of the system.
   A detailed strategy for DDD projects is in the chapter
   [Testing DDD](/testovani-ddd).
8. **Read models as a separate artifact** – Separating the write and read sides through projections proved its value once the dataset passed several thousand projects. Hydrating aggregates for a listing is expensive; the denormalized read model removed it from the listing entirely, and instead of several `JOIN`s and hundreds of objects, one query over one table remained. The price was eventual consistency, which the team handled with optimistic UI updates combined with read-your-writes for critical scenarios.
9. **Domain analysis comes before code** – The three steps of Event Storming (collecting events, grouping them into subdomains, defining boundaries) worked as a filter against premature technical decomposition. Without this step, the context boundaries would have copied database tables or screen flow, not the semantic blocks of the domain. Two days at the whiteboard are a fraction of what it later costs to move a badly drawn boundary.
10. **Write down the trade-offs** – Not every decision has one correct answer. Shared identifier classes between contexts, eventual consistency for the audit, the synchronous check through a port – each of these choices has a price the team accepted knowing the alternative. Recording these decisions in documentation (ADRs) preserved the context for later refactoring; without it, the discussion would repeat itself half a year later.

## 24.09 Further reading {#further-reading}

- Eric Evans, *Domain-Driven Design* (Addison-Wesley, 2003) – a single running shipping domain that accompanies the whole book; open-source implementation [citerus/dddsample-core](https://github.com/citerus/dddsample-core).
- Vaughn Vernon, *Implementing Domain-Driven Design* (Addison-Wesley, 2013) and the samples [VaughnVernon/IDDD_Samples](https://github.com/VaughnVernon/IDDD_Samples). The `iddd_agilepm` context covers practically the same domain as this study, but it keeps identity as a separate context that the others work with through translation.
- Vlad Khononov, *Learning Domain-Driven Design* (O'Reilly, 2021) – a help-desk SaaS as the running example, including subdomain classification.
- DDD Crew, [*DDD Starter Modelling Process*](https://github.com/ddd-crew/ddd-starter-modelling-process) – eight steps from understanding the business to code. This chapter goes through the Discover, Decompose, Strategize, Connect, Define, and Code steps; it leaves Understand and Organise aside.
- [CodelyTV/php-ddd-example](https://github.com/CodelyTV/php-ddd-example) – a runnable PHP reference with the structure `src/<BoundedContext>/<Module>/{Application,Domain,Infrastructure}` and its own aggregate base class.
- Mathias Verraes, [*Patterns for Decoupling in Distributed Systems: Explicit Public Events*](https://verraes.net/2019/05/patterns-for-decoupling-distsys-explicit-public-events/) – why only a small, deliberately marked subset of events is public.

:::faq{}
- question: What domain does the case study describe?
  answer: 'A project and task management system: users create projects, add tasks, assign them to team members, change their status, and comment on them. The scenario is illustrative: the team, the numbers, and the decisions are fictional and serve as one continuous demonstration of the design. The domain is rich enough to cover both the strategic (Context Map) and the tactical (aggregate, domain service) patterns of DDD, yet manageable within a single chapter. The specific requirements are in the <a href="#requirements">Requirements section</a>.'
- question: Why is the system split into five Bounded Contexts instead of one model?
  answer: 'Each context has different semantics: UserManagement handles identity, ProjectManagement the project lifecycle, TaskManagement the state transitions of tasks, CommentManagement communication, and ActivityTracking the audit. The split reflects real domain boundaries and allows each context to evolve independently, with its own language and its own invariants. Sharing a single model would lead to an overgrown aggregate (God Aggregate) and to compromises between semantically different areas. The discussion is in the <a href="#architecture">Architecture section</a>.'
- question: How do the Bounded Contexts communicate with each other?
  answer: 'The primary means of integration is domain events: after an operation completes, the aggregate publishes an event (e.g., <code>TaskCreated</code>) that other contexts react to asynchronously through Messenger. Synchronous queries between contexts go through ports: the interface lies in the domain of the calling context, the adapter to the other context in its infrastructure. The calling context''s domain thus does not depend on the details of the other one. A concrete example is in the <a href="#implementation">Implementation section</a>.'
- question: What did the vertical slice architecture bring?
  answer: 'Each feature (CreateProject, AssignTask, AddComment) was built as a separate package with its own command, handler, controller, and view model. A change in a feature does not reach into the other slices. Changes rippling across layers, typical of horizontal splitting, almost never occur in such a layout. A detailed comparison is in the chapter <a href="/architektonicke-styly#vertical-slice">Architectural Styles</a>.'
- question: Why does it make sense to separate the read model from the domain model?
  answer: 'The domain model exists to enforce invariants and represent domain rules; a project listing needs no invariants. Hydrating an aggregate only to display a name and a member count is expensive. As the dataset grows, it matters whether a listing means one query over one table or several <code>JOIN</code>s and hundreds of assembled objects. A denormalized read model updated through projections makes it possible to separate the pace of writes and reads and to optimize each side separately. The price is eventual consistency. The concrete implementation is in the <a href="#read-model">Read models and projections section</a>.'
- question: What are the three most important lessons from the project?
  answer: 'First, a Context Map drawn before the code separates the meanings a single word carries in different parts of the system; without it, the difference surfaces only in arguments over pull requests. Second, a Ubiquitous Language built with domain experts keeps the same terms in the code, in the ticket, and in conversation. Third, small aggregates with a clear transactional boundary keep the model consistent without distributed transactions. The full list, including the lessons about read models and deliberate trade-offs, is in the <a href="#lessons">Lessons learned section</a>.'
- question: What was the hardest decision in the project?
  answer: 'The choice between synchronously verifying project membership (through the <code>ProjectChecker</code> port) and an asynchronous reaction through a local projection. In a monolith, the synchronous path means fewer moving parts, but it creates a temporal dependency between contexts. The study chooses the synchronous variant as a pragmatic compromise for the monolith phase, knowing that splitting into services will bring a refactoring to a local projection. The full context of the decision, including the other four trade-offs, is in the <a href="#trade-offs">Challenges and decisions section</a>.'
:::
