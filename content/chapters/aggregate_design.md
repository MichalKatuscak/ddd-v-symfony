---
route: aggregate_design
path: /navrh-agregatu
title: Návrh agregátu
page_title: "Návrh agregátu v DDD: hranice a transakce | DDD Symfony"
meta_description: "Kde vést hranici agregátu, aby projekt obstál v provozu. Pravidla z Vernonovy Effective Aggregate Design, mapování v Doctrine ORM a problém hot aggregates."
meta_keywords: "aggregate design, návrh agregátu, hranice agregátu, transakční konzistence, eventual consistency, optimistický zámek, invarianty, Vaughn Vernon, Doctrine, Symfony 8, hot aggregate, large collection, snapshot, Domain-Driven Design"
og_type: article
published: "2026-04-30"
modified: "2026-11-22"
breadcrumb_name: Návrh agregátu
schema_type: TechArticle
schema_headline: "Návrh agregátu v DDD: hranice, invarianty, transakce"
chapter_number: "07"
category: Taktika
deck: "Hranice agregátu určuje, co se mění v jedné transakci, co se zamyká a jestli systém vydrží souběžný provoz. Kapitola vychází z Vernonovy trilogie <em>Effective Aggregate Design</em>, ukazuje mapování v Doctrine ORM a řeší těžší případy: velké kolekce, hot agregáty, snapshoty v Event Sourcingu, partitioning a odkazy mezi agregáty."
reading_time: 38
difficulty: 4
github_examples: Chapter02_AggregateDesign
---

Agregát je nejnáročnější taktický vzor v DDD, protože jeho hranice je kompromis mezi
konzistencí, výkonem a škálovatelností. Eric Evans ho popsal v šesté kapitole své knihy z roku
2003 [[1]](https://www.dddcommunity.org/book/evans_2003/).
Vaughn Vernon mu věnoval třídílnou esej (2011) [[2]](https://www.dddcommunity.org/library/vernon_2011/)
a celou desátou kapitolu *Implementing Domain-Driven Design* (2013)
[[3]](https://www.informit.com/store/implementing-domain-driven-design-9780321834577).
Vlad Khononov v knize *Learning Domain-Driven Design* (2021) shrnuje praktická vodítka
z dalšího desetiletí provozu [[4]](https://www.oreilly.com/library/view/learning-domain-driven-design/9781098100124/).
Kapitola navazuje na [Základní koncepty](/zakladni-koncepty) a připravuje půdu pro
[CQRS](/cqrs), [Event Sourcing](/event-sourcing)
a [Ságy](/sagy-a-process-managery).

## 07.01 Proč existují agregáty {#why-aggregates}

Agregát je skupina doménových objektů, která je pro vnější svět nedělitelnou jednotkou
konzistence. Eric Evans ho zavedl jako odpověď na dvě otázky, které objektově orientovaný
model neřeší sám od sebe. První: *kdo je zodpovědný za vymáhání invariantů*.
Druhá: *co se uloží v jedné transakci*. Vstupním bodem do agregátu je **kořen agregátu**
(Aggregate Root); ostatní objekty uvnitř hranice nesmí být pro zbytek aplikace přímo dostupné.

Bez explicitní hranice se doménový model kazí dvěma směry. Buď objektový graf přeroste
do jediného transakčního kontextu přes celou doménu (typicky přes obousměrné OneToMany
relace v Doctrine) a přinese zámky i deadlocky. Nebo se model rozpadne na anemicky
tenké objekty, u nichž nikdo nevymáhá invarianty, a logika skončí ve službách. Agregát
mezi oběma extrémy volí kompromis: malá konzistentní jednotka plus jasné pravidlo, jak se mění.

Hranice ale neurčuje jen transakci. Evans ji v *DDD Reference* (2015)
[[8]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf)
spojuje i s rozmístěním: agregát má zůstat pohromadě na jednom serveru, zatímco různé
agregáty smí být rozprostřené mezi uzly. Hranice agregátu tak předurčuje i pozdější
hranici shardu nebo služby.

:::callout{type="note"}
Agregát definuje hranici jedné transakce. Co je uvnitř, mění se společně a okamžitě
konzistentně. Co je vně, mění se eventuálně konzistentně přes doménové události.
Hranicí se tedy rozhoduje i o výkonu, dostupnosti a uživatelské zkušenosti. Pat Helland v eseji *Life Beyond Distributed Transactions* (2007)
[[5]](https://queue.acm.org/detail.cfm?id=3025012)
ukázal, že tento kompromis je v distribuovaných systémech nevyhnutelný. DDD mu jen dává
doménovou interpretaci.
:::

:::diagram{fig="07.1-A" title="Hranice agregátu Order vs. Customer" src="images/diagrams/21_aggregate_design/aggregate_boundary.svg"}
:::

## 07.02 Čtyři vodítka podle Vaughna Vernona {#vernon-rules}

Vaughn Vernon shrnul nejčastější pasti návrhu agregátu do série tří esejů
*Effective Aggregate Design* z roku 2011 [[2]](https://www.dddcommunity.org/library/vernon_2011/).
Doporučení vycházejí z reálných projektů, kde příliš velké agregáty brzdily výkon
a příliš malé porušovaly invarianty. Vernon jim v textu říká pravidla, zároveň je ale
označuje za *rules of thumb*, tedy vodítka. Rozdíl má váhu: ve druhém dílu vyjmenovává situace,
kdy se vědomě poruší. Ve třetím dílu je shrnuje do čtyř bodů:

1. **Modelujte skutečné invarianty uvnitř konzistenční hranice.** Pokud pravidlo
   musí platit v každý okamžik (například „součet položek faktury se rovná celkové ceně“),
   patří dovnitř jednoho agregátu. Pokud pravidlo smí být porušené po několik sekund
   (například „uživateli s podpisem smlouvy se odešle vítací e-mail“), eventual consistency stačí.
2. **Navrhujte malé agregáty.** Výchozí volba je agregát s jediným kořenovým
   objektem a několika hodnotovými objekty. Větší agregát potřebuje konkrétní obhajobu
   invariantem, ne pohodlí ORM nebo mentální setrvačnost vrstveného CRUD. Vernon to
   už v prvním dílu podkládá zkušeností Niclase Hedhmana z projektu pro finanční
   deriváty: zhruba 70 % agregátů tvořil samotný kořen s několika hodnotovými objekty,
   zbývajících 30 % mělo dvě až tři entity celkem. Za univerzální poměr to Vernon výslovně nepovažuje.
3. **Reference mezi agregáty pouze přes identitu.** Místo objektové reference
   se drží `OrderId`, `CustomerId`. Doctrine asociace mezi agregáty
   je signál, že někde chybí hranice nebo že eventual consistency čeká na zavedení.
4. **Eventual consistency mimo hranici – po otázce, čí je to práce.** Změna ve více
   agregátech se řeší doménovou událostí a samostatnou transakcí. „Když se X stane v agregátu A,
   sága upraví agregát B.“ Otázku „čí je to práce“ Vernon rozebírá už ve druhém dílu,
   do formulace pravidla ji připsal až ve třetím. Podrobněji ji probírá sekce
   [Invarianty](#invariants).

Pátou zásadu formuluje Vernon už v prvním dílu přímo, jen ji nečísluje: dobře navržený
Bounded Context mění v jedné transakci vždy jen jednu instanci agregátu. Khononov
v *Learning DDD* (2021) z ní dělá samostatné pravidlo – **jedna databázová transakce
mění právě jeden agregát** – a potřebu commitnout změny ve více agregátech čte jako
signál špatně vedené hranice. Objeví-li se v jednom command handleru dvě volání `save()`
na různé repozitáře, prověřte hranici. Buď mají
vzniknout dva commandy, nebo jde o ságu – vícekrokový proces s vlastní transakcí pro
každý krok.

## 07.03 Invarianty jako východisko návrhu {#invariants}

Hranici agregátu nelze odvodit z databázového schématu, ER diagramu ani z existujícího kódu.
Vychází se z invariantů, tedy z pravidel, jejichž porušení by model uvedlo do
nekonzistentního stavu. Pojetí invariantu jako predikátu pochází z Design by
Contract: Bertrand Meyer ho v *Object-Oriented Software Construction* (1997)
[[9]](https://www.informit.com/store/object-oriented-software-construction-9780136291558)
definuje jako podmínku, která platí před každou veřejnou operací objektu i po ní.
Vernon ho čte úžeji, doménově: invariant je byznys pravidlo, které platí pořád, a u
agregátu jde o konzistenci transakční. Typické zdroje:

- **Sumační pravidla.** Součet položek odpovídá celkové ceně. Počet
  rezervovaných míst nepřekračuje kapacitu. Bilance debetů a kreditů je nulová.
- **Stavové přechody.** Fakturu ve stavu `PAID` nelze vrátit
  do stavu `DRAFT`. Objednávku po `SHIPPED` nelze stornovat
  bez kompenzační operace.
- **Existenční pravidla.** Faktura musí mít alespoň jednu položku. Tým
  musí mít alespoň jednoho administrátora.
- **Kvantitativní limity.** Maximální počet účastníků v týmu. Limit slevy
  v procentech z ceny objednávky. Maximální výše úvěru pro daný kreditní rating.
- **Vzájemné závislosti polí.** Pokud je `type = SUBSCRIPTION`,
  `renewalDate` nesmí být null. Pokud je `shippingMethod = PICKUP`,
  `address` může být null.

Pro každý invariant rozhoduje jedna otázka: *musí být porušení nemožné v každý okamžik,
nebo se stačí dorovnat se zpožděním?* První kategorie definuje hranici
agregátu. Druhá patří mimo ni a řeší ji sága nebo Process Manager (kapitola
[Ságy a Process Managery](/sagy-a-process-managery)).

Dokud se otázka klade technicky, odpověď se hledá špatně. Vernon proto přebírá od Evanse
vodítko, které míří na uživatele: *čí je to práce udržet ta data konzistentní?*
Pokud ji má odvést uživatel, který use case spouští, patří pravidlo do jedné transakce
a tedy do jednoho agregátu. Pokud ji má odvést jiný uživatel nebo systém sám, stačí
eventual consistency. Otázka odhalí skutečné invarianty domény a oddělí je od pravidel,
která jako invarianty vypadají jen kvůli tvaru databázového schématu. Projde jí každé
pravidlo ze seznamu výše dřív, než vznikne první náčrt hranic.

:::callout{type="pattern"}
**Postup objevení invariantů**

1. Z [Event Stormingu](/event-storming) vyberte všechny
   Hot Spot sticky (růžové, natočené) a policy sticky (lila).
2. Pro každé pravidlo zformulujte větu „v každý okamžik musí platit, že …“.
   Pokud věta nedává smysl bez slova „eventuálně“, je to kandidát na ságu.
3. Nakreslete předběžný graf entit. Spojte invarianty s entitami, kterých se týkají.
4. Hranicí agregátu obkreslete shluky entit, které sdílejí jeden invariant.
   Shluky bez sdíleného invariantu jsou samostatné agregáty.
5. Otestujte hranici otázkou „kolik řádků se načte při nejhorším scénáři?“.
   Odhad spočítejte metodou z kroku 4 v sekci [Postup návrhu](#workflow);
   kolekce, jejíž růst nic neomezuje, je signál příliš velkého agregátu.
:::

## 07.04 Velikost agregátu a její dopady {#aggregate-size}

Velký agregát vypadá bezpečně: „raději víc v jedné transakci než riziko nekonzistence“.
V praxi platí opak, a to ze tří důvodů:

- **Souběh.** Optimistický zámek hlídá verzi kořene. Doctrine ji při změně potomka
  sám nezvedne (viz [Co Doctrine nevymůže](#doctrine-limits)), a proto se doménová metoda
  musí při každé změně potomka dotknout i pole na kořeni. S takto vedenou verzí znamená větší
  agregát víc konfliktů. Pokud `Project` drží všechny `Task`y, dvě paralelní úpravy
  nesouvisejících úkolů zvednou tutéž verzi a jedna skončí `OptimisticLockException`.
  Bez vědomého zvedání verze konflikt nevznikne vůbec – invariant se pak poruší tiše
  (viz [Anti-vzory](/anti-vzory#agregat-problemy-heading)). V e-shopovém kontextu má
  jeden zákazník typicky jednu objednávku v rozpracovaném stavu, takže `Order` jako agregát
  s desítkami `OrderItem` je v pořádku. Naproti tomu `Project` s tisícem `Task` dává
  každému členovi týmu šanci na konflikt s každým jiným.
- **Paměť a IO.** Při načtení agregátu se hydratuje celá hranice.
  `Project` s tisícem úkolů znamená tisíc řádků v každé operaci, i když
  se mění jediný úkol. V Doctrine to navíc zhoršují asociace s lazy loadingem, které
  generují N+1 dotazů.
- **Kompozitní invarianty.** Velký agregát obsahuje pravidla, která spolu věcně
  nesouvisejí. Každá změna musí projít validací všech naráz a režie roste
  s počtem chráněných invariantů.

Praktická heuristika: bez konkrétního invariantu, který by si *vynutil* vzájemnou
přítomnost dvou entit v jedné transakci, jde o dva agregáty. „Pohodlí“ Doctrine asociace
není doménový důvod.

:::callout{type="anti"}
**Anti-vzor: God Aggregate**

**God Aggregate** je agregát, do kterého se postupně přidaly všechny
entity, jež s kořenem *nějak* souvisejí. Příznak: kořen má 10+ asociací, načtení
jednoho agregátu generuje desítky JOIN, jakákoli operace způsobuje velký commit.

Náprava: pro každý sloupec v entitě uvnitř agregátu odpovězte „mění se jeho hodnota
pouze ve stejné transakci jako kořen, nebo i samostatně?“. Sloupce s nezávislým životním
cyklem patří do separátního agregátu a referencují se přes ID.
:::

## 07.05 Transakční konzistence: jeden agregát na transakci {#transactional-consistency}

Vodítko „jeden agregát na transakci“ patří k nejpřísnějším v DDD a v Symfony projektech
se často porušuje. Stojí na těchto důvodech:

- Transakční hranice je kontrakt. Pokud spolu dva agregáty mění stav v jedné transakci,
  prakticky se z nich stává jeden agregát, jen rozdělený do dvou tříd.
- Atomická úprava více agregátů ztěžuje pozdější rozdělení do microservices nebo
  do jiného Bounded Contextu. Hranice agregátu je hranice škálování.
- Optimistický zámek (`#[ORM\Version]` v Doctrine) hlídá jednu instanci agregátu, a to
  jen v rozsahu změn, které se dotknou pole na kořeni (viz sekce
  [Mapování v Doctrine](#symfony-doctrine)). Snaha pokrýt jím dva agregáty najednou končí
  u pesimistického zámku, který snižuje propustnost a zvyšuje riziko deadlocku.
- Helland v *Life Beyond Distributed Transactions*
  [[5]](https://queue.acm.org/detail.cfm?id=3025012)
  ukazuje, že distributed transactions (XA, two-phase commit) v praxi nefungují udržitelně.
  Jeho *entity* je kolekce dat, kterou lze atomicky změnit uvnitř, ale nikdy ne napříč
  hranicemi. Tutéž hranici popsal čtyři roky před Vernonovou esejí, a to nezávisle na DDD.

V Symfony 8 to znamená: `EntityManager::flush()` uvnitř command handleru by měl
ukládat změny *jednoho* agregátu. Změna v dalším agregátu patří do separátního
handleru, spuštěného přes Messenger po publikaci doménové události.

:::code{language="php" filename="src/Banking/Application/TransferMoneyHandler.php (ANTI-VZOR)" highlights="20,21,22,24,25"}
<?php

declare(strict_types=1);

namespace App\Banking\Application;

use App\Banking\Domain\Account\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;

// ANTI-VZOR: transakce přes dva agregáty
final class TransferMoneyHandler
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly EntityManagerInterface $em,
    ) {}

    public function __invoke(TransferMoney $cmd): void
    {
        $this->em->wrapInTransaction(function () use ($cmd): void {
            $source = $this->accounts->get($cmd->sourceId);
            $target = $this->accounts->get($cmd->targetId);

            $source->withdraw($cmd->amount);  // změna agregátu A
            $target->deposit($cmd->amount);   // změna agregátu B

            // wrapInTransaction() provede flush a commitne obojí atomicky.
            // Vypadá to bezpečně, ale ve skutečnosti:
            //   1) zámek napříč dvěma agregáty brzdí škálování,
            //   2) deadlock při souběžných transferech (A→B vs. B→A),
            //   3) tuto třídu nelze rozdělit na microservices,
            //   4) chybí auditní stopa o pokusu o převod (selhání = nic se nestalo).
        });
    }
}
:::

:::code{language="php" filename="src/Banking/Application/InitiateTransferHandler.php" highlights="21,22,23,24,26"}
<?php

declare(strict_types=1);

namespace App\Banking\Application;

use App\Banking\Domain\Account\AccountRepository;
use App\Banking\Domain\Transfer\TransferId;

// SPRÁVNĚ: jeden agregát na transakci, sága přes doménovou událost
final class InitiateTransferHandler
{
    public function __construct(
        private readonly AccountRepository $accounts,
    ) {}

    public function __invoke(InitiateTransfer $cmd): void
    {
        $source = $this->accounts->get($cmd->sourceId);

        // withdraw() nahraje událost MoneyWithdrawn(transferId, sourceId, targetId, amount).
        // Druhý handler (TransferSaga) reaguje a v separátní transakci provede deposit
        // na cílovém účtu, případně kompenzaci (refund) při selhání.
        $source->withdraw($cmd->amount, $cmd->targetId, $cmd->transferId);

        $this->accounts->save($source);
        // Optimistický zámek na $source brání souběžným withdraw.
        // Pokud by paralelně přišel jiný InitiateTransfer, druhý dostane
        // OptimisticLockException a celá operace se může zopakovat.
    }
}
:::

:::diagram{fig="07.5-A" title="Tok transakce: jeden agregát na transakci + sága" src="images/diagrams/21_aggregate_design/transaction_flow.svg"}
:::

### Kdy se vodítko poruší {#breaking-the-rule}

Vernon k vodítkům připojil sekci *Reasons To Break the Rules* se čtyřmi situacemi,
ve kterých zkušený tým vodítko vědomě poruší – vždy s vědomím, co za to platí. První tři
se týkají commitu více agregátů najednou, čtvrtá reference přes identitu.

1. **Pohodlí uživatelského rozhraní.** Formulář zakládá dávku instancí naráz.
   Pokud je vytvoření dávky sémanticky totéž jako opakované vytvoření po jedné,
   je porušení bez následků.
2. **Chybějící technický mechanismus.** Projekt nemá messaging, plánovač ani vlákna,
   takže eventual consistency nemá čím doručit.
3. **Vynucené globální transakce.** Podnikové prostředí předepíše 2PC a rozhodnutí
   leží mimo tým.
4. **Výkon dotazů.** Občas se vyplatí držet přímou referenci na jiný agregát, protože
   dohledání přes repozitář by dotaz zdražilo.

Vernon k tomu zavádí pojem **user-aggregate affinity**: rozhoduje, kolik uživatelů sahá
na tutéž množinu instancí ve stejný okamžik. Pracuje-li na nich jediný uživatel, riziko
konfliktu je nízké a porušení levné. Sdílí-li je celý tým, roste cena každého takového
ústupku.

Khononovova diagnostika z [07.02](#vernon-rules) přitom platí dál: hranice se prověřuje
dřív, než padne rozhodnutí, že jde opravdu o jednu z výjimek. Vernon druhý díl série
uzavírá poznámkou, že se pro porušení vodítek nehledají výmluvy.

## 07.06 Eventual consistency mezi agregáty {#eventual-consistency}

Eventual consistency vyvolává obavy v týmech, které přicházejí z monolitické CRUD aplikace.
Transakci přes více agregátů nahrazují čtyři kroky:

1. Kořen agregátu A vykoná operaci a publikuje doménovou událost (např. `OrderPlaced`).
2. Outbox Pattern (kapitola [Outbox](/outbox-pattern)) zajistí, že
   se událost spolehlivě dostane do message brokera, i když selže jiná komponenta.
3. Handler nebo sága přijme událost a v *separátní* transakci modifikuje agregát B.
4. Když krok 3 selže, sága provede kompenzaci nebo retry; doména s chvilkovou
   nekonzistencí počítá.

Rozhoduje, *jak dlouho smí nekonzistence trvat*. Odpověď nepatří vývojáři,
ale doménovému expertovi, a bývá velkorysejší, než se čeká. Vernon k tomu píše, že experti
běžně připustí štědrý počet sekund, minut, hodin, někdy i dnů. Vystavení faktury po dokončení
objednávky snese minuty; propagace změny adresy do druhotných kontextů také. Teprve procesy,
u kterých expert žádné zpoždění nepřipustí, jsou kandidáty na *jeden* agregát, ne na ságu.

:::callout{type="warn"}
**Pozor na uživatelskou zkušenost**

Eventual consistency má v back-endu jasná řešení (outbox, sága), v UI ale vyžaduje
pozornost. Uživatel, který odešle objednávku, čeká stránku „Objednávka přijata“. Ta se
nesmí vykreslit z read modelu, do kterého objednávka ještě nedorazila.

Tři osvědčené přístupy:

- **Wait-and-poll:** command vrátí ID, UI dotazuje read model
  s krátkým retry (max. 2–3 s), případně fallback na „zpracovává se“.
- **Optimistic update:** UI okamžitě zobrazí očekávaný stav s indikátorem
  „pending“. Po potvrzení (event z back-endu přes WebSocket) se indikátor odstraní.
- **Read your writes:** command vrátí výsledný read model přímo
  v odpovědi (synchronně dohledá projekci během request lifecyclu). Funguje
  pro málo distribuované systémy, kde projekce běží vedle write modelu.
:::

Typickým příkladem je e-commerce checkout. Místo „v jedné transakci uložit objednávku,
srazit zásoby a poslat e-mail“ se proces rozdělí na tři kroky. Handler uloží
objednávku a publikuje `OrderPlaced`, kterou nahrál agregát `Order`. Sága `InventoryReservationSaga` ve své
transakci sníží zásoby v agregátu `InventoryItem`. Potvrzovací e-mail pak odešle
`OrderConfirmationEmailSaga`, opět v samostatné transakci. Pokud rezervace zásob selže
(zboží mezitím vyprodáno), událost `OrderCancelledDueToOutOfStock` spustí kompenzaci
a objednávka se stornuje.

## 07.07 Reference přes identitu, ne přes objekty {#references-by-id}

Podle třetího Vernonova vodítka se mezi agregáty odkazuje přes identifikátor (Value Object
typu `OrderId`, `CustomerId`), ne přes objektovou referenci. Důvody:

- Objektová reference svádí k řetězené úpravě „`$order->getCustomer()->changeAddress(...)`“.
  V jediné transakci se tak mění dva agregáty a programátor o tom často ani neví.
- Lazy loading u Doctrine sice teoreticky odděluje načtení, prakticky ale skrývá, že se
  druhý agregát načítá do paměti. Vzniká skrytá vazba: co se přes proxy změní, uloží
  nejbližší `flush()` spolu s vlastním agregátem.
- Identifikátorová reference funguje stejně na monolitu, modulárním monolitu i na microservices.
  Migrace mezi těmito tvary nasazení nevyžaduje refaktoring doménového modelu, jen výměnu
  `CustomerRepository::get()` za HTTP volání.
- Identifikátor je serializovatelný. Doménová událost, která ho nese, se přenáší přes message
  broker beze ztráty informace.

Výjimku připouští i sám Vernon. Ve druhém dílu série řadí přímou referenci na cizí
agregát mezi důvody k porušení vodítek, pokud zlevní dotazy. Ve třetím dílu pak tým
zvažuje objemný text příběhu vyčlenit do samostatného agregátu a odkázat na něj přímou,
líně načítanou referencí, aby se nenačítal při každé práci s položkou backlogu. Hranici mezi výjimkou a chybou drží jediná podmínka:
taková reference slouží ke čtení. Jakmile se přes ni volá doménová metoda cizího agregátu,
transakce se rozlezla přes hranici a výhoda je pryč. Evans ve stejném duchu připouští
předání reference na vnitřní člen agregátu ven, ale jen přechodně, pro jedinou operaci;
volající si ji nesmí ponechat.

:::code{language="php" filename="src/Ordering/Domain/ValueObject/OrderId.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

final readonly class OrderId
{
    public function __construct(
        public string $value,
    ) {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('OrderId must be a valid UUID');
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

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php" highlights="30,32,33,37,48,50,58,59,60,61,62,63,64,69"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\Event\OrderPlaced;
use App\Ordering\Domain\Event\OrderShipped;
use App\Ordering\Domain\Event\OrderCancelled;
use App\Ordering\Domain\Event\OrderConfirmed;
use App\Ordering\Domain\Event\OrderItemAdded;
use App\Ordering\Domain\Event\OrderPaid;
// Výjimky vypisují pozdější kapitoly: první dvě Implementace v Symfony 8
// (10.12), OrderLockedBySagaException kapitola o ságách (14.06).
use App\Ordering\Domain\Exception\EmptyOrderException;
use App\Ordering\Domain\Exception\OrderLockedBySagaException;
use App\Ordering\Domain\Exception\InvalidOrderStateTransitionException;
use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\Ordering\Domain\ValueObject\ProductId;
// ShipmentId patří cizímu kontextu – přes hranici jde jen identita,
// stejný tvar jako OrderId (final readonly class s validovaným UUID).
use App\Shipping\Domain\ValueObject\ShipmentId;
use App\SharedKernel\Domain\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use App\SharedKernel\Domain\Money;

final class Order extends AggregateRoot
{
    /** @var Collection<int, OrderItem> */
    private Collection $items;

    // Asymetrická viditelnost: přečte kdokoli, zapíše jen kód uvnitř třídy.
    // Getter tím odpadá a stavové přechody zůstávají jediným místem zápisu.
    public private(set) OrderStatus $status;

    // Čas potvrzení drží agregát, protože na něm stojí doménové pravidlo:
    // storno lhůta v kapitole o autorizaci. Údaj čitelný jen z události
    // by k tomu agregát nutil sahat do vlastní historie.
    public private(set) ?\DateTimeImmutable $placedAt = null;

    // Semantic lock: dokud nad objednávkou běží proces, nesmí do ní sáhnout
    // uživatel. Podrobněji v kapitole o ságách, sekce Izolace ság.
    private bool $sagaInProgress = false;

    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId, // POZOR: ID, ne objekt Customer
    ) {
        $this->status = OrderStatus::Draft;
        $this->items = new ArrayCollection();
    }

    // Kanonická továrna knihy: identita a vlastník, nic víc. Volá ji deset
    // dalších kapitol, takže se odsud nesmí ztratit.
    public static function place(OrderId $id, CustomerId $customerId): self
    {
        $order = new self($id, $customerId);
        $order->record(new OrderPlaced($id, $customerId));

        return $order;
    }

    // Invariant „objednávka má alespoň jednu položku“ vymáhá signatura:
    // bez první položky objednávka nevznikne. Vedle place() je to druhá
    // továrna, ne jeho náhrada.
    public static function placeWithFirstItem(
        CustomerId $customerId,
        ProductId $productId,
        int $quantity,
        Money $unitPrice,
        ?\DateTimeImmutable $at = null,
    ): self {
        $order = self::place(OrderId::generate(), $customerId);
        $order->addItem($productId, $quantity, $unitPrice);
        // Objednávka přišla kompletní, takže rovnou opouští Draft.
        // Draft je stav rozpracovaného košíku, ne odeslané objednávky.
        $order->confirm($at);

        return $order;
    }

    public function addItem(ProductId $productId, int $quantity, Money $unitPrice): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::notAllowedInState(
                'addItem',
                $this->status->value,
            );
        }

        // INVARIANT: jedna položka na produkt – sčítáme quantity, neduplikujeme
        foreach ($this->items as $existing) {
            if ($existing->productId->equals($productId)) {
                $existing->increaseQuantity($quantity);
                $this->record(new OrderItemAdded($this->id, $productId, $quantity));

                return;
            }
        }

        // Položka dostane referenci na kořen – ta drží ManyToOne protistranu
        // kolekce. Vlastní doménové ID nemá, viz mapování níž.
        $this->items->add(new OrderItem($this, $productId, $quantity, $unitPrice));
        $this->record(new OrderItemAdded($this->id, $productId, $quantity));
    }

    // Čas jde vložit zvenku ze stejného důvodu jako u cancel(): scénář
    // „potvrzeno v 10:00, stornováno ve 12:00“ by se bez toho dal
    // otestovat jen reflexí.
    public function confirm(?\DateTimeImmutable $at = null): void
    {
        if ($this->status !== OrderStatus::Draft) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Confirmed->value,
            );
        }

        if ($this->items->isEmpty()) {
            throw EmptyOrderException::cannotConfirm();
        }

        $this->status = OrderStatus::Confirmed;
        $this->placedAt = $at ?? new \DateTimeImmutable();
        $this->record(new OrderConfirmed($this->id, $this->customerId, $this->placedAt));
    }

    // Bez tohohle přechodu je ship() nedosažitelná: do stavu Paid
    // se objednávka jinak nedostane.
    public function markPaid(): void
    {
        // Příkaz jde přes asynchronní transport s garancí at-least-once,
        // takže opakované doručení není chyba volajícího.
        if ($this->status === OrderStatus::Paid) {
            return;
        }

        if ($this->status !== OrderStatus::Confirmed) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Paid->value,
            );
        }

        $this->status = OrderStatus::Paid;
        $this->record(new OrderPaid($this->id, new \DateTimeImmutable()));
    }

    public function ship(ShipmentId $shipmentId): void
    {
        if ($this->status === OrderStatus::Shipped) {
            return;
        }

        if ($this->status !== OrderStatus::Paid) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Shipped->value,
            );
        }

        $this->status = OrderStatus::Shipped;
        $this->record(new OrderShipped($this->id, $shipmentId, new \DateTimeImmutable()));
    }

    public function lockForSaga(): void
    {
        $this->sagaInProgress = true;
    }

    public function releaseSagaLock(): void
    {
        $this->sagaInProgress = false;
    }

    // Čas přebírá parametr, ne new \DateTimeImmutable() uvnitř: kapitola
    // o autorizaci na něm staví storno lhůtu a testy potřebují zadat vlastní.
    public function cancel(string $reason, \DateTimeImmutable $when): void
    {
        // Zámek drží proces, ne uživatel. Bez téhle podmínky by storno
        // prošlo uprostřed ságy, ta by dál strhla platbu a vytvořila
        // zásilku k objednávce, která už neexistuje.
        if ($this->sagaInProgress) {
            throw new OrderLockedBySagaException($this->id);
        }

        // Storno je hrana grafu jako každá jiná: odeslanou ani doručenou
        // zásilku zpátky nevrátí, tam nastupuje kompenzace v sáze.
        // Výčet sedí s tabulkou přechodů OrderStatus z kapitoly Implementace v Symfony 8.
        if (in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            throw InvalidOrderStateTransitionException::cannotTransition(
                $this->status->value,
                OrderStatus::Cancelled->value,
            );
        }

        // Opakované storno není chyba volajícího, jen už není co dělat.
        // Bez téhle větve by retry ságy shodil handler.
        if ($this->status === OrderStatus::Cancelled) {
            return;
        }

        $this->status = OrderStatus::Cancelled;
        $this->record(new OrderCancelled(
            $this->id,
            $this->customerId,
            $reason,
            $when,
        ));
    }

    // Vlastnictví patří agregátu, ne Voteru. Kapitola o autorizaci
    // na tom staví celé rozhodování o přístupu.
    public function isOwnedBy(CustomerId $customerId): bool
    {
        return $this->customerId->equals($customerId);
    }

    public function totalAmount(): Money
    {
        // Guard je nutný: kanonické place() prázdnou objednávku pustí.
        // Bez něj by součet vracel tichou nulu v natvrdo zvolené měně.
        if ($this->items->isEmpty()) {
            throw EmptyOrderException::hasNoItems();
        }

        $items = $this->items->toArray();
        $total = $items[0]->subtotal(); // měnu určuje první položka

        foreach (array_slice($items, 1) as $item) {
            $total = $total->add($item->subtotal());
        }

        return $total;
    }
}
:::

Konstruktor je `private`: vznik agregátu řídí statické továrny. U
`placeWithFirstItem()` vymáhá invariant „objednávka musí mít alespoň jednu položku“
už signatura. Bez první položky objednávka nevznikne. Kanonické
`place(OrderId, CustomerId)` z [Základních konceptů](/zakladni-koncepty#aggregates)
tuhle záruku nedává, proto ji `totalAmount()` a `confirm()` kontrolují za běhu.
`customerId` je hodnotový objekt, ne reference na entitu.
Stavové přechody `confirm()`, `markPaid()`, `ship()` a `cancel()` jsou jediný způsob, jak
změnit `status`; setter zvenčí neexistuje. Z pravidla o verzi kořene ze sekce
[07.04](#aggregate-size) ukázka vědomě slevuje: `addItem()` pole na kořeni nemění, takže
verzi nezvedne. Obhajobou je user-aggregate affinity – položky se mění jen ve stavu
Draft, kdy s objednávkou pracuje jediný zákazník. Kde položky upravuje víc lidí
současně, musí se doménová metoda dotknout i kořene (viz [Co Doctrine nevymůže](#doctrine-limits)). Volání `record()` ukládá
událost do interní fronty bázové třídy `AggregateRoot`; vyzvednutí přes
`releaseEvents()` po flushi popisuje
[lifecycle sekce v Základních konceptech](/zakladni-koncepty#aggregate-root-lifecycle).

Od PHP 8.4 zapouzdření stavu podporuje i jazyk, a to asymetrickou viditelností:

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (výřez)"}
final class Order extends AggregateRoot
{
    public private(set) OrderStatus $status;

    public function ship(ShipmentId $shipmentId): void
    {
        // ... kontrola stavu ...
        $this->status = OrderStatus::Shipped; // zápis jen uvnitř třídy
    }
}
:::

Vlastnost `public private(set)` přečte kdokoli bez getteru (`$order->status`),
zapsat ji smí jen kód uvnitř třídy.

Stavové přechody tvoří uzavřený graf, který musí být vymodelovaný celý. Každý přechod
odpovídá hraně grafu. Cesty, které v grafu chybí, nejsou „ještě neimplementované“,
ale zakázané. Životní cyklus agregátu `Order` ukazuje diagram:

:::diagram{fig="07.7-A" title="Stavový diagram agregátu Order" src="images/diagrams/21_aggregate_design/order_states.svg"}
:::

Události, které přechody nahrávají, mají jednotný tvar: identita agregátu jako hodnotový
objekt a čas vzniku. Na `occurredAt` staví projekce i outbox, takže pole nese každá z nich
a jmenuje se všude stejně.

:::code{language="php" filename="src/Ordering/Domain/Event/OrderItemAdded.php + OrderConfirmed.php + OrderPaid.php + OrderShipped.php + OrderCancelled.php"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\ProductId;
use App\Shipping\Domain\ValueObject\ShipmentId;

final readonly class OrderItemAdded
{
    public \DateTimeImmutable $occurredAt;

    public function __construct(
        public OrderId $orderId,
        public ProductId $productId,
        public int $quantity,
    ) {
        $this->occurredAt = new \DateTimeImmutable();
    }
}

final readonly class OrderConfirmed
{
    public function __construct(
        public OrderId $orderId,
        public CustomerId $customerId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

final readonly class OrderPaid
{
    public function __construct(
        public OrderId $orderId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

final readonly class OrderShipped
{
    public function __construct(
        public OrderId $orderId,
        public ShipmentId $shipmentId,
        public \DateTimeImmutable $occurredAt,
    ) {}
}

final readonly class OrderCancelled
{
    public function __construct(
        public OrderId $orderId,
        public CustomerId $customerId,
        public string $reason,
        public \DateTimeImmutable $occurredAt,
    ) {}
}
:::

Událost nahrává každá doménová operace: `addItem()` i všechny přechody `confirm()`,
`markPaid()`, `ship()` a `cancel()`. Kdyby některá mlčela, projekce a ságy by o změně
nevěděly – a testy v kapitole [Testování DDD](/testovani-ddd#unit-testy-domeny)
události očekávají.
`OrderPaid` nese jen identitu a čas. Kdo a čím platil, ví sága z události platebního
kontextu; agregát `Order` to nezajímá.

Tři výjimky, které agregát hází, kniha vypisuje později. `InvalidOrderStateTransitionException`
a `EmptyOrderException` definuje kapitola
[Implementace v Symfony 8](/implementace-v-symfony#custom-exception-heading),
`OrderLockedBySagaException` kapitola
[Ságy a Process Managery](/sagy-a-process-managery#semantic-lock-heading). Všechny dědí
z `\DomainException`. První dvě mají pojmenované továrny, které výpis výše volá;
`OrderLockedBySagaException` se vytváří konstruktorem s `OrderId`.

`ShipmentId` bydlí v kontextu `Shipping` a má stejnou stavbu jako `OrderId`:

:::code{language="php" filename="src/Shipping/Domain/ValueObject/ShipmentId.php"}
<?php

declare(strict_types=1);

namespace App\Shipping\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

final readonly class ShipmentId
{
    // Konstruktor je veřejný stejně jako u OrderId. Serializer Messengeru
    // hodnotový objekt jinak nesestaví a událost se z fronty nevrátí.
    public function __construct(
        public string $value,
    ) {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('ShipmentId must be a valid UUID');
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

    public function __toString(): string
    {
        return $this->value;
    }
}
:::

## 07.08 Mapování v Symfony 8 a Doctrine ORM 3 {#symfony-doctrine}

Doctrine ORM je v Symfony projektech výchozí volba a právě jeho konfigurace často
rozhodne, jestli agregátní model zůstane čistý, nebo se přizpůsobí databázi. Vernon
probírá agregát v kap. 10 knihy IDDD a jeho perzistenci v kap. 12 „Repositories“. Šest pravidel pro Doctrine
ORM 3, na která pak navazuje výčet toho, co za vás Doctrine nevymůže:

- **Asociace pouze uvnitř agregátu.** `OneToMany` a `ManyToOne` vedou jen mezi
  entitami v hranici stejného agregátu. Reference na cizí agregát
  je vlastnost typu `CustomerId`, namapovaná jako custom Doctrine type.
- **Repository per agregát.** Repozitář vrací pouze kořen, nikdy vnitřní entity. `get()`, `save()`, případně
  několik specializovaných metod, ne obecné `findBy` z `EntityRepository`.
- **Optimistický zámek na kořeni.** `#[ORM\Version]` sloupec na kořeni
  agregátu. Souběžná změna kořene skončí výjimkou `OptimisticLockException`, kterou
  aplikační vrstva překládá na retry nebo na uživatelskou chybu. Změny vnitřních entit
  ale sám o sobě nepokryje (viz odstavec o verzování níže).
- **Události ven přes outbox.** Co má opustit kontext, uloží se ve stejné transakci
  do outbox tabulky jako integrační událost. Samostatný worker ji pak odešle do Messenger
  transportu (kapitola [Outbox](/outbox-pattern)).
- **Bez kaskádování přes hranici.** `cascade: ['persist', 'remove']`
  mezi agregáty je skrytá transakce. Kaskáda je v pořádku jen uvnitř agregátu pro vlastní entity.
- **Embedded value objects.** Hodnotové objekty s více poli (Money, Address)
  se mapují přes `#[ORM\Embedded]`, ne do samostatných tabulek.

:::code{language="php" filename="src/Ordering/Infrastructure/Doctrine/Type/OrderIdType.php"}
<?php

declare(strict_types=1);

// Typ patří kontextu, jehož identitu převádí. Ve SharedKernelu by
// znamenal závislost sdíleného jádra na Bounded Contextu.
namespace App\Ordering\Infrastructure\Doctrine\Type;

use App\Ordering\Domain\ValueObject\OrderId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Type;

// CustomerIdType a ProductIdType vypadají stejně, jen s jiným VO a názvem typu.
final class OrderIdType extends Type
{
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        // 36 znaků = RFC 4122 zápis UUID, který vrací OrderId::generate()
        return $platform->getStringTypeDeclarationSQL(['length' => 36, 'fixed' => true]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?OrderId
    {
        return $value === null ? null : OrderId::fromString((string) $value);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null || $value instanceof OrderId) {
            return $value?->value;
        }

        // Bez téhle větve by řetězec skončil jako NULL a dotaz by tiše
        // nenašel nic – nejhorší druh chyby, protože nikde nespadne.
        throw InvalidType::new($value, self::class, ['null', OrderId::class]);
    }
}
:::

Třída záměrně nemá metodu `getName()`, protože ji DBAL 4 odstranil. Jméno typu
(`order_id`) určuje výhradně klíč v konfiguraci `doctrine.dbal.types` níže
a pod stejným jménem na typ odkazuje atribut `#[ORM\Column(type: 'order_id')]`.
Spolu s `getName()` zmizela i metoda `requiresSQLCommentHint()`, takže DBAL už
u vlastního typu nezanechá ve schématu komentář. Na porovnávání schématu to nemá
vliv: `AbstractPlatform::columnsEqual()` srovnává vygenerovanou SQL deklaraci, ne
PHP typ, a `CHAR(36)` z `OrderIdType` odpovídá introspektovanému sloupci. Prázdné
migrace z toho nevznikají. Cenu za zmizelý komentář zaplatíte jinde: dva vlastní
typy nad stejnou SQL deklarací už od sebe schema diff nerozezná, takže záměnu
`order_id` za `customer_id` v mapování migrace neodhalí.

`CustomerIdType` a `ProductIdType`, které registruje `doctrine.yaml` níže, mají
stejnou stavbu. Liší se jen názvem typu a hodnotovým objektem, který převádějí;
kniha je proto nevypisuje.

:::code{language="php" filename="src/Ordering/Domain/Model/Order.php (mapování)" highlights="31,32,33,34,35,36,37,39,40,42,43,44,51,52"}
<?php

declare(strict_types=1);

namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\CustomerId;
use App\Ordering\Domain\ValueObject\OrderId;
use App\Ordering\Domain\ValueObject\OrderStatus;
use App\SharedKernel\Domain\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'orders')]
final class Order extends AggregateRoot
{
    #[ORM\Column(enumType: OrderStatus::class)]
    public private(set) OrderStatus $status;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $placedAt = null;

    #[ORM\Column(type: 'boolean')]
    private bool $sagaInProgress = false;

    // Mapování mění typ kolekce: místo pole list<OrderItem>
    // z čisté doménové varianty vyžaduje Doctrine Collection.
    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(
        mappedBy: 'order',
        targetEntity: OrderItem::class,
        cascade: ['persist', 'remove'], // OK: kaskáda uvnitř agregátu
        orphanRemoval: true,
    )]
    private Collection $items;

    // POZOR: žádné ManyToOne na Customer – jen CustomerId.
    // Žádné ManyToOne na Product – jen ProductId v OrderItem.

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'order_id')]
        public readonly OrderId $id,

        #[ORM\Column(type: 'customer_id')]
        public readonly CustomerId $customerId, // ID, ne ManyToOne na Customer
    ) {
        $this->status = OrderStatus::Draft;
        $this->items = new ArrayCollection();
    }

    // ... factory metody, doménové operace ...
}
:::

Výpis **nahrazuje** deklarace vlastností z 07.07, nepřidává se k nim. Kdo oba bloky
slepí za sebe, dostane `Cannot redeclare Order::$status`, a stejně tak u `$placedAt`
a `$items`. Identita a vlastník zůstávají promované v konstruktoru; atributy Doctriny
sedí přímo na parametrech, takže i pro ně platí jedna deklarace, ne dvě. Metody
a továrny se naopak berou z 07.07, výpis je vynechává jen kvůli délce.

:::callout{type="note"}
**Entita mapovaná Doctrine může být `final`**

Na starším stacku to neplatilo: Doctrine generovala proxy třídu, která z entity
dědila, takže `final` skončil chybou při jejím vytvoření. Od PHP 8.4 a Doctrine
ORM 3.4 se pro lazy loading používají nativní lazy objekty a ty žádnou podtřídu
nevytvářejí. Ghost je instancí téže třídy. V DoctrineBundle 3, který jde se
Symfony 8, jsou nativní lazy objekty zapnuté vždy a vypnout je nelze.

Omezení tedy padlo a `final` u entity projde. Kdo udržuje projekt na starším
Symfony, počítá s ním dál.
:::

Mapování výše odkazuje na dvě třídy, které bez vlastních atributů nefungují.
`Money` je embeddable hodnotový objekt; `OrderItem` je plnohodnotná entita uvnitř
hranice agregátu a potřebuje vlastní identitu i zpětnou referenci, jinak
`mappedBy: 'order'` nemá protistranu a mapování skončí chybou. Třetí třída ve výpisu,
`ShippingAddress`, ukazuje embeddable s více poli a vlastní validací. Kanonický `Order`
ji jako vlastnost nenese – stejně jako verze ze
[Základních konceptů](/zakladni-koncepty#aggregates) a zbytek knihy s dvouparametrovým
`place()`. S objednávkou rozšířenou o `shippingAddress` pracují až specifikace
v kapitole [Doplňující taktické vzory](/mene-zname-vzory#spec-domain):

:::code{language="php" filename="src/SharedKernel/Domain/Money.php + Ordering/Domain/ValueObject/ShippingAddress.php + Model/OrderItem.php"}
<?php

declare(strict_types=1);

namespace App\SharedKernel\Domain;

use Doctrine\ORM\Mapping as ORM;

// Money je embeddable, jinak #[ORM\Embedded] v OrderItem neprojde.
// Doménová definice ze Základních konceptů zůstává, přibývají jen atributy.
#[ORM\Embeddable]
final readonly class Money
{
    public function __construct(
        #[ORM\Column]
        public int $amountInCents,
        #[ORM\Column(enumType: Currency::class)]
        public Currency $currency,
    ) {
        if ($amountInCents < 0) {
            throw new \InvalidArgumentException('Money cannot be negative');
        }
    }

    // add(), subtract(), multiply(), percentage(), equals() – viz 06.04
}

// --- src/Ordering/Domain/ValueObject/ShippingAddress.php ---
namespace App\Ordering\Domain\ValueObject;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class ShippingAddress
{
    public function __construct(
        #[ORM\Column]
        public string $street,
        #[ORM\Column]
        public string $city,
        #[ORM\Column(length: 16)]
        public string $postalCode,
        #[ORM\Column(length: 2)]
        public string $countryCode,
    ) {
        if (strlen($countryCode) !== 2) {
            throw new \InvalidArgumentException('Country code must be ISO 3166-1 alpha-2');
        }
    }
}

// --- src/Ordering/Domain/Model/OrderItem.php ---
namespace App\Ordering\Domain\Model;

use App\Ordering\Domain\ValueObject\ProductId;
use App\SharedKernel\Domain\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_items')]
final class OrderItem
{
    // Náhradní identita. Položka nemá doménové ID – zvenčí se na ni
    // neodkazuje, přistupuje se k ní výhradně přes kořen.
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'items')]
        #[ORM\JoinColumn(nullable: false)]
        private Order $order,
        #[ORM\Column(type: 'product_id')]
        public readonly ProductId $productId,
        // private(set): zvenčí čitelné, měnit smí jen položka sama.
        // readonly by nešlo – increaseQuantity() hodnotu mění.
        #[ORM\Column]
        public private(set) int $quantity,
        #[ORM\Embedded(class: Money::class)]
        public readonly Money $unitPrice,
    ) {}

    public function increaseQuantity(int $by): void
    {
        if ($by < 1) {
            throw new \InvalidArgumentException('Quantity increment must be positive');
        }

        $this->quantity += $by;
    }

    public function subtotal(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }
}
:::

**Embeddable nesmí být nullable.** `#[ORM\Embedded]` nad `?ShippingAddress` vypadá
nevinně, ale Doctrine při načtení nikdy nevrátí `null`. Vrátí polovystavěnou instanci,
na které `$address->street` skončí `Error: Typed property must not be accessed before
initialization`. Test `if ($address !== null)` je vždycky pravdivý, takže chybu neodchytí.
Hodnota, která nemusí existovat, proto patří buď do samostatné entity, nebo do skalárních
nullable sloupců, ne do embeddable. Právě proto `Order` výše adresu nedrží: doručovací
údaje vznikají až při checkoutu a patří k němu, ne ke vzniku objednávky.

Náhradní `int` identita je vědomé rozhodnutí, ne nedbalost. `OrderItem` nemá doménovou
identitu, protože se na položku zvenčí agregátu nikdo neodkazuje. UUID by tu jen zabíralo
místo. Kdyby se odkazoval, byl by to signál, že položka patří do vlastního agregátu.

:::code{language="php" filename="src/Ordering/Infrastructure/Repository/DoctrineOrderRepository.php" highlights="33,34,35,36,37,40,41"}
<?php

declare(strict_types=1);

namespace App\Ordering\Infrastructure\Repository;

use App\Ordering\Domain\Model\Order;
use App\Ordering\Domain\ValueObject\OrderId;
// Definici výjimky vypisuje Implementace v Symfony 8 (10.12).
use App\Ordering\Domain\Exception\OrderNotFoundException;
use App\Ordering\Domain\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {}

    public function get(OrderId $id): Order
    {
        $order = $this->em->find(Order::class, $id);

        if ($order === null) {
            throw OrderNotFoundException::withId($id);
        }

        return $order;
    }

    public function save(Order $order): void
    {
        $this->em->persist($order);
        // flush a commit řídí doctrine_transaction middleware command busu.
        // Při flushi se uloží kořen + vnitřní entity (OrderItem) díky
        // cascade: ['persist']; Doctrine vyhodí OptimisticLockException,
        // pokud se #[ORM\Version] mezitím změnila.
    }

    // ŽÁDNÉ findAll(), findBy(), žádné metody pro čtení vnitřních entit.
    // Read modely jsou samostatné (viz kapitola CQRS).
}
:::

:::code{language="yaml" filename="config/packages/doctrine.yaml (cílový stav po kapitole 15)"}
# config/packages/doctrine.yaml
doctrine:
    dbal:
        url: '%env(resolve:DATABASE_URL)%'
        types:
            order_id:    App\Ordering\Infrastructure\Doctrine\Type\OrderIdType
            customer_id: App\Ordering\Infrastructure\Doctrine\Type\CustomerIdType
            product_id:  App\Ordering\Infrastructure\Doctrine\Type\ProductIdType
            # Typy pro User (UserId, Email) přidává kapitola Implementace
            # v Symfony 8; bez nich jeho mapování spadne.
            email_vo:    App\UserManagement\Infrastructure\Doctrine\Type\EmailType
            user_id:     App\UserManagement\Infrastructure\Doctrine\Type\UserIdType
            # Money se sem nepřidává – mapuje se přes #[ORM\Embedded] podle
            # pravidla výše. Jednosloupcový custom typ by znemožnil SUM() i ORDER BY.

    orm:
        # Bez underscore strategie vzniknou sloupce occurredAt, createdAt…
        # a rozejdou se s indexy i raw SQL, které kniha píše se snake_case.
        naming_strategy: doctrine.orm.naming_strategy.underscore_number_aware
        identity_generation_preferences:
            Doctrine\DBAL\Platforms\PostgreSQLPlatform: identity
        mappings:
            Ordering:
                type: attribute
                dir: '%kernel.project_dir%/src/Ordering/Domain'
                prefix: 'App\Ordering\Domain'
                is_bundle: false
            # Embeddable hodnotové objekty sdíleného jádra (Money) musí být
            # v mapping chainu taky, jinak Doctrine hlásí
            # „class … was not found in the chain configured namespaces“.
            SharedKernel:
                type: attribute
                dir: '%kernel.project_dir%/src/SharedKernel/Domain'
                prefix: 'App\SharedKernel\Domain'
                is_bundle: false
            # Entity mimo doménové složky potřebují vlastní blok. Bez něj
            # Doctrine na schema:update mlčí („Nothing to update“) a tabulka
            # prostě nevznikne – proto je tu vypisujeme, ne jen zmiňujeme.
            #
            # POZOR: následující bloky mapují adresáře, které vzniknou až
            # v pozdějších kapitolách (ságy 14, outbox a inbox 15, identita 11).
            # Kdo čte popořadě, přidá si je až s příslušnou kapitolou; jinak
            # kontejner spadne na „Specified non-existing directory … as
            # Doctrine mapping source“.
            OrderingSaga:
                type: attribute
                dir: '%kernel.project_dir%/src/Ordering/Application/Saga'
                prefix: 'App\Ordering\Application\Saga'
                is_bundle: false
            Outbox:
                type: attribute
                dir: '%kernel.project_dir%/src/Outbox/Domain'
                prefix: 'App\Outbox\Domain'
                is_bundle: false
            Inbox:
                type: attribute
                dir: '%kernel.project_dir%/src/Inbox/Domain'
                prefix: 'App\Inbox\Domain'
                is_bundle: false
            UserManagement:
                type: attribute
                dir: '%kernel.project_dir%/src/UserManagement/Domain'
                prefix: 'App\UserManagement\Domain'
                is_bundle: false
            # SecurityUser z kapitoly o autorizaci sedí v infrastruktuře,
            # ne v doméně – bez vlastního bloku by tabulka nevznikla
            # a firewall by neměl kde brát uživatele.
            Identity:
                type: attribute
                dir: '%kernel.project_dir%/src/Identity/Infrastructure'
                prefix: 'App\Identity\Infrastructure'
                is_bundle: false
:::

### Co Doctrine nevymůže {#doctrine-limits}

Šest pravidel výše vypadá jako konfigurace, ve skutečnosti jde o konvence, které nikdo
nekontroluje. Matthias Noback k tomu sepsal podrobný výčet třecích ploch mezi Doctrine
a agregátem [[12]](https://matthiasnoback.nl/2018/06/doctrine-orm-and-ddd-aggregates/).
Dvě z pravidel se v provozu lámou tiše.

První je verzování. `#[ORM\Version]` zvýší verzi jen tehdy, když se změnilo pole na kořeni.
Změna vnitřní entity, typicky `OrderItem`, se do verze `Order`u nepromítne. Ukazuje to
Evansův příklad z *DDD* (2003), který Vernon cituje v prvním dílu eseje: objednávka má
schválený limit a součet položek ho nesmí překročit. Dva požadavky zvýší množství každý
u jiné položky téže objednávky. Každý ověří limit jen nad svým snímkem a oba projdou.
Součet pak strop překročí, aniž kdokoli dostane `OptimisticLockException`.
Doctrine na to nemá ekvivalent JPA konstanty `OPTIMISTIC_FORCE_INCREMENT`; požadavek na ni
je otevřený od roku 2013 [[10]](https://github.com/doctrine/orm/issues/3620). Obejít to lze
dvěma způsoby. Doménová metoda kořene se při každé změně potomka dotkne vlastního pole
(uložená přepočtená celková cena nebo `updatedAt`); taková změna mívá i doménový význam a verzi
zvedne. Druhou cestou je pesimistický zámek `LockMode::PESSIMISTIC_WRITE` za cenu
propustnosti. Volání `$em->lock($order, LockMode::OPTIMISTIC, $expectedVersion)` s verzí,
kterou drží klient, samo nestačí: odhalí zastaralý formulář, ale verzi nezvedá, takže dva
souběžné požadavky nad stejnou verzí projdou oba.

Druhá trhlina je hranice transakce. `EntityManager::flush()` zapíše **všechny** změněné
entity ve své Unit of Work, ne jen agregát, který handler načetl. Repozitář z ukázky výše
tedy pravidlo „jeden agregát na transakci“ nevynucuje. Pokud handler cestou sáhne na cizí
agregát a jen mu změní vlastnost, Doctrine ho uloží zároveň – bez varování. Vynutí to jen
kázeň, code review a architektonický test (kapitola
[Testování DDD](/testovani-ddd#architektonicke-testy)). Kdo chce hranici doménového modelu
oddělit od perzistentního úplně, sáhne po Persisted Object Pattern
([Implementace v Symfony 8](/implementace-v-symfony#persisted-object-pattern)). Doménová
třída zůstane bez ORM atributů a mapování obstará samostatná persistence třída s mapperem.
Cenou je vrstva navíc, výhodou to, že Doctrine přestane ovlivňovat tvar agregátu.

## 07.09 Pokročilá témata: large collection, hot aggregate, snapshoty {#advanced}

### Large-collection problem {#large-collection}

Typický anti-vzor: agregát `Project` drží `OneToMany` kolekci úkolů.
S desítkami úkolů to funguje, s tisíci ne. Každé načtení agregátu hydratuje
celou kolekci a každý flush pak prochází změny u všech načtených úkolů. Nabízejí se tři
východiska, seřazená od nejčistšího po nejvíc kompromisní:

- **Rozdělit agregát.** `Project` a `Task` se stanou samostatnými agregáty
  a `Task` nese jen `ProjectId` jako referenci. Invariant „úkol patří
  k existujícímu projektu“ pak nevymáhá Doctrine asociace, ale command handler přes
  `ProjectExistsSpecification`, která před založením úkolu ověří, že projekt existuje.
- **Doctrine extra-lazy collection.** `fetch: 'EXTRA_LAZY'` umožní
  `$project->getTasks()->count()` bez načtení kolekce, případně
  `$project->getTasks()->matching($criteria)`. Použitelné, pokud agregát
  kolekci skutečně potřebuje pro invarianty (např. limit počtu úkolů na projekt).
  Jedna past: neinicializovaná kolekce kritérium přeloží do SQL, načtená ho
  vyhodnotí v paměti nad už zhydratovanými objekty. S backed enumem v kritériu
  vyjdou obě cesty stejně, se surovou databázovou hodnotou (`'open'` místo
  `TaskStatus::Open`) ne. Nad načtenou kolekcí porovnání s enumem neprojde
  a výsledek je prázdný. Do kritéria patří enum, ne řetězec.
- **Agregát jako hranice služby.** Kolekci nahradí služba pracující s agregátem,
  která invariant ověří dotazem v repozitáři. Funguje, ale signalizuje špatnou hranici.

### Hot aggregate {#hot-aggregate}

Hot aggregate je agregát, na který souběžně sahá mnoho uživatelů (nákupní košík během
Black Friday, sportovní výsledek, hra v reálném čase). Optimistický zámek tu selhává:
většina transakcí spadne na `OptimisticLockException`, retry trvá a uživatelé čekají.

Absolutní hranice v transakcích za sekundu neexistuje. Pravděpodobnost konfliktu určuje
součin frekvence zápisů na jednu instanci a doby, po kterou transakce drží stav. Agregát
s deseti zápisy za sekundu a transakcí o délce jedné milisekundy je klidný; tentýž agregát
s transakcí trvající dvě stě milisekund konflikty vyrábí. Měří se tedy obojí a teprve
z toho vychází rozhodnutí. Přístupy:

- **Rozdělit agregát na menší.** Místo `Stadium` s tisícem sedaček
  vznikne `Section` s desítkami. Souběžné transakce se rozprostřou.
- **Přepnout na Event Sourcing.** Zápis je append-only a souběh hlídá očekávaná verze
  streamu (kapitola [Event Sourcing](/event-sourcing)). Konflikt pak jde posoudit podle
  toho, jaké události mezitím přibyly, místo zahození celé transakce.
- **Single-writer pattern.** Agregát existuje v paměti jediného procesu (actor
  model, Akka, Orleans). Symfony to nativně neumí; alternativou je Messenger se směrováním
  přes konzistentní hash a single consumer per aggregate ID.
- **Přijmout eventual consistency uvnitř.** Například u čítačů
  (*like count*) je přesný stav nedůležitý, stačí zpožděná replikace s nepřesností
  v řádech sekund.

### Snapshoty v Event Sourcingu {#es-snapshots}

U Event-Sourced agregátů má rebuild stavu z eventů složitost O(N). Snapshot ukládá
serializovaný stav agregátu po N eventech; při načtení se stav rekonstruuje od posledního
snapshotu a navrch se aplikuje zbývající ocas streamu. Práh N se měří, neodhaduje: závisí
na velikosti eventů i na tom, kolik replay reálně stojí. Dlouhý stream navíc bývá spíš
příznakem špatně vedené hranice než skutečnou potřebou snapshotu.

Pro návrh agregátu jsou důležité tři věci. Snapshot není autoritativní stav, jen
optimalizace. Když snapshot nejde načíst, stav se sestaví znovu od začátku streamu.
Jeho verzování musí být kompatibilní s verzováním eventů, takže změna schématu stavu
znamená invalidaci starých snapshotů. A snapshot store zůstává oddělený od event store,
plněný procesem na pozadí. Snapshot zapsaný přímo do event logu musí být vždy na
poslední verzi, čímž si u vytížených agregátů vyrábí vlastní smyčku konfliktů.
Implementaci rozebírá kapitola [Event Sourcing](/event-sourcing).

### Partitioning a multi-tenancy {#partitioning}

Pro návrh agregátu má multi-tenancy jediný, zato tvrdý důsledek: `tenantId` je součást
identity agregátu, ne filtr přilepený k dotazu. Repozitář přijímá dvojici
`(tenantId, aggregateId)` a operace jednoho tenanta nikdy nesáhne na instanci jiného.

Volba databázové topologie na tomto závěru nic nemění. Doctrine `SQLFilter`
s `tenant_id = :current_tenant` je nejlevnější a nativním SQL obejitelný, schema per
tenant izoluje víc za cenu cross-schema reportů, databáze per tenant izoluje nejvíc
a stojí nejvíc provozně. Rozhodnutí patří do infrastruktury; hranice agregátu zůstává
ve všech třech případech stejná.

## 07.10 Strategie referencování napříč agregáty {#reference-strategies}

Reference přes ID je jasné pravidlo, ale typů ID je víc a každý má dopad na schéma a výkon.

- **UUID v4 (random).** Náhodná, distribuovaně generovatelná, neuhodnutelná.
  Nevýhoda: insertion order není seřazený a u clustered indexů (MySQL/InnoDB)
  to zhoršuje I/O pattern.
- **UUID v7.** Řadí se podle času vzniku a generují se distribuovaně
  bez koordinace. **Doporučená volba** pro většinu nových projektů.
  ULID má podobné vlastnosti a zůstává alternativou; `Uuid::v7()` i ULID
  (`Symfony\Component\Uid\Ulid`) nabízí balíček `symfony/uid`.
- **Sekvenční integer.** Krátký, lidsky čitelný, rychlý. Nevýhody: vyžaduje
  centrální generátor (DB sekvence), prozrazuje řád a počet entit, špatně se merguje
  z více DB (microservices).
- **Composite ID.** `(tenantId, naturalId)`. Vhodné pro multi-tenancy.
  Nevýhoda: každá tabulka má dvousloupcový PK, JOIN podmínky jsou složitější.
- **Natural key.** Hodnota z domény (ISBN, IČO, e-mail). Funguje, dokud doména
  hodnotu nezmění – a domény své „přirozené klíče“ mění častěji, než se zdá.
  **Kniha ho nedoporučuje.**

:::callout{type="pattern"}
**Doporučení**

Pro nové Symfony projekty je výchozí volbou UUID v7. Je časově řazené, standardizované
(RFC 9562), kompatibilní s primárními klíči MySQL i PostgreSQL a Symfony
ho podporuje v základu balíčku `symfony/uid` (`Uuid::v7()`). ULID zůstává alternativou,
když je žádoucí kratší Crockford base32 zápis (26 znaků vs. 36); měření dopadu obou
formátů na index rozebírá kapitola
[Read modely, projekce a výkon](/vykonnostni-aspekty#uuid-vs-integer).
Komplikované referenční schéma typu „tenantId + naturalId“ zaveďte teprve
tehdy, když máte konkrétní multi-tenancy požadavek.
:::

## 07.11 Postup návrhu krok za krokem {#workflow}

Návrh agregátu je disciplinovaný proces, ne kreslení tříd v IDE. Sedmikrokový postup
níže sestavila kniha; kroky 4 a 5 přebírají Vernonovu metodu odhadu, zbytek vychází
z praxe na Symfony projektech:

1. **Sepište invarianty.** Z Event Stormingu, doménových workshopů nebo
   rozhovorů s experty vytáhněte všechna pravidla. Každé zformulujte jako větu „v každý
   okamžik musí platit, že …“. Pravidla, která neprojdou („eventuálně musí platit“), odložte.
   Budou to ságy.
2. **Seskupte invarianty.** Pravidla, která sdílejí stejné entity, jsou
   kandidáti na společný agregát. Co spolu věcně nesouvisí, patří jinam.
3. **Identifikujte kořen.** Pro každou skupinu invariantů vyberte jednu entitu,
   která je „vstupní branou“. Typicky ta s nejvyšší doménovou autoritou („Order“ vs. „OrderItem“).
4. **Odhadněte velikost tužkou na papíře.** Vernon to předvádí na backlog itemu:
   dvanáctidenní sprint, dvanáct tasků na backlog item a u každého tasku dvanáct
   záznamů o přeodhadu, tedy 144 vnořených objektů. Při líném načítání drží jeden
   požadavek v paměti nejvýš pětadvacet objektů: backlog item, dvanáct tasků a záznamy
   jediného z nich. Takový agregát Vernon označuje za malý. Stejný výpočet
   pro vlastní doménu zabere půl hodiny, v horším případě hodinu, a nahradí dojem
   horním odhadem růstu.
5. **Odhadněte souběh zápisů.** Kolik zápisů za sekundu dopadne v peaku na *jednu* instanci
   agregátu a jak dlouho drží transakce stav? Součin obou čísel rozhoduje o tom, zda máte
   hot aggregate a zda sáhnete po některé z technik z 07.09.
6. **Definujte commandy a eventy.** Pro každý use case napište command (vstup),
   doménovou metodu na agregátu (chování) a event (výstup). Eventy nahrávejte explicitně
   metodou `record()`; celý cyklus record/release popisuje
   [lifecycle sekce v Základních konceptech](/zakladni-koncepty#aggregate-root-lifecycle).
7. **Code review proti checklistu.** [Sekce 07.13](#checklist) má checklist s 12 body.
   Dokud je u kteréhokoli bodu odpověď „ne“, návrh není hotový.

Týž postup na agregátech `Project` a `Task` z netriviální domény správy projektů
ukazuje [Případová studie](/pripadova-studie).

### Aggregate Design Canvas {#design-canvas}

Pro workshopy existuje hotový formulář. **Aggregate Design Canvas** od skupiny
ddd-crew [[11]](https://github.com/ddd-crew/aggregate-design-canvas) má devět polí: název,
popis, stavové přechody, vymáhané invarianty, korektivní politiky, obsluhované commandy,
vytvářené eventy, propustnost a velikost. Šíří se pod licencí CC BY 4.0, takže ho lze
upravit pro vlastní tým.

Dvě části formuláře v klasických knihách jako kolonku nenajdete. **Corrective Policies**
popisují, co se stane, když se hranice *záměrně* uvolní; kompenzace tím přestává být
důsledkem selhání a stává se součástí návrhu. **Throughput** a **Size** nutí odhadnout
frekvenci commandů, počet souběžných klientů, tempo růstu a životnost instance. Je to
Vernonova metoda z kroků 4 a 5 povýšená na standardní kolonku.

Canvas se plní přímo nad výstupem [Event Stormingu](/event-storming): commandy, eventy
a policy sticky se z něj přenášejí, hot spoty se stávají kandidáty na invarianty.

## 07.12 Typické chyby {#anti-patterns}

- Velký agregát kvůli pohodlí ORM: „Když už máme `OneToMany`,
  dáme tam i objednávku.“ Asociace jsou nástroj mapování, ne vodítko pro hranici.
- Sága tam, kde má být agregát. Invariant, který musí platit okamžitě, sága
  neudrží. Pravidlo „pojistka nikdy nesmí být zaplacena bez podepsané smlouvy“
  nesnese několik sekund čekání, a proto patří do agregátu.
- Doménová logika v read modelu. Invarianty patří do write modelu, projekce jen reaguje.
- Domain Event jako notifikace mezi vrstvami, tedy mechanismus pro „když se agregát
  změní, smaž cache“. Eventy jsou doménová fakta, ne infrastrukturní signály.
  Invalidace cache patří do projekce, která event konzumuje.

Několik dalších chyb má společného jmenovatele: obcházení kořene.
`$order->getItems()->add(...)` mění kolekci mimo agregát. Zvenčí má kolekce zůstat
neměnná a položka se přidává výhradně metodou na kořeni. Totéž porušení hranice
předvádí `OrderItemRepository::get(itemId)`: vnitřní entita se ven nepředává k uchování
ani k modifikaci (výjimku pro jedinou operaci popisuje [07.07](#references-by-id))
a její „samostatná“ identita patří do read modelu, ne do write modelu. Příbuzným
vzorem je anemic aggregate s public settery. Agregát s `get/set` pro každou vlastnost
je datová struktura. Stavové přechody mají být metody vyjadřující doménový záměr
(`confirm()`, `ship()`, `cancel()`).

Variantou téhož na vyšší úrovni je sdílený stav přes službu. Pomocná „`OrderService`“,
která zasahuje do dvou agregátů, je skrytá transakce. Jakmile služba sama vykoná
`$em->flush()`, jde o anti-vzor.

## 07.13 Checklist návrhu agregátu {#checklist}

1. Sepsal jsem invarianty v Ubiquitous Language (slova z domény, ne z kódu).
2. U každého invariantu vím, zda musí platit okamžitě, nebo eventuálně.
3. Hranice agregátu obklopuje invarianty kategorie „okamžitě“.
4. Na kořeni je optimistický zámek (`#[ORM\Version]` nebo ekvivalent) a každá
   doménová metoda, která mění vnitřní entitu, se dotkne i pole na kořeni.
5. Reference na cizí agregát jsou identifikátorové (Value Object), ne objektové.
6. Žádná Doctrine asociace nepřekračuje hranici agregátu.
7. Repozitář vrací jen kořen; vnitřní entita se ven nepředává k uchování ani
   k modifikaci.
8. Změny napříč agregáty řeší sága nebo Process Manager, ne sdílená transakce –
   a pokud přesto sdílená transakce zůstává, je pojmenovaný důvod proč.
9. UI počítá s eventual consistency tam, kde ji doména používá.
10. Kaskádové operace existují jen uvnitř agregátu.
11. Stavové přechody jsou metody vyjadřující doménový záměr, ne settery.
12. Identifikátor kořene je Value Object s validací (nikoli holý `string`/`int`).

## 07.14 Další četba {#further-reading}

- Eric Evans, *Domain-Driven Design: Tackling Complexity in the Heart of Software*, kap. 6 „The Life Cycle of a Domain Object“ (sekce Aggregates) (Addison-Wesley, 2003) [[1]](https://www.dddcommunity.org/book/evans_2003/).
- Vaughn Vernon, *Effective Aggregate Design*, Part I–III (2011) [[2]](https://www.dddcommunity.org/library/vernon_2011/) – kanonický text o pravidlech návrhu agregátu, na který odkazuje téměř každá pozdější DDD kniha.
- Vaughn Vernon, *Implementing Domain-Driven Design*, kap. 10 „Aggregates“ a kap. 12 „Repositories“ (Addison-Wesley, 2013) [[3]](https://www.informit.com/store/implementing-domain-driven-design-9780321834577).
- Vlad Khononov, *Learning Domain-Driven Design*, kap. 6 „Tackling Complex Business Logic“ a kap. 7 „Modeling the Dimension of Time“ (O'Reilly, 2021) [[4]](https://www.oreilly.com/library/view/learning-domain-driven-design/9781098100124/).
- Pat Helland, *Life Beyond Distributed Transactions: an Apostate's Opinion*, ACM Queue (2007, reprint 2016) [[5]](https://queue.acm.org/detail.cfm?id=3025012).
- Martin Fowler, *DDD_Aggregate* (bliki) [[6]](https://martinfowler.com/bliki/DDD_Aggregate.html).
- Greg Young, *CQRS Documents* (2010) [[7]](https://cqrs.files.wordpress.com/2010/11/cqrs_documents.pdf) – relevantní především kapitoly o Event Sourcingu a snapshotech.
- Eric Evans, *Domain-Driven Design Reference: Definitions and Pattern Summaries* (2015) [[8]](https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf) – volně dostupné PDF s kondenzovanou definicí agregátu, včetně spojení hranice s distribucí.
- Bertrand Meyer, *Object-Oriented Software Construction*, 2. vydání (Prentice Hall, 1997) [[9]](https://www.informit.com/store/object-oriented-software-construction-9780136291558) – původní formulace invariantu v Design by Contract.
- doctrine/orm, issue #3620 „OPTIMISTIC_FORCE_INCREMENT“ (otevřeno 2013) [[10]](https://github.com/doctrine/orm/issues/3620) – doklad, že Doctrine verzi kořene při změně potomka nezvyšuje.
- ddd-crew, *Aggregate Design Canvas* (CC BY 4.0) [[11]](https://github.com/ddd-crew/aggregate-design-canvas) – devítipolový formulář pro modelovací workshopy.
- Matthias Noback, *Doctrine ORM and DDD aggregates* (2018) [[12]](https://matthiasnoback.nl/2018/06/doctrine-orm-and-ddd-aggregates/) – nejpodrobnější výčet třecích ploch mezi Doctrine a hranicí agregátu v PHP.
- V této příručce navazují kapitoly [CQRS](/cqrs), [Event Sourcing](/event-sourcing), [Ságy a Process Managery](/sagy-a-process-managery), [Outbox Pattern](/outbox-pattern) a [Případová studie](/pripadova-studie), kde uvidíte aplikaci postupu na konkrétní doméně.

:::faq{}
- question: Jak velký má být agregát?
  answer: 'Tak velký, aby obsahoval všechny invarianty, které musí platit okamžitě, a ne větší. Výchozí volba je agregát s jedním kořenovým objektem a několika hodnotovými objekty plus volitelně několika vnitřními entitami. Větší agregát potřebuje konkrétní obhajobu invariantem, ne pohodlí ORM. Vernon cituje projekt Niclase Hedhmana, kde zhruba 70 % agregátů tvořil jen kořen s hodnotovými objekty a 30 % mělo dvě až tři entity. Velikost se odhaduje tužkou na papíře: kolik potomků instance nasbírá za dobu svého života. Kolekce, jejíž růst nic neomezuje, patří ven z agregátu, nebo alespoň na <code>EXTRA_LAZY</code> s filtrováním v repozitáři. Detail v <a href="#aggregate-size">sekci Velikost agregátu</a>.'
- question: Proč nelze měnit dva agregáty v jedné transakci?
  answer: 'Technicky to lze a výchozí odpověď zní „nedělejte to“. Hranice agregátu je zároveň hranice konzistence a hranice škálování: zámek napříč agregáty snižuje propustnost, souběžné transakce plodí deadlocky a kód se později nedá rozdělit. Potřeba commitnout dva agregáty najednou je hlavně diagnóza. Nejspíš je špatně vedená hranice. Vernon ale jmenuje tři situace, kdy je takové porušení obhajitelné (dávkové zakládání z UI, chybějící messaging, vynucené globální transakce), a čtvrtou, výkon dotazů, u referencí přes identitu; rozebírá je <a href="#breaking-the-rule">sekce Kdy se vodítko poruší</a>. Detail v <a href="#transactional-consistency">sekci Transakční konzistence</a>, alternativní řešení v <a href="#eventual-consistency">sekci Eventual consistency</a>.'
- question: Co je eventual consistency a kdy ji použít?
  answer: 'Eventual consistency znamená, že stav dvou agregátů je konzistentní se zpožděním, ne okamžitě. Jak dlouhé zpoždění je přijatelné, určí doménový expert. Vernon připomíná, že experti běžně připustí sekundy, minuty, hodiny i dny. Hodí se všude, kde invariant nemusí platit v každý okamžik, například „po vystavení objednávky se zákazníkovi pošle e-mail“ nebo „při změně adresy v Customer agregátu se upraví doručovací adresa v rozpracovaných objednávkách“. Implementačně: agregát A publikuje doménovou událost, sága ji přijme a v separátní transakci změní agregát B. Pravidla, která musí platit okamžitě (například „bilance debetů a kreditů je nulová“), patří do jednoho agregátu. Detail v <a href="#eventual-consistency">sekci Eventual consistency</a>.'
- question: Jak v Doctrine ORM 3 namapovat referenci na jiný agregát?
  answer: 'Jako jednoduchý sloupec s vlastním Doctrine typem (<code>order_id</code>, <code>customer_id</code>), který konvertuje mezi databázovou hodnotou a Value Objectem (<code>OrderId</code>, <code>CustomerId</code>). Žádná <code>ManyToOne</code> asociace mezi agregáty. Doctrine asociace patří jen mezi entity uvnitř stejného agregátu (typicky <code>OneToMany</code> z kořene na vnitřní entity s <code>cascade: ["persist", "remove"]</code> a <code>orphanRemoval: true</code>). Hodnotové objekty s více poli (Money, Address) se mapují přes <code>#[ORM\Embedded]</code>. Detail v <a href="#symfony-doctrine">sekci Mapování v Doctrine ORM 3</a>.'
- question: Co je hot aggregate a jak poznat, že ho mám?
  answer: 'Hot aggregate je agregát, na který se souběžně sahá z mnoha transakcí (nákupní košík během Black Friday, sportovní výsledek, hra v reálném čase, čítač lajků na virálním příspěvku). Příznak v provozu: většina commandů selže s <code>OptimisticLockException</code>, retry trvá sekundy a latence stoupá. Absolutní práh v transakcích za sekundu neexistuje: riziko konfliktu určuje součin frekvence zápisů na jednu instanci a doby, po kterou transakce drží stav. Měří se proto obojí. Detail příznaků a rozhodovací logika v <a href="#hot-aggregate">sekci Hot aggregate</a>.'
- question: Jak hot aggregate vyřešit?
  answer: 'Čtyři strategie podle povahy domény. <strong>Rozdělení na menší</strong> – místo <code>Stadium</code> s tisícem sedaček vznikne <code>Section</code> s desítkami; souběžné transakce se rozprostřou. <strong>Event Sourcing</strong> – zápis je append-only a souběh hlídá verze streamu (kapitola <a href="/event-sourcing">Event Sourcing</a>). <strong>Single-writer pattern</strong> – agregát existuje v paměti jediného procesu, v Symfony přes Messenger se směrováním konzistentním hashem. <strong>Eventual consistency uvnitř</strong> – pro nekritické hodnoty (<em>like count</em>) stačí periodická replikace. Volba závisí na povaze invariantu; vodítko v <a href="#hot-aggregate">sekci Hot aggregate</a>.'
- question: Jaký identifikátor zvolit pro nový agregát?
  answer: 'Pro nové Symfony projekty kniha doporučuje UUID v7 (<code>Uuid::v7()</code>, balíček <code>symfony/uid</code>). Časově řazená generace zlepšuje I/O pattern v MySQL/InnoDB oproti UUID v4, distribuované vytváření odstraňuje potřebu centrálního generátoru a formát je standardizovaný v RFC 9562. ULID (<code>Symfony\Component\Uid\Ulid</code>) je alternativa se srovnatelnými vlastnostmi a kratším zápisem (26 znaků vs. 36). Sekvenční integer má smysl jen se specifickým důvodem (lidsky čitelné číslo objednávky). Přirozené klíče (e-mail, IČO) kniha <strong>nedoporučuje</strong>. Domény mění své „přirozené klíče“ častěji, než se zdá. Srovnání všech pěti strategií v <a href="#reference-strategies">sekci Strategie referencování</a>.'
- question: Jak rychle ověřit, že hranice agregátu je správně?
  answer: 'Tři rychlé kontroly. (1) <strong>Test invariantu</strong>: existuje pravidlo, které by se porušilo, kdybyste agregát rozdělili na dva? (2) <strong>Test velikosti</strong>: umíte spočítat horní mez počtu potomků, které instance za svůj život nasbírá? (3) <strong>Test reference</strong>: ven z agregátu se odkazujete jen přes ID, ne přes objektovou referenci? Pokud na všechny tři odpovídáte „ano“, hranice je nejspíš správná. Plný checklist s 12 body v <a href="#checklist">sekci Checklist</a>, sedmikrokový postup návrhu v <a href="#workflow">sekci Postup návrhu</a>.'
:::
