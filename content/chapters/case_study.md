---
route: case_study
path: /pripadova-studie
title: Případová studie
page_title: "Případová studie: Implementace DDD v Symfony | DDD Symfony"
meta_description: "Systém pro správu projektů v DDD krok za krokem: Bounded Contexts, agregáty, CQRS, projekce s reconciliation a event-driven workflow v Symfony 8."
meta_keywords: "případová studie DDD, Symfony projekt, bounded contexts, strategický design, taktický design, agregáty, doménové události, CQRS, kompletní implementace, analýza domény, návrh, vývoj, testování, reálný projekt, DDD v praxi"
og_type: article
published: "2025-04-24"
modified: "2026-11-22"
breadcrumb_name: Případová studie
schema_type: TechArticle
schema_headline: "Případová studie: Implementace DDD v Symfony"
chapter_number: "24"
category: Syntéza
deck: "Jeden projekt od začátku do konce: systém pro správu projektů v Symfony 8. Analýza domény, hledání Bounded Contextů, strategický a taktický design a implementace s CQRS."
reading_time: 37
difficulty: 4
github_examples: null
---

## 24.01 Úvod {#introduction}

Ilustrativní scénář: tým, čísla i rozhodnutí v této kapitole jsou smyšlené. Slouží jako souvislá ukázka DDD a CQRS v jednom projektu.

Tým dostal zadání postavit systém pro správu projektů. Uživatelé zakládají projekty, přidávají úkoly, přiřazují
je členům týmu, mění jejich stav a komentují je. Zadání vypadá triviálně a první instinkt vývojáře je tabulka `projects`,
tabulka `tasks` s cizím klíčem, tabulka `comments` a `TaskService`, který vše obslouží. Za tři měsíce má `TaskService`
osm set řádků a každá změna v přiřazování úkolů rozbije reportování. Studie ukazuje druhou cestu:
strategický a taktický design podle DDD s CQRS v Symfony 8, od prvního workshopu po projekce s reconciliation.

## 24.02 Požadavky {#requirements}

Systém pro správu projektů má následující požadavky:

- Uživatelé se mohou registrovat a přihlašovat.
- Uživatelé mohou vytvářet projekty.
- Uživatelé mohou přidávat úkoly do projektů.
- Uživatelé mohou přiřazovat úkoly členům týmu.
- Uživatelé mohou měnit stav úkolů (To Do, In Progress, Done).
- Uživatelé mohou přidávat komentáře k úkolům.
- Uživatelé mohou sledovat aktivitu na projektech a úkolech.
- Systém musí být škálovatelný a udržitelný.

## 24.03 Doménová analýza {#discovery}

Architektura začíná rozhovorem s doménovými experty, ne kódem. Než přijde rozhodnutí o tabulkách
a třídách, musí tým vědět, co se v doméně děje a kde leží hranice. Pět Bounded Contexts z následující
[sekce Architektura](#architecture) nevypadlo z hlavy architekta. Vyplynulo ze tří kroků
*Event Stormingu*: sběru doménových událostí, jejich seskupení do subdomén a vykreslení
kontextových hranic. Formát pochází od Alberta Brandoliniho; notaci, průběh workshopu i jeho
anti-vzory rozebírá kapitola [Event Storming](/event-storming).

### Krok 1: Sběr doménových událostí {#discovery-events-heading}

První workshop hledal odpověď na otázku „co se v systému děje“. Doménoví experti v chronologickém
pořadí formulovali události, které pro ně mají význam, bez ohledu na strukturu kódu, frameworku nebo databáze.
Cílem je zachytit slovník ([Ubiquitous Language](/zakladni-koncepty#ubiquitous-language)),
ne implementaci.

- Uživatel se zaregistroval.
- Uživatel se přihlásil.
- Uživatel vytvořil projekt.
- Vlastník projektu pozval dalšího uživatele jako člena.
- Pozvaný uživatel přijal pozvánku do projektu.
- Vlastník projektu odebral člena.
- Člen projektu přidal úkol.
- Vlastník přiřadil úkol členovi.
- Přiřazený člen převzal úkol (stav `To Do` → `In Progress`).
- Přiřazený člen dokončil úkol (`In Progress` → `Done`).
- Člen projektu přidal komentář k úkolu.
- Autor komentáře komentář upravil.
- Systém zaznamenal aktivitu pro audit.

Slovník událostí přinesl důležité zjištění dřív, než vznikl jakýkoli kód. Slovo „uživatel“ má
v každém kontextu jiný význam: v **UserManagement** je to identita s e-mailem a heslem,
v **ProjectManagement** je to vlastník nebo člen, v **TaskManagement** přiřazený
řešitel a v **CommentManagement** autor textu. Z tohoto zjištění vyrostlo rozdělení
do Bounded Contexts.

### Krok 2: Seskupení událostí do subdomén {#discovery-grouping-heading}

Tým druhý den shlukoval události podle významu. Pro každou skupinu padla otázka, kdo z byznysu za ni odpovídá.
Skupina, které rozumí jediný expert, je kandidát na subdoménu. Výsledkem byla mapa událostí na subdomény:

| Subdoména | Událost | Doménový expert |
|---|---|---|
| **UserManagement** | UserRegistered | Bezpečnostní administrátor |
| **UserManagement** | UserSignedIn | Bezpečnostní administrátor |
| **ProjectManagement** | ProjectCreated | Projektový manažer |
| **ProjectManagement** | MemberAdded | Projektový manažer |
| **ProjectManagement** | MemberRemoved | Projektový manažer |
| **TaskManagement** | TaskCreated | Týmový vedoucí |
| **TaskManagement** | TaskAssigned | Týmový vedoucí |
| **TaskManagement** | TaskStatusChanged | Týmový vedoucí |
| **CommentManagement** | CommentAdded | Týmový vedoucí |
| **CommentManagement** | CommentEdited | Týmový vedoucí |
| **ActivityTracking** | ActivityRecorded | Compliance / interní audit |

Sloupec *Doménový expert* pomáhá ověřit, že se hranice kontextů kryjí
s organizační realitou. Kontext, který potřebuje čtyři různé experty, nejspíš slepuje nesouvisející
odpovědnosti. Řídí-li naopak dva kontexty tentýž expert, jsou kandidáty na sloučení – nebo expert
pokrývá víc rolí, než je zdravé.

### Klasifikace subdomén {#discovery-subdomain-types-heading}

Pět subdomén neznamená pět stejně důležitých částí systému. Před převodem na kontexty zařadil tým každou
z nich do jedné ze tří kategorií podle kapitoly [Subdomény](/subdomeny#tri-kategorie). Zařazení
rozhoduje o tom, kolik modelování si která část zaslouží.

| Subdoména | Kategorie | Důsledek pro návrh |
|---|---|---|
| **ProjectManagement** | Core | vlastní model, bohaté invarianty, nejvíc času na workshopu |
| **TaskManagement** | Core | stavový automat úkolu je to, čím se produkt liší |
| **CommentManagement** | Supporting | malý model, žádná investice do taktických vzorů navíc |
| **ActivityTracking** | Supporting | append-only log bez invariantů |
| **UserManagement** | Generic | registrace, přihlášení, reset hesla – vyřešený problém |

Zařazení **UserManagement** mezi Generic jde proti prvnímu instinktu postavit vlastní autentizaci.
Kolik taková volba stojí, ukazuje [Subdomény](/subdomeny#custom-auth-warning-heading). Kontext ve
studii zůstává, protože nese hranici a vztah v Context Mapě. Jeho model je ale tenký: identita,
e-mail a delegace na Symfony Security, respektive na externího poskytovatele identity. Doménová
práce se soustředí do dvou Core kontextů.

Bez tohoto kroku dostane každý kontext stejnou investici do modelu, což je anti-vzor
[„všechno je Core“](/subdomeny#vsechno-core-antipattern).

### Krok 3: Definice kontextových hranic {#discovery-boundaries-heading}

Třetí krok převedl subdomény na Bounded Contexts, tedy jednotky, ve kterých má slovník jeden význam, model jedny
invarianty a kód jednu modulovou hranici. Kritéria pro hranici byla tři:

1. **Sémantická koherence** – slova uvnitř kontextu mají jeden význam. Pokud „status“ znamená
   jednou stav úkolu a podruhé stav projektu, je to signál pro rozdělení.
2. **Vlastnictví domény** – každý kontext má jednoho doménového experta odpovědného za pravidla
   a slovník. Bez identifikovatelného vlastníka jsou rozhodnutí o modelu náhodná.
3. **Tempo změn** – části systému, které se mění společně, patří do téhož kontextu. Pokud změna
   v **TaskManagement** opakovaně vynucuje úpravu v **CommentManagement**, je hranice
   mezi nimi špatně vedená.

Převod dopadl 1:1, z každé subdomény vznikl právě jeden kontext. To je výchozí cíl, ne automatický
výsledek. Rozdělit subdoménu do víc kontextů se vyplatí jen z provozních důvodů, třeba kvůli
odděleným vývojovým cyklům. Častější je opačný případ: několik drobných Supporting a Generic
subdomén se vejde do jednoho kontextu ([Subdomény](/subdomeny#subdomeny-na-bc)).

V tomto projektu ukazovala všechna tři kritéria stejným směrem. Opačný signál přinesl jen
krok 2: **TaskManagement** a **CommentManagement** řídí tentýž týmový vedoucí, takže byly
kandidáty na sloučení. Tým je ponechal oddělené kvůli sémantické koherenci: „uživatel“ je
v jednom kontextu přiřazený řešitel, ve druhém autor textu. Kompletní mapa vztahů mezi kontexty
(Partnership, Customer/Supplier, Open Host Service) je v [sekci Architektura](#architecture).
Hlubší teoretický základ pro identifikaci kontextů poskytují kapitoly
[Co je Domain-Driven Design](/co-je-ddd) a
[Základní koncepty DDD](/zakladni-koncepty).

:::callout{type="note"}
Event Storming není jednorázový workshop. Po prvním nasazení se ukazují události, se kterými tým nepočítal
(`InvitationExpired`, `TaskBlocked`), i události, které se v praxi nepoužívají.
Doménový model je *živý dokument*. Při každém větším přírůstku se vyplatí ověřit, že slovník
v kódu odpovídá slovníku v týmu.
:::

## 24.04 Architektura {#architecture}

Strategická úroveň drží pět Bounded Contexts a Context Mapu jejich vztahů; typy vztahů, které
mapa používá, zavádí kapitola [Bounded Context a Context Mapping](/context-mapping). Na taktické úrovni žijí
agregáty, hodnotové objekty, doménové události a doménové služby. Kód je organizovaný do vertikálních řezů (vertical slices):
každá feature obsahuje vše od příkazu po view model. Změna v přiřazování úkolů se neprojeví v reportování,
protože obě věci žijí v různých slicích a komunikují přes explicitní kontrakty.

### Strategický design: Bounded Contexts a Context Map

Z doménové analýzy v [sekci 24.03](#discovery) vyšlo pět kontextů:

- **UserManagement** – identita, registrace, autentizace; vlastník přístupových práv uživatelů.
- **ProjectManagement** – životní cyklus projektů a členství uživatelů v projektu.
- **TaskManagement** – úkoly, jejich přiřazování a stavové přechody.
- **CommentManagement** – komentáře a zpětná vazba k úkolům.
- **ActivityTracking** – auditní stopa nad událostmi z ostatních kontextů.

:::diagram{fig="24.4-A" title="Context Map: vztahy mezi pěti Bounded Contexts" src="images/diagrams/15_case_study/context_map.svg"}
:::

Vztahy zachycené v Context Mapě:

- **UserManagement ⟷ ProjectManagement** – *Partnership*. Modely zůstávají oddělené:
  UserManagement drží identitu, ProjectManagement členství v projektu. Pozvání a přijetí člena
  ale potřebuje oba kontexty, proto se jejich vývoj plánuje a vydává společně.
- **ProjectManagement → TaskManagement** – *Customer/Supplier*.
  TaskManagement formuluje, jaký kontrakt o existenci a členství projektu potřebuje.
  Kdy a v jakém tvaru ho dodá, rozhoduje ProjectManagement jako upstream.
- **TaskManagement → CommentManagement** – *Customer/Supplier*. Komentář drží `TaskId`
  a bez úkolu ztrácí smysl, takže kontrakt dodává TaskManagement. CommentManagement své potřeby
  jako downstream vznáší, o jejich dodání ale rozhoduje upstream. Bez tohoto hlasu by šlo
  o Conformist.
- **Všechny kontexty → ActivityTracking** – doménové události na sdílené sběrnici.
  Diagram tento vztah popisuje jako *Open Host Service / Published Language*. Sedí to jen
  zčásti: publikované události nesou `ProjectId`, `UserId` a `TaskStatus`, tedy interní typy
  vydávajícího kontextu. Published Language je proti tomu samostatný výměnný formát, díky kterému konzument
  závisí na *schématu* události, ne na třídách publishera. Dokud tenká integrační událost
  s primitivy nevznikne, jde o publikaci interního modelu ven
  ([Open Host Service](/context-mapping#ohs),
  [Published Language](/context-mapping#published-language)).
- **Sdílené identifikátory** – `UserId`, `ProjectId` a `TaskId` tvoří minimální
  [Shared Kernel](/context-mapping#shared-kernel). V diagramu stojí ve vlastním balíčku, v kódu žijí
  ve vlastnickém kontextu a ostatní je importují. Evansova podmínka vzoru je závazek koordinovat
  každou změnu; zde ho drží jediná okolnost: tým je jeden. Cena a alternativa jsou
  v [sekci 24.07.2](#trade-off-shared-kernel-heading).

Partnership i Customer/Supplier popisují spolupráci týmů. Studii přitom vyvíjí jediný tým
a pět kontextů je víc, než kolik jich jeden tým podle
[pravidla kognitivní zátěže](/team-topologies#cognitive-load-rule) dlouhodobě unese.
Studie ukazuje hranice modelu, ne týmovou topologii. Mapa říká, jak budou kontexty
spolupracovat, až je převezmou samostatné týmy.

**Hranici mezi TaskManagement a ProjectManagement drží port, ne Anti-Corruption Layer.** Oba
kontexty pracují s týmiž třídami `ProjectId` a `UserId` importovanými z vlastnických kontextů,
takže se nic nepřekládá. Zbývá obrácení závislosti: port `ProjectChecker` je definovaný v doméně
TaskManagement a jeho infrastrukturní implementace je adaptér do ProjectManagement.
[Anti-Corruption Layer](/context-mapping#acl) v Evansově smyslu z něj bude ve chvíli, kdy do
adaptéru přibude překlad mezi dvěma modely, například až ProjectManagement odejde do vlastní
služby s vlastním tvarem odpovědi. Popisek „ACL“ v diagramu tedy pojmenovává cílový stav, ne
dnešní. Volbu mezi synchronní a asynchronní integrací rozebírá
[sekce 24.07.3](#trade-off-sync-acl-heading).

Pro asynchronní integraci mezi kontexty slouží doménové události publikované přes Symfony Messenger.
Konkrétní ukázka projekce, která naslouchá událostem ze dvou kontextů (ProjectManagement a TaskManagement), je v
[sekci 24.06](#read-model).

### Taktický design a struktura projektu

Základ taktické úrovně tvoří entity a hodnotové objekty. Entita má identitu, která přetrvává změnu atributů (User, Project, Task). U hodnotového objektu rozhodují jen hodnoty; identitu nemá a nemění se (UserId, ProjectId, TaskStatus). Nad nimi stojí čtyři další stavební kameny. Agregát drží skupinu objektů, kterou doména mění jako jednu jednotku; zde jím je `Project` a samostatně `Task`. Doménová událost zaznamenává, co se stalo a co má význam pro doménové experty (`ProjectCreated`, `TaskAssigned`). Repozitář zapouzdřuje persistenci agregátu, takže doménový kód o databázi neví. A doménová služba nese pravidlo, které nepatří žádné entitě ani hodnotovému objektu; v této studii `TaskAssignmentService`, jehož existenci rozebírá [sekce 24.07.4](#trade-off-domain-service-heading).

Struktura adresářů odráží strategický i taktický design. Každý Bounded Context má vlastní doménovou vrstvu, infrastrukturu i feature slices; sdílené komponenty žijí v `SharedKernel/`:

:::code{language="bash" filename="snippet.sh"}
src/
├── UserManagement/            # Bounded Context: Správa uživatelů
│   ├── Domain/                # Doménová vrstva
│   │   ├── Model/             # Doménové modely
│   │   │   └── User.php        # Entita uživatele (Aggregate Root)
│   │   ├── ValueObject/       # Hodnotové objekty
│   │   │   ├── UserId.php
│   │   │   └── Email.php
│   │   ├── Event/             # Doménové události
│   │   │   └── UserRegistered.php
│   │   └── Repository/        # Repozitáře (rozhraní)
│   │       └── UserRepository.php
│   ├── Infrastructure/        # Infrastrukturní vrstva
│   │   └── Repository/        # Implementace repozitářů
│   │       └── DoctrineUserRepository.php
│   ├── Registration/          # Feature: Registrace uživatele
│   │   ├── Command/           # Příkazy
│   │   │   ├── RegisterUser.php
│   │   │   └── RegisterUserHandler.php
│   │   └── Controller/        # Kontrolery
│   │       └── RegistrationController.php
│   ├── Authentication/        # Feature: Autentizace
│   │   └── Controller/        # Kontrolery
│   │       └── SecurityController.php
│   └── GetUser/               # Feature: Získání uživatele
│       ├── Query/             # Dotazy
│       │   ├── GetUser.php
│       │   └── GetUserHandler.php
│       └── ViewModel/         # View modely
│           └── UserViewModel.php
├── ProjectManagement/         # Bounded Context: Správa projektů
│   ├── Domain/
│   │   ├── Model/
│   │   │   ├── Project.php     # Entita projektu (Aggregate Root)
│   │   │   └── ProjectMember.php
│   │   ├── ValueObject/
│   │   │   ├── ProjectId.php
│   │   │   └── ProjectStatus.php
│   │   ├── Event/
│   │   │   ├── ProjectCreated.php
│   │   │   ├── MemberAdded.php
│   │   │   └── MemberRemoved.php
│   │   ├── Exception/         # Pojmenované doménové výjimky
│   │   │   └── ProjectOwnerCannotBeRemovedException.php
│   │   └── Repository/
│   │       └── ProjectRepository.php
│   ├── Infrastructure/
│   │   └── Repository/
│   │       └── DoctrineProjectRepository.php
│   ├── CreateProject/         # Feature: Vytvoření projektu
│   │   ├── Command/
│   │   │   ├── CreateProject.php
│   │   │   └── CreateProjectHandler.php
│   │   └── Controller/
│   │       └── ProjectController.php
│   └── GetProjects/           # Feature: Seznam projektů
│       ├── Query/
│       │   ├── GetProjects.php
│       │   └── GetProjectsHandler.php
│       ├── Controller/
│       │   └── ProjectsController.php
│       └── ViewModel/
│           └── ProjectViewModel.php
├── TaskManagement/            # Bounded Context: Správa úkolů
│   ├── Domain/
│   │   ├── Model/
│   │   │   └── Task.php        # Entita úkolu (Aggregate Root)
│   │   ├── ValueObject/
│   │   │   ├── TaskId.php
│   │   │   └── TaskStatus.php
│   │   ├── Event/
│   │   │   ├── TaskCreated.php
│   │   │   ├── TaskAssigned.php
│   │   │   └── TaskStatusChanged.php
│   │   ├── Service/           # Doménové služby
│   │   │   └── TaskAssignmentService.php
│   │   ├── Port/              # Porty do jiných kontextů
│   │   │   └── ProjectChecker.php
│   │   ├── Exception/
│   │   │   ├── AssigneeNotProjectMemberException.php
│   │   │   ├── InvalidTaskStateTransitionException.php
│   │   │   ├── ProjectNotFoundException.php
│   │   │   └── TaskNotFoundException.php
│   │   └── Repository/
│   │       └── TaskRepository.php
│   ├── Infrastructure/
│   │   └── Repository/
│   │       └── DoctrineTaskRepository.php
│   ├── CreateTask/            # Feature: Vytvoření úkolu
│   │   ├── Command/
│   │   │   ├── CreateTask.php
│   │   │   └── CreateTaskHandler.php
│   │   └── Controller/
│   │       └── TaskController.php
│   ├── AssignTask/            # Feature: Přiřazení úkolu
│   │   ├── Command/
│   │   │   ├── AssignTask.php
│   │   │   └── AssignTaskHandler.php
│   │   └── Controller/
│   │       └── AssignController.php
│   ├── ChangeStatus/          # Feature: Změna stavu úkolu
│   │   ├── Command/
│   │   │   ├── ChangeTaskStatus.php
│   │   │   └── ChangeTaskStatusHandler.php
│   │   └── Controller/
│   │       └── StatusController.php
│   └── GetTask/               # Feature: Získání úkolu
│       ├── Query/
│       │   ├── GetTask.php
│       │   └── GetTaskHandler.php
│       └── ViewModel/
│           └── TaskViewModel.php
├── CommentManagement/         # Bounded Context: Správa komentářů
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
│   └── AddComment/            # Feature: Přidání komentáře
│       ├── Command/
│       │   ├── AddComment.php
│       │   └── AddCommentHandler.php
│       └── Controller/
│           └── CommentController.php
├── ActivityTracking/          # Bounded Context: Sledování aktivity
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
│   └── RecordActivity/        # Feature: Zaznamenání aktivity
│       ├── Command/
│       │   ├── RecordActivity.php
│       │   └── RecordActivityHandler.php
│       └── Controller/
│           └── ActivityController.php
└── SharedKernel/              # Sdílené komponenty
    ├── Domain/                # Sdílená doménová logika
    │   ├── AggregateRoot.php  # Bázová třída agregátu (record/releaseEvents)
    │   └── Bus/               # Rozhraní pro message bus
    │       ├── CommandBus.php   # Rozhraní pro command bus
    │       └── QueryBus.php     # Rozhraní pro query bus
    └── Infrastructure/        # Sdílená infrastruktura
        ├── Bus/               # Implementace message bus
        │   ├── MessengerCommandBus.php  # Implementace command bus
        │   └── MessengerQueryBus.php  # Implementace query bus
        └── Persistence/        # Sdílená persistence
            └── DoctrineTypes/    # Vlastní Doctrine typy
                └── UuidType.php    # Typ pro UUID
:::

## 24.05 Implementace {#implementation}

:::callout{type="note"}
### Co kapitola ukazuje a co ne {#co-neukazuje-heading}

Studie ukazuje **rozhodnutí**, ne kompletní repozitář k opsání. Jde o samostatný
projekt (správa projektů a úkolů), ne o další kontext e-shopu z předchozích kapitol.
Agregáty `Project` a `Task` s kanonickým `Order` ani `User` nesdílejí kód, jen
konvence. Kdo si studii chce postavit, dopíše zhruba stejný objem kódu, jaký tu vidí.
Konkrétně:

- **Doctrine custom typy** pro identifikátory (`project_id`, `user_id`, `task_id`)
  a pro seznam členů (`user_id_list`). Mapování je používá, ukázku jednoho typu
  má [Implementace v Symfony](/implementace-v-symfony#doctrine-custom-types).
- **Repozitáře** obou agregátů. Jejich rozhraní jde odvodit z volajícího kódu:
  `save()`, `get()`, `findByMemberId()`, `all()`.
- **Doménové výjimky** včetně pojmenovaných továren, na které se handlery odkazují.
- **Kontrolery**. Strom je jmenuje, kapitola je neukazuje; návratovou hodnotu
  handleru si kontroler vytáhne z `HandledStamp`.
- **Slice `CreateTask`** a konfiguraci Messengeru s routingem událostí na transport.

Bázová třída `AggregateRoot` a hodnotové objekty `UserId` i `TaskId` následují
konvence ze [Základních konceptů](/zakladni-koncepty#aggregate-root-lifecycle).
:::

### Ubiquitous Language {#ubiquitous-language-heading}

Slovník vznikl s doménovými experty na workshopu. Tytéž pojmy se objevují ve třídách, v rozhovoru
s produktovým manažerem i v ticketech:

- **Project** – Organizační jednotka, která sdružuje související úkoly a členy týmu.
- **Task** – Jednotka práce v projektu, kterou je třeba dokončit.
- **Assignee** – Člen týmu, kterému je úkol přiřazen.
- **Status** – Stav úkolu (To Do, In Progress, Done).
- **Comment** – Textová zpětná vazba k úkolu.
- **Activity** – Záznam o akci provedené v systému.

### Doménový model: Projekt (kořen agregátu) {#project-model-heading}

Agregát nese Doctrine atributy přímo na doménové třídě, což je pragmatická výchozí volba
podle kapitoly [Implementace v Symfony](/implementace-v-symfony#mapping-volba-heading). Třída dědí
z `AggregateRoot` (sdílené chování pro `record` a `releaseEvents`, viz
[lifecycle agregátu](/zakladni-koncepty#aggregate-root-lifecycle)) a je `final`,
protože z agregátu se dědit nemá. Konstruktor je `private`
a agregát vzniká přes statickou tovární metodu `create()`.

`final` u Doctrine entity potřebuje nativní lazy objekty. Zapíná je
`$config->enableNativeLazyObjects(true)` na PHP 8.4; metoda přibyla v ORM 3.4.0
a od 3.5 je starý režim generovaných proxy vedený jako zastaralý. Bez nich potřebuje
Doctrine proxy odvozenou z entity a `final` neprojde.

`public readonly` identifikátor je ale samostatný problém, který nativní lazy objekty
neřeší. `find()`, `persist()` i `flush()` fungují, jenže hydratace už existujícího
objektu ne: `$em->refresh($project)` i první dotknutí reference z `$em->getReference()`
skončí na `LogicException: Attempting to change readonly property`. Doctrine při
rehydrataci zapisuje vlastnost znovu a u `readonly` vlastnosti s objektovou hodnotou
změnu odmítne, protože nově sestavený `ProjectId` není tatáž instance. Reference
z `getReference()` narazí na identifikátor, `refresh()` na každou takovou vlastnost
včetně `createdAt`. Kdo `getReference()` používá, dá identifikátoru běžnou `private`
vlastnost s getterem, jako to dělá `Task` níže; `refresh()` nad agregátem s `readonly`
objekty nevolá.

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
// UserId žije v UserManagement; ostatní kontexty ho importují (viz sekci 24.07.2)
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
                return; // již je členem – idempotentní operace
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
            return; // nebyl členem – idempotentní operace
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

Výjimky nesou jméno pravidla, které se porušilo. `ProjectOwnerCannotBeRemovedException` dědí
z `\DomainException` a nabízí statickou tovární metodu; tvar ukazuje kapitola
[Implementace v Symfony](/implementace-v-symfony#custom-exception-heading).

Sloupec `version` s `#[ORM\Version]` zapíná optimistické zamykání. Ukázkové handlery ale verzi
nikam nepředávají, takže konflikt odhalí až Doctrine při `flush()`. Kontrola očekávané verze
v handleru (`find($id, LockMode::OPTIMISTIC, $expectedVersion)`) je krok, který ve studii chybí.

`rename()` a `changeDescription()` žádnou událost neemitují. Projekce ze
[sekce 24.06](#read-model) se o změně nedozví a read model zůstává zastaralý až do běhu
reconcileru. Rozdíl ve jménu patří přesně k odchylkám, které reconciler dorovnává.

:::callout{type="note"}
`UserId` žije ve vlastnickém kontextu UserManagement; ostatní kontexty
třídu importují. Cenu této volby a alternativu (samostatný primitiv v každém kontextu)
rozebírá [sekce 24.07.2](#trade-off-shared-kernel-heading). V kontextech, kde
by se model musel rozejít (jiná validace, jiná sériová reprezentace), by sdílená
třída nestačila a kontext by si držel vlastní kopii.
:::

### Doménový model: Úkol (kořen agregátu) {#task-model-heading}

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
// ProjectId a UserId se importují z vlastnických kontextů (viz sekci 24.07.2)
use App\ProjectManagement\Domain\ValueObject\ProjectId;
use App\UserManagement\Domain\ValueObject\UserId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tasks')]
final class Task extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'task_id')]
    private TaskId $id; // bez readonly: jinak getReference() skončí na LogicException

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

### Doménové události {#domain-events-heading}

Agregáty zaznamenávají skutečnosti, které mají pro doménu význam. Událost je neměnný záznam minulého
děje, proto jsou všechny třídy `final readonly` s veřejnými promovanými parametry. Vlastnost
`occurredAt` nese okamžik vzniku. Výchozí `new \DateTimeImmutable()` ovšem přebírá časovou zónu
serveru; UTC zaručí až explicitně předaná hodnota. Payload obsahuje minimální množinu identifikátorů
a hodnot potřebnou k rekonstrukci kontextu. Teoretický základ doménových událostí je v kapitole
[Základní koncepty DDD](/zakladni-koncepty#domain-events); návaznost na Event
Sourcing v kapitole [Event Sourcing](/event-sourcing).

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
        // Popis patří do payloadu, i když ho žádný invariant nehlídá.
        // Read model ho má ve sloupci, a co událost nenese, projekce
        // nemá kde vzít – a nikdo si toho nevšimne, protože nic nespadne.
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
Doménová událost zde nese pouze identifikátory a hodnoty, ne celý agregát. Konzument si
zbytek dat podle potřeby dohledá přes repozitář nebo lokální projekci. Vložit do události
referenci na živý agregát je anti-vzor: při opakovaném zpracování vede k nekonzistentnímu
stavu, pokud se agregát mezitím změnil. Tlustá událost s kopií hodnot (Event-Carried State
Transfer) je jiná věc a má své místo.
:::

### Hodnotové objekty: identifikátory a stav úkolu {#value-objects-heading}

Identifikátory `ProjectId`, `TaskId` a `UserId` mají stejnou stavbu: konstruktor předaný
string jen ověří, nové UUID vydává statická metoda `generate()`. Vlastnost `$value` nese surový
string pro persistenci, `equals()` srovnává podle hodnoty. `TaskStatus` je výčtový typ,
jehož případy pojmenovávají stavy doménovým jazykem. Plný rozbor hodnotových objektů obsahuje kapitola
[Základní koncepty DDD](/zakladni-koncepty#value-objects).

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

    // Doctrine skládá klíč identity mapy přes implode() nad identifikátorem.
    // Bez __toString() padne už persist().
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
`ProjectId::generate()` vydá nové UUID v7, časově řazené, a proto vhodné jako primární klíč.
`new ProjectId($uuid)` hydratuje existující identifikátor z databáze nebo z příchozího příkazu.
Validace tak zůstává v konstruktoru, generování v pojmenované metodě. `TaskId` a `UserId`
následují stejnou konvenci. Diskuse o sdílení těchto VO mezi kontexty (sdílená třída vs. duplikace)
je v [sekci 24.07.2](#trade-off-shared-kernel-heading).
:::

Přechodová tabulka používá `match` nad polem dvou případů. Porovnání je striktní a u polí probíhá
prvek po prvku; případy výčtového typu jsou singletony, takže dvojice `[$this, $next]` sedne právě
na jeden řádek tabulky. Zápis je hutný, za cenu toho, že ho čtenář musí přečíst dvakrát.

### Command: Vytvoření projektu (Command Pattern) {#create-project-command-heading}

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

### Command Handler: Zpracování vytvoření projektu (Application Service) {#create-project-handler-heading}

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

        $this->projectRepository->save($project); // persist agregátu
        $this->em->flush();                       // zápis SQL; commit řídí middleware command busu

        foreach ($project->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }

        return $project->id->value;
    }
}
:::

Pořadí `save()` → `flush()` → `releaseEvents()` → `dispatch()` je záměrné. Publikovat před
flushem znamená oznámit změnu, kterou databáze ještě může odmítnout. Commit ale řídí middleware
`doctrine_transaction` až po návratu handleru, takže dispatch běží uvnitř otevřené transakce.
Synchronnímu posluchači to nevadí, rollback vrátí i jeho zápisy. Zpráva na asynchronním transportu
ale odejde dřív, než se commit povede. Tuto mezeru i cestu přes transakční tabulku rozebírají
[Základní koncepty DDD](/zakladni-koncepty#aggregate-root-lifecycle) a kapitola
[Outbox Pattern](/outbox-pattern).

Handler generuje `ProjectId` sám a vrací ho volajícímu. Návratová hodnota z command handleru drží
příkaz na synchronní sběrnici. Jakmile by šel na asynchronní transport, muselo by ID vzniknout
u volajícího a putovat uvnitř příkazu ([CQRS](/cqrs)).

### Command: Přiřazení úkolu (Command Pattern) {#assign-task-command-heading}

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

### Command Handler: Zpracování přiřazení úkolu (Application Service) {#assign-task-handler-heading}

Port `ProjectChecker` je rozhraní v doméně TaskManagement. Implementace žije v infrastruktuře
a překládá dotaz na volání upstream kontextu:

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
        // get() chybějící úkol nevrací jako null, hodí TaskNotFoundException.
        $task = $this->taskRepository->get($taskId);

        $assigneeId = new UserId($command->assigneeId);

        // Ověření přes port – bez přímé závislosti na ProjectManagement
        if (!$this->projectChecker->exists($task->projectId())) {
            throw ProjectNotFoundException::withId($task->projectId()->value);
        }

        if (!$this->projectChecker->isMember($task->projectId(), $assigneeId)) {
            throw AssigneeNotProjectMemberException::forTask($taskId->value, $assigneeId->value);
        }

        // Doménová služba drží pravidlo přiřazení
        $this->taskAssignmentService->assignTask($task, $assigneeId);

        $this->taskRepository->save($task);
        $this->em->flush();

        foreach ($task->releaseEvents() as $event) {
            $this->eventBus->dispatch($event);
        }
    }
}
:::

Handler ověřuje doménové pravidlo: řešitel musí být členem projektu. Otázku, kdo smí úkol přiřadit,
neřeší. Oprávnění patří do autorizační vrstvy nad handlerem, kterou rozebírá kapitola
[Autorizace v DDD](/autorizace-v-ddd).

### Query: Získání projektů uživatele (Query Pattern) {#get-projects-query-heading}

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

### Query Handler: Zpracování získání projektů uživatele (read model) {#get-projects-handler-heading}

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
                0, // počet úkolů naivní verze nezná – Task je samostatný agregát (viz sekci 24.06)
                $project->createdAt
            );
        }

        return $result;
    }
}
:::

### Doménová služba: Přiřazení úkolu {#task-assignment-service-heading}

:::code{language="php" filename="src/TaskManagement/Domain/Service/TaskAssignmentService.php"}
<?php

declare(strict_types=1);

namespace App\TaskManagement\Domain\Service;

use App\TaskManagement\Domain\Model\Task;
use App\UserManagement\Domain\ValueObject\UserId;

class TaskAssignmentService
{
    // Doménová služba pracuje výhradně s objekty vlastního Bounded Contextu.
    // Ověření příslušnosti k projektu zajišťuje handler přes ProjectChecker port.
    public function assignTask(Task $task, UserId $assigneeId): void
    {
        $task->assign($assigneeId);
    }
}
:::

## 24.06 Read modely a projekce {#read-model}

`GetProjectsHandler` z [předchozí sekce](#implementation) načítá projekty přes doménový repozitář.
Hydratuje agregáty, i když potřebuje jen tabulkový výpis. Na malých datech to funguje. Jakmile
data narostou na tisíce projektů a desetitisíce úkolů a výpis se obohatí
o jména členů a počty úkolů, každý dotaz znamená opakované `JOIN`y a hydrataci agregátů
kvůli zobrazení.

V projektu proto postupně vznikl samostatný read model. Princip: doménové události aktualizují
denormalizovanou tabulku, ze které čte *query handler*. Žádný `JOIN` mezi agregáty, žádná
hydratace doménových objektů. Hlubší teoretický základ je v kapitolách
[CQRS](/cqrs) a [Read modely, projekce a výkon](/vykonnostni-aspekty).

### Schéma read modelu {#read-model-schema-heading}

Tabulka `project_list_view` drží tvar potřebný pro výpis projektů uživatele. Není normalizovaná: obsahuje vypočítané hodnoty (`member_count`, `task_count`) a denormalizované pole
`member_ids` jako JSON. Zdrojem pravdy není; lze ji kdykoli znovu sestavit z primárních tabulek.
Dotaz operátorem `@>` i GIN index předpokládají PostgreSQL sloupec typu `jsonb`. `Types::JSON`
vytvoří sloupec `json`, nad kterým `@>` ani GIN index nefungují; od DBAL 4.3 na to existuje typ
`Types::JSONB`. Starší verze (DBAL 3.x až 4.2) mají jen option `['jsonb' => true]`, kterou tatáž
verze 4.3 označila za zastaralou.

Entita read modelu nenese `readOnly: true`. Příznak vypíná sledování změn, takže by z projekce
prošel jen `persist()` a každý `UPDATE` by tiše zmizel; právě to ale projekce dělá nejčastěji.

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

    // PostgreSQL: jsonb, ne json – nad json operátor @> ani GIN index nefungují.
    // Types::JSONB vyžaduje DBAL 4.3+; starší verze: Types::JSON s options ['jsonb' => true].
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

GIN index nad `member_ids` v mapování nenajdete. Atribut `#[ORM\Index]` sice zná parametr `flags`,
ale `PostgreSQLPlatform` ho nepřepisuje a do DDL se nedostane; vznikl by běžný B-tree index, který
dotaz s `@>` stejně nepoužije. Index proto zakládá ruční migrace:

:::code{language="sql" filename="migrations/Version20250424120000.php (výřez)"}
CREATE INDEX idx_members ON project_list_view USING gin (member_ids);
:::

### Projection: aktualizace read modelu z událostí {#read-model-projection-heading}

Projekce naslouchá doménovým událostem ze všech kontextů, které mají vliv na podobu výpisu projektů.
Běží jako asynchronní message handler mimo původní transakci, takže ji nemůže shodit.
Každou událost obsluhuje samostatná metoda s atributem `#[AsMessageHandler(bus: 'event.bus')]`; Messenger
routuje podle type-hintu parametru, obecný type-hint `object` proto použít nelze.

Projekce obsluhuje čtyři události z šesti, které agregáty vydávají. Handler ActivityTrackingu
kapitola nevypisuje, takže `TaskAssigned` a `TaskStatusChanged` v ukázkách konzumenta nemají.
Na asynchronním transportu by proto skončily v retry a pak v dead-letter frontě. Sběrnice
událostí kvůli tomu potřebuje `allow_no_handlers: true`, jak popisuje
[kapitola o CQRS](/cqrs#symfony-messenger).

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
            return; // událost už byla zpracovaná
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
            // Souběh: mezi find() a flush() stihl řádek vložit jiný worker.
            // Výsledek je stejný, jaký jsme chtěli, takže zprávu potvrdíme.
            //
            // Neúspěšný flush ale EntityManager zavřel a clear() ho neotevře.
            // Bez resetu by další handler v témže procesu skončil na
            // EntityManagerClosed. Podrobněji kapitola
            // [DDD v praxi](/ddd-v-praxi-kde-to-boli#a1-transakce).
            $this->registry->resetManager();
        }
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onMemberAdded(MemberAdded $event): void
    {
        $view = $this->em->find(ProjectListView::class, $event->projectId->value);
        if ($view === null) {
            // Doručení mimo pořadí: MemberAdded přišlo dřív než ProjectCreated.
            // Reconciler (viz Idempotence projekce a reconciliation) dohledá chybějící řádek a obnoví ho
            // ze zdrojových agregátů.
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

### Query handler nad read modelem (revize `GetProjectsHandler`) {#read-model-query-heading}

Naivní verze ze [sekce 24.05](#get-projects-handler-heading) hydratovala doménové agregáty
jen kvůli zobrazení. Po zavedení projekce se třída `GetProjectsHandler` přepsala na čistý
DBAL dotaz nad read tabulkou: žádné agregáty ani doménová logika, jen výběr sloupců a mapování
na `ProjectViewModel`. Název třídy i dotaz `GetProjects` zůstaly, změnila se jen implementace;
volající ani Symfony Messenger o změně nevědí.

:::code{language="php" filename="src/ProjectManagement/GetProjects/Query/GetProjectsHandler.php (nad read modelem)"}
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

### Idempotence projekce a reconciliation {#read-model-reconciliation-heading}

Asynchronní doručování přes Messenger nezaručuje pořadí zpráv. Když transport rozdělí
zprávy mezi více workerů, může `MemberAdded` dorazit dřív než `ProjectCreated`
téhož projektu. Projekce proto potřebuje dvě vlastnosti.

**Idempotence.** Opakované zpracování téže události nesmí změnit výsledek. V ukázce výše to
zajišťují tři detaily. `onProjectCreated` nejdřív hledá existující řádek a při druhém doručení
skončí bez zápisu; samotné `find()` ale nestačí, protože mezi ním a `flush()` může řádek
vložit jiný worker, a proto kód odchytává i porušení primárního klíče. `onMemberAdded` nepřidá
uživatele dvakrát díky kontrole `in_array(..., strict: true)`. `onMemberRemoved` přepočítává
`memberCount` z aktuální délky pole, ne inkrementem.

Slabé místo zbývá u `onTaskCreated`. Inkrement `taskCount` při opakovaném doručení přičte
jedničku navíc. Odsunout problém na retry strategii Messengeru (výchozí tři opakování) a odtud
na failure transport není idempotence, jen odklizené selhání. Řešení vede přes identitu
události: každá ponese vlastní `eventId` a projekce si zpracovaná ID zapamatuje. Dnešní
třídy nesou jen `occurredAt`, takže jde o změnu payloadu. `DeduplicateMiddleware` se stampem
`DeduplicateStamp` (Messenger od verze 7.3) tuto změnu nenahradí. Zámek drží jen od odeslání
do zpracování, takže zastaví duplicitní odeslání čekající zprávy, ale opakované doručení
propustí. Plný vzor idempotentního příjmu popisuje kapitola [Outbox Pattern](/outbox-pattern#inbox).

**Reconciler.** Když událost přijde mimo pořadí (handler skončí bez zápisu, protože `$view === null`) nebo se ztratí, projekce zůstane zastaralá. Reconciler je samostatný proces, který
v pravidelném intervalu hledá rozdíly mezi write a read modelem a doplňuje chybějící data.
Ve studii je to Symfony console command spouštěný z cronu jednou za hodinu (frekvence je
kompromis mezi čerstvostí a zatížením DB):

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
    description: 'Dorovná zaostalý read model project_list_view ze zdrojových agregátů.',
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
                // Chybějící view: založit a rovnou naplnit všechna pole.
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

            // Členství je množina: jiné pořadí po doručení mimo pořadí opravu nevyžaduje.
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
        $io->writeln(sprintf('Dorovnáno %d projektů.', $repaired));

        return Command::SUCCESS;
    }
}
:::

Command používá invokable syntaxi, kterou Symfony doporučuje od verze 7.3. Dědění z třídy
`Command` zůstává podporované, jen je vedené jako starší tvar zápisu.

Reconciler projekci nenahrazuje, jen dorovnává, co projekce z technických důvodů
nedoručila. V provozu se vyplatí alert nad počtem dorovnaných záznamů: vysoké číslo signalizuje
systémový problém s transportem, ne drobné přeházení pořadí zpráv.

Co tato podoba nedorovnává: `task_count` (dopočítal by se z `TaskRepository`), `ownerId`
a `createdAt` u již existujícího řádku a sirotčí řádky po smazaných projektech. Neřeší ani objem: `$this->projects->all()` hydratuje všechny agregáty najednou. Na tisících projektů patří do smyčky
dávkování po několika stovkách kusů, `EntityManager::clear()` po každé dávce a přepínače `--limit`
a `--dry-run`.

:::callout{type="note"}
Pokud projekt přejde na Event Sourcing, reconciler se zjednoduší: view znovu sestaví
přehráním událostí z event store. V tomto projektu reconciler čte přímo write model,
protože doménové události nejsou perzistentní (zveřejňují se transientně přes Messenger).
Detaily v kapitole [Event Sourcing](/event-sourcing).
:::

### Důsledky pro konzistenci {#read-model-consistency-heading}

Read model je *eventually consistent*. Mezi commitem zápisu a aktualizací projekce zůstává okno
(typicky milisekundy, při zatížení Messengeru sekundy), ve kterém vrácený seznam neobsahuje nově
vytvořený projekt. Tým ho pokryl dvěma cestami:

- **Optimistická aktualizace UI** – po úspěšné odpovědi na command klient přidá záznam
  do lokálního stavu a teprve po další navigaci načítá aktualizovaný read model. Uživatel okamžitě vidí
  výsledek své akce.
- **Read-your-writes přes write model** – pro kritické dotazy okamžitě po commandu (např.
  stránka *Detail nově vytvořeného projektu*) handler čte přímo z write modelu nebo z cache namapované
  na ID právě dokončené operace. Cena: ztráta výhod read modelu pro tento jeden tok.

:::callout{type="warn"}
Outbox pattern je předpokladem spolehlivé projekce. Bez něj se zápis agregátu a publikace události
mohou rozejít a read model zůstane nesynchronizovaný. Ukázky v této kapitole outbox nemají: události
jdou na transport přímo z handleru, ještě před commitem. Když commit selže, projekce dostane událost
o projektu, který neexistuje. Vzor i jeho implementaci v Symfony rozebírá kapitola [Outbox Pattern](/outbox-pattern).
:::

## 24.07 Výzvy a rozhodnutí {#trade-offs}

Pět rozhodnutí níže ukazuje místa, kde tým váhal mezi dvěma obhajitelnými možnostmi. Místo
„správné“ odpovědi existuje kontext, který volbu určil, a cena, kterou za ni tým platí.
V jiném projektu by stejná otázka mohla dopadnout jinak. Závěrečná podsekce shrnuje,
co by tým dnes udělal jinak.

### 1. Eventual consistency napříč kontexty {#trade-off-consistency-heading}

**Otázka:** má být zápis aktivity v **ActivityTracking** součástí téže transakce
jako vydávající operace (např. zápis projektu), nebo asynchronní reakce na publikovanou událost?

**Volba:** asynchronní zpracování přes Messenger transport. Audit se nesmí stát kritickým bodem
selhání hlavního use casu. Tuto vlastnost ale zajistí až outbox tabulka, kterou ukázky v této
kapitole nemají ([Outbox Pattern](/outbox-pattern)). S ní se zápis projektu dokončí i při
nedostupném transportu a aktivita se zaznamená, jakmile transport zase naběhne. Bez ní dispatch
uvnitř transakce selže a middleware vrátí i zápis projektu.

**Cena:** uživatel s rolí auditor vidí novou aktivitu se zpožděním. U audit logu, kde čtenář
není autorem akce, je zpoždění přijatelné. Pro notifikace v reálném čase by
kompromis nestačil; tam pomůže synchronní integrace nebo websocket push z projekce.

### 2. Sdílené identifikátory jako Shared Kernel {#trade-off-shared-kernel-heading}

**Otázka:** `UserId` se objevuje ve všech kontextech (vlastník projektu, přiřazený
řešitel, autor komentáře). Bude jedna sdílená třída, kterou ostatní kontexty importují, nebo si každý kontext drží
vlastní reprezentaci jako primitivní string?

**Volba:** jedna třída ve vlastnickém kontextu, importovaná ostatními. `UserId` žije
v UserManagement, `ProjectId` v ProjectManagement, `TaskId` v TaskManagement; downstream
kontexty tyto hodnotové objekty používají přímo. Vzor má jméno:
[Shared Kernel](/context-mapping#shared-kernel), malá společně vlastněná část modelu, kterou žádný
z kontextů nemůže změnit sám. Tým i deploy jsou jen jeden a riziko, že se formát UUID mezi kontexty
rozejde, je zanedbatelné. Sdílená třída navíc drží validaci na jednom místě.

**Cena:** závislost na doménové vrstvě cizího kontextu. Když vlastnický kontext rozšíří `UserId` o novou
validaci, dotkne se to všech ostatních. Refaktor takto sdílené třídy je v praxi koordinovaný release.

**Alternativa:** Pokud by se tým štěpil nebo se kontexty oddělovaly do samostatných služeb,
primitivní string by byl bezpečnější (každý kontext si validuje sám) za cenu duplikace. Pro monolit
s jedinou nasazovací pipeline je sdílená třída pragmatičtější.

### 3. Synchronní ověření přes port vs. asynchronní reakce na event {#trade-off-sync-acl-heading}

**Otázka:** při přiřazení úkolu (`AssignTask`) musí **TaskManagement**
ověřit, že přiřazovaný uživatel je členem projektu. Synchronní volání portu `ProjectChecker`, nebo
čistě asynchronní reakce na `TaskAssignmentRequested` a kompenzace, pokud členství neplatí?

**Volba:** synchronní port. Operace musí selhat okamžitě, pokud uživatel není členem projektu.
Uživatel čeká na odpověď příkazu a chce hned vědět, zda přiřazení prošlo, nebo proč ne.

**Cena:** **TaskManagement** má časovou závislost na **ProjectManagement**.
Pokud druhý kontext není dostupný, přiřazení selže. V monolitu je tato závislost neviditelná, ve světě služeb
přidá síťový skok a riziko kaskádových selhání.

**Alternativa pro distribuovaný systém:** **TaskManagement** by si držel lokální
projekci „project members“ aktualizovanou událostmi z **ProjectManagement**. Validace by běžela
nad lokální tabulkou, bez síťového volání. Pro monolit jde o předčasnou optimalizaci, ale jakmile by se kontexty
oddělily, je to první refaktor, který by měl proběhnout. Kdy se takové oddělení vyplatí a co stojí,
rozebírá kapitola [DDD a microservices](/ddd-a-microservices). Pokud by validace selhala až po dokončení přiřazení,
stav vrací kompenzační scénář, vzor popsaný v kapitole
[Ságy a Process Managery](/sagy-a-process-managery).

### 4. Doménová služba vs. logika v handleru {#trade-off-domain-service-heading}

**Otázka:** `TaskAssignmentService::assignTask()` aktuálně volá pouze
`Task::assign()`. Má smysl mít doménovou službu, která jen deleguje?

**Volba:** zachovat ji jako *místo pro rozšíření*. Přiřazení úkolu je doménový koncept, který
v budoucnu zřejmě poroste: notifikace přiřazenému, kontrola pracovní zátěže, validace deadline, integrace
s kalendářem. Existující abstrakce dovolí přidat tato pravidla, aniž by se musel měnit handler, kontroler
nebo samotný agregát.

**Cena:** aktuálně prázdná abstrakce, která může čtenáři kódu připadat nadbytečná. Kapitola Implementace v Symfony
označuje doménovou službu, která jen obalí volání jediného agregátu, za
[anti-vzor](/implementace-v-symfony#anti-payment-service-heading): oslabuje agregát a vede
k anémickému modelu. Zdejší výjimka stojí a padá s tím, jestli pravidla kolem přiřazení opravdu
přibudou. Pokud nepřibudou, platí anti-vzor a služba má zmizet.

**Alternativa:** inline volání v handleru a refaktor ve chvíli, kdy vznikne první důvod pro
doménovou službu, tedy YAGNI v praxi. Obě cesty jsou v DDD obhajitelné a volba mezi nimi je věcí
týmové dohody.

### 5. Velikost agregátu Project {#trade-off-aggregate-size-heading}

**Otázka:** má `Project` obsahovat seznam úkolů (`Task[]`) a být velkým
agregátem, nebo jsou `Project` a `Task` dva samostatné agregáty propojené přes
`ProjectId`?

**Volba:** dva samostatné agregáty. `Task` drží `ProjectId` jako referenci,
ale není uvnitř `Project`.

**Důvody:**

- Souběžné přidávání úkolů různými uživateli se nepotká na jednom agregátu. Ve velkém
  `Project` by se buď srazilo na verzi projektu, pokud ji handler ručně zvedá, nebo by
  invariant nad kolekcí tiše obešlo. Doctrine totiž verzi kořene při změně potomka sám
  nezvedne (viz [Anti-vzory](/anti-vzory#agregat-problemy-heading)).
- Projekt se dá načíst bez úkolů, takže jeho výpis zůstává levný.
- Transakce úkolu mění jen úkol. Velikost projektu na ni nemá vliv.

**Cena:** invariant „úkol patří do existujícího projektu“ se vynucuje na úrovni handleru
(přes `ProjectChecker`), ne v doménovém modelu. Při přímém zápisu do databáze (např. importu dat)
může vzniknout úkol bez projektu. Cizí klíč na `project_id` tomu zabrání na úrovni databáze.

**Alternativa:** Pokud by aplikace vyžadovala invariant „projekt nesmí mít víc než 50 úkolů“,
nabízejí se dvě cesty. Přesunout pravidlo do doménové služby s explicitním kontraktem, nebo
z `Task` udělat komponentu uvnitř `Project` agregátu – hůř škálovatelné, ale konzistentní
s tím invariantem. Pravidla pro velikost agregátu a jeho transakční hranici rozebírá
[Návrh agregátu](/navrh-agregatu#aggregate-size), anti-vzory typu *God Aggregate* pak
[Anti-vzory a typické chyby](/anti-vzory).

### Co by dnes proběhlo jinak {#trade-off-retro-heading}

Tři věci by tým dnes udělal jinak.

`rename()` a `changeDescription()` neemitují událost. Read model se o změně jména nedozví
a zůstane zastaralý až do běhu reconcileru. Oprava je událost `ProjectRenamed`, ne hodinový cron.

Události publikované do ActivityTrackingu nesou interní hodnotové objekty vydávajícího kontextu.
Dokud běží monolit, nikdo to nepocítí. První konzument mimo repozitář ale zmrazí doménový model
v podobě, ve které se zrovna nachází.

`TaskAssignmentService` je pořád prázdná. Rozšíření, kvůli kterému vznikla, za celou dobu nepřišlo,
takže podle [rozhodnutí 4](#trade-off-domain-service-heading) platí anti-vzor a služba má zmizet.

Katalog podobných třecích ploch vede kapitola
[DDD v praxi – kde to bolí](/ddd-v-praxi-kde-to-boli): od Doctrine přes pořadí zpráv
po drift Ubiquitous Language.

## 24.08 Ponaučení {#lessons}

Z návrhu popsaného výše plyne deset bodů, které platí i mimo tuto studii.

1. **Strategický design rozhoduje o výsledku** – Identifikace pěti Bounded Contexts a jejich vztahů na začátku projektu odhalila, že slovo „uživatel“ znamená v každém kontextu něco jiného. Bez Context Mapy by se tato sémantická rozdílnost objevila až ve sporech nad pull requesty.
2. **Ubiquitous Language zpřesní model** – Společný jazyk s doménovými experty odstranil nejednoznačnosti v požadavcích a zrcadlil se přímo v názvech tříd a metod. Tester, vývojář i produktový manažer mluví o `TaskAssigned`, ne každý o něčem jiném.
3. **Agregáty a hranice transakcí** – Malé, jasně vymezené agregáty udržely data konzistentní: každý si hlídal vlastní invarianty a měnil se v jedné transakci.
4. **Doménové události pro integraci** – Kde reakce snese zpoždění, odvázaly doménové události Bounded Contexts od synchronních volání. Po vytvoření úkolu publikoval agregát událost `TaskCreated`; ActivityTracking i ProjectListProjection na ni reagovaly samostatně, aniž by o sobě věděly. Ověření členství při přiřazení úkolu zůstalo synchronní, protože musí selhat hned ([rozhodnutí 3](#trade-off-sync-acl-heading)).
5. **CQRS pro oddělení zodpovědností** – Příkazy mění stav, dotazy čtou bez vedlejších efektů. Každá strana má vlastní handler, vlastní model a vlastní testy. Roli message busu obstaral Symfony Messenger.
6. **Vertikální slice architektura pro modularitu** – Členění kódu podle funkcí místo technických vrstev znamenalo, že změna v jedné feature se zpravidla nedotýká ostatních. Každá feature nese vlastní command, handler, kontroler i view model. Nová feature obvykle vznikne přidáním adresáře, ne úpravou existujících tříd.
7. **Testování doménového modelu** – Doménové objekty bez závislostí na frameworku lze testovat čistým PHPUnit bez spouštění kernelu.
   Unit testy ověřovaly chování agregátů a doménových služeb, integrační testy spolupráci mezi částmi systému.
   Podrobná strategie pro DDD projekty je v kapitole
   [Testování DDD](/testovani-ddd).
8. **Read modely jako samostatný artefakt** – Oddělení write a read strany přes projekce ukázalo svou hodnotu, jakmile dataset překročil několik tisíc projektů. Hydratace agregátů pro účely výpisu je drahá; denormalizovaný read model ji z výpisu odstranil úplně a místo několika `JOIN`ů a stovek objektů zbyl jeden dotaz nad jednou tabulkou. Cenou byla eventual consistency, kterou tým ošetřil optimistickou aktualizací UI v kombinaci s read-your-writes pro kritické scénáře.
9. **Doménová analýza předchází kódu** – Tři kroky Event Stormingu (sběr událostí, seskupení do subdomén, definice hranic) zafungovaly jako filtr proti předčasné technické dekompozici. Bez tohoto kroku by hranice kontextů kopírovaly databázové tabulky nebo obrazovkový tok, ne sémantické bloky domény. Dva dny u tabule jsou zlomek ceny, kterou má pozdější posun špatně vedené hranice.
10. **Kompromisy zapisovat** – Ne každé rozhodnutí má jednu správnou odpověď. Sdílené třídy identifikátorů mezi kontexty, eventual consistency u auditu, synchronní ověření přes port – každá z těchto voleb má cenu, kterou tým přijal s vědomím alternativy. Záznam těchto rozhodnutí v dokumentaci (ADR) zachoval kontext pro pozdější refaktor; bez něj by se diskuse za půl roku opakovala.

## 24.09 Další četba {#further-reading}

- Eric Evans, *Domain-Driven Design* (Addison-Wesley, 2003) – jediná průběžná doména lodní přepravy, která provází celou knihu; open-source implementace [citerus/dddsample-core](https://github.com/citerus/dddsample-core).
- Vaughn Vernon, *Implementing Domain-Driven Design* (Addison-Wesley, 2013) a ukázky [VaughnVernon/IDDD_Samples](https://github.com/VaughnVernon/IDDD_Samples). Kontext `iddd_agilepm` řeší prakticky totožnou doménu jako tato studie, identitu ale drží jako samostatný kontext, se kterým ostatní pracují přes překlad.
- Vlad Khononov, *Learning Domain-Driven Design* (O'Reilly, 2021) – help-desk SaaS jako průběžný příklad, včetně klasifikace subdomén.
- DDD Crew, [*DDD Starter Modelling Process*](https://github.com/ddd-crew/ddd-starter-modelling-process) – osm kroků od pochopení byznysu ke kódu. Tato kapitola prochází kroky Discover, Decompose, Strategize, Connect, Define a Code; Understand a Organise nechává stranou.
- [CodelyTV/php-ddd-example](https://github.com/CodelyTV/php-ddd-example) – spustitelná PHP reference se strukturou `src/<BoundedContext>/<Modul>/{Application,Domain,Infrastructure}` a vlastní bázovou třídou agregátu.
- Mathias Verraes, [*Patterns for Decoupling in Distributed Systems: Explicit Public Events*](https://verraes.net/2019/05/patterns-for-decoupling-distsys-explicit-public-events/) – proč je veřejná jen malá, vědomě označená podmnožina událostí.

:::faq{}
- question: Jakou doménu případová studie popisuje?
  answer: 'Systém pro správu projektů a úkolů: uživatelé vytvářejí projekty, přidávají úkoly, přiřazují je členům týmu, mění jejich stav a komentují je. Scénář je ilustrativní: tým, čísla i rozhodnutí jsou smyšlené a slouží jako souvislá ukázka návrhu. Doména je dostatečně bohatá, aby obsáhla strategické (Context Map) i taktické (agregát, doménová služba) vzory DDD, a přitom uchopitelná v rozsahu jedné kapitoly. Konkrétní požadavky v <a href="#requirements">sekci Požadavky</a>.'
- question: Proč je systém rozdělen do pěti Bounded Contexts místo jednoho modelu?
  answer: 'Každý kontext má jinou sémantiku: UserManagement řeší identitu, ProjectManagement životní cyklus projektu, TaskManagement stavové přechody úkolů, CommentManagement komunikaci a ActivityTracking audit. Rozdělení odráží reálné doménové hranice a umožňuje vyvíjet každý kontext samostatně, s vlastním jazykem a vlastními invarianty. Sdílení jediného modelu by vedlo k přerostlému agregátu (God Aggregate) a ke kompromisům mezi sémanticky odlišnými oblastmi. Rozbor v <a href="#architecture">sekci Architektura</a>.'
- question: Jak spolu Bounded Contexty komunikují?
  answer: 'Primárním prostředkem integrace jsou doménové události: po dokončení operace agregát publikuje událost (např. <code>TaskCreated</code>), na kterou reagují jiné kontexty asynchronně přes Messenger. Synchronní dotazy mezi kontexty se řeší přes porty: rozhraní leží v doméně volajícího kontextu, adaptér do druhého kontextu v jeho infrastruktuře. Doména volajícího kontextu tak na detailech druhého nezávisí. Konkrétní ukázka v <a href="#implementation">sekci Implementace</a>.'
- question: Jaký přínos měla vertikální slice architektura?
  answer: 'Každá feature (CreateProject, AssignTask, AddComment) vznikla jako samostatný balíček s vlastním commandem, handlerem, kontrolerem a view modelem. Změna ve feature nezasahuje do ostatních slices. Šíření změn napříč vrstvami, typické pro horizontální členění, se v takovém uspořádání téměř nevyskytuje. Detailní srovnání v kapitole <a href="/architektonicke-styly#vertical-slice">Architektonické styly</a>.'
- question: Proč má smysl oddělit read model od doménového modelu?
  answer: 'Doménový model existuje pro vynucování invariantů a reprezentaci doménových pravidel; výpis projektů žádné invarianty nepotřebuje. Hydratace agregátu jen kvůli zobrazení názvu a počtu členů je drahá. Při růstu datasetu rozhoduje, jestli výpis znamená jeden dotaz nad jednou tabulkou, nebo několik <code>JOIN</code>ů a stovky sestavených objektů. Denormalizovaný read model aktualizovaný přes projekce umožní oddělit tempo zápisu a čtení a optimalizovat každou stranu zvlášť. Cenou je eventual consistency. Konkrétní implementace v <a href="#read-model">sekci Read modely a projekce</a>.'
- question: Jaká jsou tři nejdůležitější ponaučení z projektu?
  answer: 'Zaprvé, Context Map nakreslená před kódem oddělí významy, které jedno slovo nese v různých částech systému; bez ní se rozdíl objeví až ve sporech nad pull requesty. Zadruhé, Ubiquitous Language budovaný s doménovými experty drží stejné pojmy v kódu, v ticketu i v rozhovoru. Zatřetí, malé agregáty s jasnou transakční hranicí udrží model konzistentní bez distribuovaných transakcí. Úplný seznam včetně ponaučení o read modelech a vědomých kompromisech v <a href="#lessons">sekci Ponaučení</a>.'
- question: Co bylo nejtěžším rozhodnutím projektu?
  answer: 'Volba mezi synchronním ověřením členství v projektu (přes port <code>ProjectChecker</code>) a asynchronní reakcí přes lokální projekci. Synchronní cesta v monolitu znamená méně pohyblivých částí, ale vytváří časovou závislost mezi kontexty. Studie volí synchronní variantu jako pragmatický kompromis pro fázi monolitu, s vědomím, že při štěpení do služeb přijde refaktor na lokální projekci. Plný kontext rozhodnutí včetně dalších čtyř kompromisů v <a href="#trade-offs">sekci Výzvy a rozhodnutí</a>.'
:::
