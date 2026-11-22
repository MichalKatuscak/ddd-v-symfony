# Nálezy v české verzi z překladu do angličtiny

Při překladu a recenzi anglické verze se objevují místa, kde má problém už
český originál: nejasná nebo nelogická věta, věcná chyba, nekonzistentní pojem,
rozbitý odkaz. Překlad je opravuje jen v angličtině. Česká verze se upravuje
zvlášť, podle tohoto seznamu.

Formát: kapitola (soubor), kotva sekce, citace, problém, návrh.

Všechny nálezy nezávisle ověřil druhý recenzent proti aktuálnímu textu, kódu
a u věcných tvrzení proti primárním zdrojům. Verdikt a relevance jsou
u každého nálezu v odstavci **Ověření**.

## Potvrzené (145) – opravené

Všechny potvrzené nálezy jsou v české verzi opravené (u kódu zároveň v anglické).
E002 a E022 (`EmptyOrderException::cannotBePlaced()` v `totalAmount()`) řeší nová
továrna `hasNoItems()` ve všech kapitolách. Po opravách proběhla kontrola celých
kapitol na regrese. Změny kódu je potřeba přenést i do repozitáře ddd-symfony-examples.

Skutečné chyby, seřazené podle relevance (vysoká = věcná chyba, rozbitý kód/odkaz/zobrazení nebo zavádějící text).

### Relevance: vysoká

#### event_storming.md – `#ds-scope`

> Jemný AS-IS pure ukáže, jak lidé pracují dnes. Hrubý AS-IS pure z toho udělá mapu.

Pořadí působí obráceně. U Hofera a Schwentnera je obvyklá cesta hrubý AS-IS pure →
jemný AS-IS pure → jemný TO-BE digitalized (ověřit proti knize).

Návrh: „Hrubý AS-IS pure dá přehled celého procesu. Jemný AS-IS pure rozepíše
bolavý úsek. Jemný TO-BE digitalized popíše cílový stav i se softwarem.“

**Ověření (potvrzeno, relevance vysoká):** Kniha Hofera a Schwentnera (Domain Storytelling, 2022, „Combining the Scope Factors: A Typical Journey“) popisuje pořadí coarse-grained pure AS-IS → fine-grained pure AS-IS → fine-grained digitalized TO-BE. Text má první dva kroky prohozené a navíc tvrdí, že hrubý příběh vzniká z jemného. Jde o věcnou chybu.

#### lesser_known_patterns.md – FAQ „Jak vynutit hranice…“ a „třída na hranici dvou BC“ (chyba zobrazení)

> `App\\Ordering`, `App\\Billing\\Domain\\ValueObject\\CustomerId`

V YAML s jednoduchými uvozovkami zůstávají zpětná lomítka zdvojená, takže stránka
**skutečně zobrazuje** `App\\Ordering` (ověřeno parserem). Anglická verze má
stejnou chybu kvůli shodě s originálem.

Návrh: jednoduchá lomítka (`App\Ordering\Domain…`) v obou jazycích.

**Ověření (potvrzeno, relevance vysoká):** FaqRenderer parsuje tělo `:::faq` přes Symfony Yaml. V jednoduchých uvozovkách zůstává `\\` doslovně, ověřeno: `Yaml::parse("- a: 'App\\\\Ordering'")` vrací `App\\Ordering`. Stránka tak na ř. 1656 a 1658 opravdu zobrazuje zdvojená lomítka. Stejná chyba je i v aggregate_design.md (FAQ ř. 1495 `ORM\\Embedded`, ř. 1501 `Symfony\\Component\\Uid\\Ulid`) a nejspíš i v dalších kapitolách.

**Lepší oprava:** V jednoduše uvozovaných YAML řetězcích ve FAQ psát jedno zpětné lomítko, a to ve všech kapitolách obou jazyků. Kapitoly projít grepem `answer:.*\\\\`.

#### authorization_in_ddd.md – `#field-twig-heading` vs. `#use-case-voter`

> `{% if is_granted('order.audit_log', order) %}`

`OrderVoter` podporuje jen `order.view`, `order.cancel` a `order.refund`. Při
strategii `unanimous` s `allow_if_all_abstain: false` se tento atribut vždy
zamítne. Read model ve stejné sekci rozhoduje přes `ROLE_ADMIN`, takže pravidlo
má dvě různé definice. Jde o chování kódu, proto se neměnilo.

Návrh: přidat atribut `order.audit_log` do `OrderVoter` (s kontrolou `ROLE_ADMIN` přes `decide()`) a v read modelu volat `isGrantedForUser($user, 'order.audit_log', …)`. Případně v šabloně použít `is_granted('ROLE_ADMIN')`.

**Ověření (potvrzeno, relevance vysoká):** OrderVoter podporuje jen order.view/cancel/refund a supports() navíc vyžaduje subjekt instanceof Order, zatímco šablona předává OrderDetailDto. Při unanimous + allow_if_all_abstain: false se is_granted('order.audit_log', order) vždy zamítne a audit log neuvidí ani admin; read model přitom rozhoduje přes ROLE_ADMIN.

**Lepší oprava:** Samotné přidání atributu do OrderVoter nestačí, protože subjektem je DTO, ne Order. Nejjednodušší je v šabloně použít {% if order.auditLog is not null %} (read model už filtroval podle ROLE_ADMIN), případně is_granted('ROLE_ADMIN'), aby pravidlo mělo jednu definici.

#### event_sourcing.md – `#event-store` (config/services.yaml) a `#domain-event-php-heading`

> `UpcasterChain` registruje `UserRegisteredV1ToV2Upcaster`

Nekonzistence v kódu, neopraveno. Zobrazená třída `UserRegistered` má
`schemaVersion() = 1` a `fromPayload()` čte `$payload['fullName']`. Upcaster
`fullName` maže, takže deserializace takové události padá na nedefinovaném
klíči. Rozbije se i rebuild přes `loadAll()`, který volá `toEvent()` na každé
události.

Návrh: „Registraci upcasteru ukázat až v sekci #upcaster-impl-heading spolu s verzí 2 třídy `UserRegistered` (firstName/lastName, `schemaVersion() = 2`), nebo v services.yaml u upcasteru uvést komentář, že předpokládá v2 třídy z oddílu 13.11.“

**Ověření (potvrzeno, relevance vysoká):** Zobrazená `UserRegistered` je verze 1 (`schemaVersion()` = 1) a `fromPayload()` čte `$payload['fullName']`. services.yaml (ř. 659–662) ale registruje `UserRegisteredV1ToV2Upcaster` a `UpcasterChain` ho spustí na každou uloženou v1 událost. Upcaster `fullName` smaže (ř. 2428), takže `fromPayload()` dostane null a s `string` parametrem pod strict_types spadne na TypeError. Rozbije se tím každé `toEvent()`, včetně rebuildu přes `loadAll()`. Třída v2 se nikde neukazuje.

#### performance_aspects.md – `#bulk-operace`

> U verzované entity proto patří do `SET` i `o.version = o.version + 1`.

Kód se liší od textu, v angličtině neopraveno, protože by se změnilo chování
kódu. `BulkUpdateOrderStatusHandler` hned pod tím to nedělá, ačkoli kanonický
`Order` má `#[ORM\Version]`. Ukázka tak odporuje vlastnímu varování.

Návrh: do DQL doplnit `, o.version = o.version + 1` za `SET o.status = :newStatus`, nebo komentářem v kódu výslovně uvést, že ukázka verzi vědomě vynechává a proč.

**Ověření (potvrzeno, relevance vysoká):** Ř. 1021–1023 varuje, že DQL UPDATE verzi z #[ORM\Version] nezvýší a u verzované entity musí do SET patřit o.version = o.version + 1. Order má v knize #[ORM\Version] a BulkUpdateOrderStatusHandler hned pod tím mění jen o.status. Ukázka tak předvádí přesně tu chybu, před kterou text varuje.

**Lepší oprava:** Do DQL doplnit `SET o.status = :newStatus, o.version = o.version + 1`. Komentář o vědomém vynechání by šel proti vlastnímu varování.

### Relevance: střední

#### what_is_ddd.md – `#priklad-selhani-heading`

> Pravidla, která doménový expert nezná, nemůže nikdo modelovat.

Ilustrativní scénář popisuje projekt **bez** doménového experta, takže věta
o tom, co expert „nezná“, nedává smysl. Ponaučení má říkat, že pravidla, která
v týmu nikdo nezná, nejde modelovat.

Návrh: „Pravidla, která v týmu nikdo nezná, nejde modelovat.“
(Anglicky: „Rules that nobody on the team knows cannot be modeled.“)

**Ověření (potvrzeno, relevance střední):** Ve scénáři doménový expert v týmu chybí (ř. 242, 248). Věta „Pravidla, která doménový expert nezná, nemůže nikdo modelovat“ proto míjí pointu: problém není, co expert nezná, ale že pravidla zná jen expert a v týmu je nezná nikdo.

**Lepší oprava:** „Pravidla, která zná jen doménový expert, tým bez něj nenamodeluje.“ Tahle verze drží vazbu na lekci „DDD bez doménového experta nefunguje“.

#### basic_concepts.md – `#ubiquitous-language`

> kde jeden jazyk končí a začíná druhý, určuje hranice kontextu z [Context Mappingu]

Hranici určuje Bounded Context, ne Context Mapping.

Návrh: „Kde jeden jazyk končí a začíná druhý, určuje hranice Bounded Contextu;
vztahy mezi kontexty rozebírá [Context Mapping](/context-mapping).“

**Ověření (potvrzeno, relevance střední):** „Určuje hranice kontextu z Context Mappingu“ je nepřesné: Bounded Context definuje sekce 06.01 o řádek výš a Context Mapping řeší vztahy mezi kontexty. Čtenář může vyvodit, že hranice vytváří Context Mapping.

**Lepší oprava:** „…určuje hranice Bounded Contextu (sekce [06.01](#bounded-contexts)); vztahy mezi kontexty rozebírá [Context Mapping](/context-mapping).“

#### team_topologies.md – `#komunikacni-struktura`

> Sám tím vysvětluje, proč vojensky řízené organizace…

Nejasný podmět „Sám“ – předchozí věta začíná „Obojí“.

Návrh: „Conway tím vysvětluje, proč…“

**Ověření (potvrzeno, relevance střední):** Předchozí věta má podmět „Obojí“, takže „Sám tím vysvětluje“ nemá jasný antecedent. Conway je podmětem až o dvě věty dřív. Je to skutečná dvojznačnost.

**Lepší oprava:** „Conway tím vysvětluje…“, nebo neosobně „Tím se vysvětluje, proč…“, pokud není jisté, že tuto explicitní úvahu Conway sám uvádí.

#### subdomains.md – `#rozpoznat-core`, otázka 2

> Pokud ANO, výsledek je neutrální

Pravidlo „Tři a více ANO znamená kandidáta na Core“ přitom neutrální ANO
započítává do součtu – rozpor.

Návrh: doplnit „Otázka 2 je vylučovací: odpověď NE ukazuje na Generic bez ohledu
na ostatní; ANO se do součtu nezapočítává.“ Nebo otázku přeformulovat tak, aby
ANO znamenalo Core.

**Ověření (potvrzeno, relevance střední):** Pravidlo „Tři a více ANO znamená kandidáta na Core“ započítává všechny odpovědi ANO, otázka 2 ale u ANO výslovně říká „výsledek je neutrální“. Jde o logický rozpor v hodnocení testu.

#### event_storming.md – `#ds-vs-es`, tabulka

> 4–8 pro Process Modelling

Rozpor s `#bp-online`, kde je „Process Modelling … 5–15 lidí“.

Návrh: sjednotit, nebo „4–8 (online 5–15) pro Process Modelling“.

**Ověření (potvrzeno, relevance střední):** Brandolini v *Remote EventStorming* (2020) píše, že Process Modelling „can involve 5-15 people depending on the process complexity“. Údaj platí obecně, ne jen online. Tabulka (ř. 453) i FAQ (ř. 842) uvádějí 4–8 lidí, což je s primárním zdrojem i s #bp-online v rozporu.

**Lepší oprava:** V tabulce i ve FAQ uvést pro Process Modelling 5–15 lidí (podle Brandoliniho). Číslo 4–8 ponechat jen pro Software Design, pokud ho podporuje zdroj.

#### context_mapping.md – `#acl`, „Anti-vzor: prosakující ACL“

> Doménová logika v translátoru signalizuje *Application Service* schovanou v ACL.

Doménová logika patří do domény, na Application Service ukazuje orchestrace.

Návrh: „Obchodní pravidlo v translátoru patří do domény, orchestrace do Application
Service. Vyčleňte je.“

**Ověření (potvrzeno, relevance střední):** Řádek 670: věta tvrdí, že doménová logika v translátoru signalizuje Application Service. To nesedí, protože obchodní pravidlo patří do domény a na Application Service ukazuje orchestrace. Těsně předtím citovaný Azure Architecture Center navíc obě věci rozlišuje („obchodní pravidla ani orchestraci“).

**Lepší oprava:** „Obchodní pravidlo v translátoru patří do doménového modelu, orchestrace do Application Service; ani jedno nemá zůstat schované v ACL.“ Odpovídá to registru, který CLAUDE.md předepisuje pro diagnózu.

#### context_mapping.md – `#ohs` vs. `#published-language`

> Verze v URL … je explicitní záruka, že se kontrakt nemění

v2 v ukázce existuje jen kvůli přidanému `availableStock`. Sekce 03.09 přitom říká,
že nové volitelné pole patří do v1 (tolerant reader) a nová verze přichází jen
s nekompatibilní změnou – ukázka OHS jí odporuje.

Návrh: v docblocku v2 „v2 mění význam/typ pole …“, nebo věta za ukázkou: „Přidání
pole samo o sobě v2 nevyžaduje; v ukázce slouží v2 jen k demonstraci souběhu verzí.“

**Ověření (potvrzeno, relevance střední):** Podle docblocku na ř. 744 v2 jen přidává pole `availableStock`. Sekce PL (ř. 880) ale říká, že nové nepovinné pole přibude ve v1 (tolerant reader) a nová verze vzniká jen při rozbíjející změně. Text pod ukázkou navíc tvrdí, že v1 „slibovala“ pole nemít, což toleranci neznámých polí odporuje.

**Lepší oprava:** Do docblocku v2 doplnit, že ukázka zjednodušuje a v2 slouží jen k předvedení souběhu verzí. Lepší je dát v2 skutečně rozbíjející změnu, třeba `priceCents` nahradit objektem `price`.

#### lesser_known_patterns.md – `#spec-query-kombinatory`

> Zmizí i past s názvy parametrů…

Odkazuje na „past“, kterou kapitola nikde nezavedla.

Návrh: „Odpadá i riziko kolize názvů parametrů, které hrozí při ručním
`setParameter()` v QueryBuilderu: `Criteria` si placeholdery generuje sama…“

**Ověření (potvrzeno, relevance střední):** Určitý odkaz „Zmizí i past s názvy parametrů“ (ř. 784) míří na problém, který kapitola nikde nepopsala. Varianta s QueryBuilderem je na ř. 744 jen zmíněná a kolize názvů parametrů u `setParameter()` vysvětlená není.

#### lesser_known_patterns.md – `#vztahy`, tabulka

> (např. *OrderEligibleForFreeShipping*)

Není v minulém čase – porušuje konvenci pojmenování událostí.

Návrh: *OrderQualifiedForFreeShipping* nebo *FreeShippingGranted*.

**Ověření (potvrzeno, relevance střední):** V tabulce na ř. 1574 je jako příklad události uvedeno *OrderEligibleForFreeShipping*. Není v minulém čase, což porušuje konvenci pojmenování událostí. Název navíc splývá s názvem specifikace `EligibleForFreeShipping`.

#### aggregate_design.md – `#anti-patterns` (07.12)

> Stavové přechody mají být metody vyjadřující doménový záměr (`place()`, `ship()`, `cancel()`)

`place()` je factory, ne stavový přechod.

Návrh: „(`confirm()`, `ship()`, `cancel()`)“.

**Ověření (potvrzeno, relevance střední):** Podle konvence knihy je `Order::place()` statická factory, ne stavový přechod. Agregát v kapitole má přechodovou metodu `confirm()` (ř. 540). Výčet na ř. 1447 tak s konvencí nesouhlasí.

#### implementation_in_symfony.md – `#specification-pattern`

> Plný výklad včetně implementace v PHP, kombinátorů a napojení na Doctrine na Doctrine najdete v kapitole [Specification Pattern](/mene-zname-vzory#specification).

„na Doctrine“ je dvakrát. Odkaz navíc nazývá „kapitolou“ sekci kapitoly
Doplňující taktické vzory.

Návrh: „Plný výklad včetně implementace v PHP, kombinátorů a napojení na Doctrine najdete v sekci [Specification Pattern](/mene-zname-vzory#specification) kapitoly Doplňující taktické vzory.“

**Ověření (potvrzeno, relevance střední):** Na ř. 1423–1424 je skutečně „napojení na Doctrine\nna Doctrine“ (zdvojení přes zalomení řádku). Navíc Specification Pattern je sekce kapitoly 08 „Doplňující taktické vzory“, ne samostatná kapitola.

#### implementation_in_symfony.md – FAQ „Kdy použít Doctrine Custom Type pro Value Object?“

> …ukládá jako jednoduchá hodnota v jednom sloupci: peněžní částka, e-mail, URL, vlastní identifikátor.

Věta odporuje `Money` z knihy, které má dvě hodnoty (`amountInCents`
a `currency`). To je případ pro embeddable, ne pro custom type v jednom sloupci.

Návrh: „…v jednom sloupci: e-mail, URL, vlastní identifikátor. … Pro hodnotové objekty složené z více sloupců, například `Money` s částkou a měnou, je vhodnější `embeddable` mapování.“

**Ověření (potvrzeno, relevance střední):** Money v knize má dvě složky a ddd_pain_points.md (callout u MoneyType) i aggregate_design.md výslovně doporučují pro Money #[Embedded] se dvěma sloupci. FAQ uvádějící „peněžní částku“ jako typický jednosloupcový custom type si s tím protiřečí.

**Lepší oprava:** Stačí z výčtu odstranit „peněžní částka“ a k větě o embeddable doplnit „například Money s částkou a měnou“ s odkazem na /navrh-agregatu#symfony-doctrine.

#### authorization_in_ddd.md – `#aggregate-trace-heading`, krok 5

> *Kdyby nebyl → `AccessDeniedDomainException` → HTTP 403.*

V tomto HTTP toku zastaví cizího uživatele `#[IsGranted('order.cancel', …, statusCode: 404)]`
na controlleru odpovědí 404 ještě před handlerem. Tak to očekává i e2e test.

Návrh: ve 3. kroku doplnit „Cizího uživatele už předtím zastaví `#[IsGranted(..., statusCode: 404)]` odpovědí 404.“ a v 5. kroku psát „Kdyby nebyl a příkaz přišel jiným vstupním bodem než controllerem → `AccessDeniedDomainException` → HTTP 403.“

V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** OrderController (ř. 572–573) má na cancel #[IsGranted('order.cancel', subject: 'order', statusCode: 404)] a e2e test testStrangerGetsNotFound očekává 404. V popsaném HTTP průchodu cizí uživatel na handler vůbec nedojde, takže „→ HTTP 403“ v kroku 5 popsanému toku odporuje.

#### authorization_in_ddd.md – `#voter-handler-heading`, `#aggregate-level`, callout 403 vs. 409 a `#summary`

> Obě výjimky … jsou obyčejné doménové třídy. … a aplikační vrstva každou překládá na jiný HTTP status.

Stejné tvrzení je i ve tvaru „aplikační vrstva je překládá na 409“.
`AccessDeniedDomainException` leží v `Application\Exception`, takže to není
doménová třída. Do HTTP ji překládá `DomainExceptionListener` v
`Ordering\Infrastructure\Http`, ne aplikační vrstva.

Návrh: „Obě výjimky … jsou obyčejné třídy bez závislosti na frameworku… a HTTP vrstva každou překládá na jiný status.“ Všude jinde nahradit „aplikační vrstva je překládá/mapuje“ za „HTTP vrstva je překládá/mapuje“. Totéž v docblocku `AccessDeniedDomainException`: „HTTP vrstva to překládá na 403.“

V angličtině opraveno, včetně komentáře v docblocku.

**Ověření (potvrzeno, relevance střední):** AccessDeniedDomainException leží v App\Ordering\Application\Exception (není doménová) a na HTTP status ji i 409 výjimky překládá DomainExceptionListener v App\Ordering\Infrastructure\Http, ne aplikační vrstva. Text na ř. 705–706, 718, 1070, v calloutu 403 vs. 409 i ve shrnutí tak vrstvy popisuje nepřesně, přestože kapitola na vrstvách staví.

#### authorization_in_ddd.md – `#aggregate-trace-heading`, krok 7

> v jedné transakci se uloží stav agregátu a událost `OrderCancelled` do outbox tabulky

Asynchronní `CancelOrderHandler` z kapitoly volá `flush()` a pak události
odesílá na `event.bus`. Do outboxu nezapisuje.

Návrh: „…uloží stav agregátu; s [Outbox Pattern](/outbox-pattern) se událost `OrderCancelled` zapíše v téže transakci do outbox tabulky, ukázka výše ji pro jednoduchost posílá rovnou na event bus.“

V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Asynchronní CancelOrderHandler v kapitole volá save(), flush() a pak releaseEvents() posílá na event.bus; synchronní varianta publikaci vynechává. Krok 7 popisuje zápis do outbox tabulky, který žádná ukázka v kapitole nedělá.

#### cqrs.md – `#idempotence-heading`, počet příkazů

> Obě věty v ukázce proto nesou podmínku `updated_at < :updatedAt`

Projektor má tři příkazy, upsert a dva UPDATE. Podmínka upsertu je
`order_dashboard.updated_at < excluded.updated_at`, ne `:updatedAt`.

Návrh: „Všechny tři příkazy v ukázce proto nesou podmínku na `updated_at`…“

**Ověření (potvrzeno, relevance střední):** Projektor má tři příkazy: upsert (ř. 1234 s `order_dashboard.updated_at < excluded.updated_at`) a dva UPDATE s `updated_at < :updatedAt`. „Obě věty“ a doslovná podmínka `:updatedAt` tak neodpovídají kódu. Navíc to vypadá, jako by podmínku neměl právě upsert, o kterém odstavec mluví.

#### cqrs.md – `#idempotence-heading`, seznam alternativ

> **Upsert/Merge** – … Jednoduchý, ale méně flexibilní.

Upsert je nabídnut jako alternativa, ale callout těsně před tím tvrdí, že samotný
upsert nestačí (last-write-wins). Ukázka ho navíc už používá.

Návrh: „… Jednoduchý, ale méně flexibilní a bez podmínky jde o last-write-wins (viz výše).“

**Ověření (potvrzeno, relevance střední):** Callout říká: „Samotný upsert nestačí… last-write-wins“ (ř. 1288–1289), ukázka upsert už používá, a přesto je ho seznam na ř. 1312 nabízí jako alternativu. Čtenáři to protiřečí, varování o last-write-wins by se mělo opakovat.

**Lepší oprava:** „**Upsert/Merge** – … Bez podmínky na čas/verzi jde o last-write-wins (viz výše); s podmínkou je to přístup z ukázky.“

#### cqrs.md – `#denorm-projekce-heading`, docblock projektoru

> Kanonický routing ho nechává na synchronním event.bus, takže řádek vzniká ve stejné transakci jako zápis agregátu.

Po odkomentování řádku z kapitoly 15 posílá kanonický routing z 12.05
`OrderPlacedIntegrationEvent` na `async_events`. Komentář v
`#async-example-heading` říká, že totéž dělá konfigurace ságy. Řádek pro
`OrderPlacedIntegrationEvent` se pak nezapisuje ve stejné transakci. Je to
komentář v kódu o routingu, proto se přeložil věrně.

Návrh: „Pro doménové události (`OrderShipped`, `OrderCancelled`) běží na synchronním event.bus ve stejné transakci; `OrderPlacedIntegrationEvent` po zapnutí routingu z kap. 15 přichází asynchronně přes outbox.“

**Ověření (potvrzeno, relevance střední):** Po odkomentování řádku z kap. 15 (ř. 265) jde `OrderPlacedIntegrationEvent` na `async_events`. Totéž říká komentář v #async-example-heading (ř. 1571–1573): na async_events ji směruje konfigurace ságy. Docblock „řádek vzniká ve stejné transakci jako zápis agregátu“ tak v sestaveném projektu platí jen pro OrderShipped/OrderCancelled. Celá sekce o idempotenci přitom počítá s asynchronním doručením.

#### cqrs.md – FAQ „Co je CQRS?“

> architektonický vzor, který rozděluje aplikaci na dva oddělené modely

Věta odporuje 12.02 (podle Younga CQRS funguje uvnitř jednoho systému nebo
komponenty, ne napříč celou aplikací) i doporučení po Bounded Contextech.

Návrh: „…který rozděluje model systému nebo Bounded Contextu na dva oddělené modely“

**Ověření (potvrzeno, relevance střední):** FAQ (ř. 2100) píše, že CQRS „rozděluje aplikaci na dva oddělené modely“. Sekce 12.02 (ř. 77–79) ale podle Younga výslovně říká, že CQRS popisuje něco uvnitř systému nebo komponenty, ne uspořádání celé aplikace. Jde o vnitřní rozpor v kapitole.

#### cqrs.md – FAQ „Jaký je rozdíl mezi CQS a CQRS?“

> každý s vlastními třídami, úložištěm i optimalizačním profilem

Věta odporuje tvrzení „Oddělené úložiště je volitelné“ (12.02) i mýtu o dvou
databázích.

Návrh: „každý s vlastními třídami a optimalizačním profilem, volitelně i s vlastním úložištěm“

**Ověření (potvrzeno, relevance střední):** FAQ (ř. 2102) uvádí „vlastními třídami, úložištěm i optimalizačním profilem“. Sekce 12.02 (ř. 75–76) přitom říká „Oddělené úložiště je volitelné“ a mýtus „CQRS vyžaduje dvě databáze“ (ř. 56) to vyvrací. FAQ tak opakuje přesně ten mýtus.

#### event_sourcing.md – `#domain-event-php-heading` vs. `#gdpr-event-store-heading`

> `UserRegistered` ukládá `email` a `fullName` v čitelné podobě

Nekonzistence s radou kapitoly, neopraveno. GDPR callout označuje referenční
přístup za „první volbu“ pro osobní údaje.

Návrh: k ukázce přidat větu „Pro jednoduchost nese událost e-mail a jméno přímo; v produkci by tu podle sekce GDPR a immutable Event Store byl jen identifikátor subjektu.“

**Ověření (potvrzeno, relevance střední):** Ukázka `UserRegistered` nese `email` a `fullName` v payloadu bez jakékoli výhrady. GDPR callout (ř. 2675) přitom za první volbu pro osobní údaje označuje referenční přístup, kdy událost nese jen identifikátor subjektu. Jde o didaktické zjednodušení, které chce pojmenovat, aby si rozporu čtenář nevyložil jako doporučení.

#### event_sourcing.md – `#event-store-php-heading`, odstavec za `EventStore.php`

> rebuild projekcí tak může obálky filtrovat, aniž by instancioval všechno

Text odporuje kódu. `RebuildProjectionCommand` volá `toEvent()` na každé
obálce dřív, než zkontroluje handler.

Návrh: „kód, který potřebuje jen část obálek, je tak může filtrovat, aniž by instancioval všechno.“

V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** `RebuildProjectionCommand` (ř. 1961–1966) volá `$this->serializer->toEvent($envelope)` na každou obálku, a teprve potom kontroluje, jestli handler existuje. Text na ř. 531 tvrdí, že rebuild tak může obálky filtrovat bez instanciace, a ukázka sama to nedělá.

**Lepší oprava:** Buď upravit text podle návrhu, nebo v RebuildProjectionCommand filtrovat podle `$envelope->eventType` ještě před `toEvent()`. Pak by text platil, jak je napsaný.

#### event_sourcing.md – `#pozice-projekce`

> Jde o odvozenou roli téhož záznamu. Primární je pozice.

Nejasné. Tabulka `projection_checkpoint` uvedená dál drží jen `event_id` na
projekci a žádnou pozici, takže nejde o „týž záznam“.

Návrh: „Jde o odvozenou roli checkpointu; primární je pozice. Tabulka v ukázce pozici nedrží, slouží jen k deduplikaci.“

V angličtině zmírněno.

**Ověření (potvrzeno, relevance střední):** Tabulka `projection_checkpoint` (ř. 1757–1763) drží dvojice (event_id, projection_name), tedy množinu zpracovaných událostí. Pozici ve streamu nedrží. Věta „odvozená role téhož záznamu“ (ř. 1463) tak tvrdí, že jde o jeden záznam, což ukázka neodpovídá, a čtenáře to mate.

#### event_sourcing.md – `#multi-version-heading`

> Repozitář … rozhodne podle sloupce schema_version, který stream číst.

Nelogické. `schema_version` patří ke každé události a stream nevybírá. Věta
„teprve ta ho převede na nový tvar“ také neplatí, protože append-only store
stávající události nepřevádí.

Návrh: „Repozitář při rekonstrukci agregátu podle sloupce `schema_version` rozhodne, jak kterou událost přečíst. … Stávající streamy si ponechají události ve v1; od další doménové operace na agregátu pokračuje stream v novém tvaru (lazy migration).“

V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** `schema_version` je sloupec každé události (EventEnvelope, ř. 574), ne výběr streamu, takže „rozhodne, který stream číst“ (ř. 2561–2562) nedává smysl. V append-only store doménová operace stávající v1 události nepřevede, jen připíše nové ve v2. „Teprve ta ho převede na nový tvar“ je proto zavádějící.

#### event_sourcing.md – `#archivation-heading`

> Pokud agregát potřebuje plný replay, operátor jej explicitně obnoví ze snapshotu

Nelogické. Obnova ze snapshotu z definice není plný replay.

Návrh: „Pokud agregát potřebuje historii sahající do cold tieru, operátor jej explicitně obnoví ze snapshotu novějšího, než je hranice cold tieru.“

V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Ř. 2649–2650: „Pokud agregát potřebuje plný replay, operátor jej explicitně obnoví ze snapshotu“. Obnova ze snapshotu plný replay z definice nahrazuje, takže věta protiřečí sama sobě. Smysl je, že snapshot novější než hranice cold tieru umožní hydrataci bez čtení cold tieru.

#### event_sourcing.md – `#schema-strategie-heading`

> Weak schema – volné JSON a ad hoc upcastery

Možná věcná nepřesnost, přeloženo věrně. V Youngově knize je „weak schema“
hlavně tolerantní mapování: chybějící nebo nadbytečná pole dostanou výchozí
hodnoty, takže mnoho změn upcaster nepotřebuje.

Návrh: „Weak schema – deserializace toleruje chybějící a nadbytečná pole (doplní výchozí hodnoty), takže přidání pole upcaster nepotřebuje; …“ Nejdřív ověřit zdroj.

**Ověření (potvrzeno, relevance střední):** Young ve „Versioning in an Event Sourced System“ (kapitola Weak Schema) popisuje weak schema jako tolerantní mapování JSON na objekt. Shodná pole se zkopírují, chybějící zůstanou nevyplněná a nadbytečná se ignorují, čímž odpadá mnoho upcastingu. Definice v knize (ř. 2508: „volný JSON… Upcastery transformují data ad hoc“) tento hlavní rys vynechává a weak schema s upcastery spojuje, což je nepřesné.

**Lepší oprava:** „Weak schema – payload se na třídu události mapuje tolerantně: shodná pole se zkopírují, chybějící zůstanou nevyplněná (nebo dostanou výchozí hodnotu), nadbytečná se ignorují. Přidání nebo odebrání nepovinného pole tak upcaster nepotřebuje; …“ U Younga chybějící pole zůstávají nevyplněná, výchozí hodnota je volba implementace.

#### sagas.md – `#perzistence-stavu`

> Ví tedy, že proces čekal na platbu (`AwaitingPayment`), a neztratil kontext.

`save()` běží před dispatchem, takže po pádu za uložením je stav už
`AwaitingStockReservation`. Věta platí jen pro pád před uložením.

Návrh: „Spadl-li worker před uložením stavu, ví tedy, že proces čekal na platbu…“

**Ověření (potvrzeno, relevance střední):** V onPaymentSucceeded() běží save() se stavem AwaitingStockReservation před oběma dispatchi. Odstavec mluví o pádu před potvrzením (ack) zprávy, takže stav už mohl být uložený. Následující odstavec navíc mluví o tom, že redelivery „provede přechod i ReserveStock podruhé“, a to dává smysl jen u pádu po uložení. Věta „ví, že proces čekal na platbu“ tak platí jen pro pád před save().

**Lepší oprava:** Oba případy rozlišit: „Spadl-li worker před uložením, sága je pořád v AwaitingPayment; spadl-li po něm, je už v AwaitingStockReservation. V obou případech se kontext neztratí.“

#### sagas.md – `#semantic-lock-heading`

> PHP: Semantic lock přes stav *_PENDING

Kód sám říká „Příznak vedle stavu, ne nový stav“.

Návrh: „PHP: Semantic lock jako příznak místo stavu *_PENDING“

**Ověření (potvrzeno, relevance střední):** Nadpis i úvodní próza (ř. 1906: „nese stav s příznakem *_PENDING“) slibují stav *_PENDING. Kód pod nadpisem výslovně říká „Příznak vedle stavu, ne nový stav“ a používá bool $sagaInProgress. Kotva se nemění, opravit stačí text nadpisu.

**Lepší oprava:** Nadpis upravit podle návrhu. Odpovídajícím způsobem přeformulovat i větu v ř. 1906, např. „záznam nese příznak, že na něm pracuje sága (u Richardsona stav *_PENDING)“.

#### sagas.md – `#distributed-deadlock-heading`

> Když kompenzace vyvolá storno objednávky a zároveň zrušení refundu, čekají ságy jedna na druhou

Příklad cyklu je nejasný. Neříká, která sága čeká na kterou událost, kterou ta
druhá nikdy nevydá. Přeloženo doslova.

Návrh: přepsat s výslovným cyklem, např. „`OrderProcess` čeká na `RefundSucceeded`, který `RefundProcess` vydá až po `OrderCancelled`; storno přitom čeká na dokončení `OrderProcess`.“

**Ověření (potvrzeno, relevance střední):** Ř. 1851–1854: OrderProcess čeká na PaymentSucceeded a RefundProcess na OrderCancelled. Z toho cyklus nevzniká. Formulace „kompenzace vyvolá storno a zároveň zrušení refundu“ neříká, kdo co nikdy nevydá, takže příklad cyklického deadlocku neukazuje.

**Lepší oprava:** Popsat cyklus výslovně, např.: „OrderProcess v kompenzaci čeká na RefundSucceeded. RefundProcess ho vydá až po OrderCancelled, a tu OrderProcess pošle teprve po dokončení kompenzace. Každá sága čeká na událost, kterou vydá až ta druhá.“ Navržená formulace („storno přitom čeká…“) cyklus pořád neuzavírá jasně.

#### sagas.md – `#parallel-steps-heading`, kód

> `onPaymentSucceeded()`

Jde o kód, neopraveno v žádném jazyce, jen nahlášeno. Paralelní
`onPaymentSucceeded()` nezapisuje `payment_charged` ani `transactionId`, takže
pozdější kompenzace platbu nevrátí. Žádná z metod také nemá guard `isTerminal()`.

Návrh: přidat do ukázky komentář, např. „výřez vynechává zápis `payment_charged`/`transactionId` a guard terminálního stavu z 14.05“, nebo obojí doplnit do kódu v obou jazycích a v repozitáři ukázek.

**Ověření (potvrzeno, relevance střední):** Paralelní onPaymentSucceeded() (ř. 2580–2595) neukládá transactionId ani 'payment_charged' do completedSteps. Nemá ani guard isTerminal() a vypouští MarkOrderPaid, které kanonická verze ze 14.05 má. Kompenzace podle completedSteps by pak platbu nevrátila. Výřez tak tiše zahazuje chování, které kapitola předtím zdůvodňuje.

**Lepší oprava:** Doplnit do výřezu komentář, že zachovává guard, MarkOrderPaid i zápis transactionId/payment_charged ze 14.05. Nebo tyto řádky přímo doplnit, aby čtenář nezkopíroval regresi.

#### sagas.md – `#saga-unit-test-heading`, kód

> `testPaymentFailedCancelsOrder`

Kód, neopraveno. Test kontroluje jen stav `Failed` a nikdy neověřuje, že byl
odeslán `CancelOrder`, takže název slibuje víc, než test ověřuje.

Návrh: přidat `assertInstanceOf(CancelOrder::class, …)`, nebo test přejmenovat na `testPaymentFailedFailsSaga`.

**Ověření (potvrzeno, relevance střední):** testPaymentFailedCancelsOrder (ř. 2943–2957) vynuluje dispatchedCommands, ale ověří jen stav Failed. Nikde nekontroluje, že odešel CancelOrder, takže název slibuje víc, než test ověřuje.

**Lepší oprava:** Doplnit aserci, např. `self::assertInstanceOf(CancelOrder::class, $this->steps()[0] ?? null);`. Přejmenování testu je slabší varianta, protože odeslání CancelOrder je podstatná část chování.

#### outbox_pattern.md – `#inbox-retention-heading`

> Horní hranici retence určuje doba, po kterou může broker zprávu ještě doručit: maximální TTL zprávy plus nejdelší retry okno relay procesu.

Stejný odstavec říká, že kratší retence „otevře díru“. Ta doba je tedy minimum,
ne horní hranice.

Návrh: „Minimální retenci určuje doba, po kterou může broker zprávu ještě doručit: …“

**Ověření (potvrzeno, relevance střední):** Odstavec si protiřečí. Součet TTL a retry okna nazývá „horní hranicí“, ale hned doporučuje 30 dní „bezpečně nad“ touto hodnotou a varuje, že kratší retence „otevře díru“. Tím pádem jde o minimum.

**Lepší oprava:** „Minimální retenci určuje doba, po kterou může broker zprávu ještě doručit: … Řádek starší než tento součet už nemá co deduplikovat, delší retence tedy jen zabírá místo.“

#### outbox_pattern.md – frontmatter `meta_description`

> … konec dual-write problému. Podle Pata Hellanda.

Text kapitoly připisuje katalogovou definici vzoru Richardsonovi a Helland slovo
outbox nepoužívá.

Návrh: „Podle Pata Hellanda a Chrise Richardsona.“

**Ověření (potvrzeno, relevance střední):** Text kapitoly (ř. 32–34 a 113–120) výslovně říká, že katalogovou definici, tabulku i relay popsal Richardson a že slovo outbox u Hellanda nepadne. Meta description připisuje vzor jen Hellandovi, a ve vyhledávání tak čtenáře uvádí v omyl.

#### outbox_pattern.md – FAQ „Musím použít UUID/ULID…“

> Klient ho může vygenerovat předem a poslat jako event_id v Idempotency-Key headeru.

Věta slévá `event_id` (integrační událost v outboxu) s hlavičkou
`Idempotency-Key` (HTTP API). Podle kapitoly navíc ID outbox řádku deduplikaci
nenese.

Návrh: „Klient ho může vygenerovat předem a poslat například jako hodnotu hlavičky Idempotency-Key.“

**Ověření (potvrzeno, relevance střední):** Věta slévá dvě vrstvy, které kapitola jinde pečlivě odděluje: event_id integrační události (outbox/inbox) a hlavičku Idempotency-Key na HTTP hranici (#idempotency-api). Klient negeneruje event_id outboxové zprávy, takže formulace „event_id v Idempotency-Key headeru“ je zavádějící.

#### performance_aspects.md – `#profiling`

> …čtyři vrstvy nástrojů: vývojový profiler, produkční profiling, programatický logger SQL dotazů a komponenta Stopwatch.

Slíbený nástroj nemá sekci: Stopwatch nedostal žádnou sekci ani ukázku.
„Logger SQL dotazů“ je ve skutečnosti middleware pro počítání dotazů.

Návrh: doplnit krátkou podsekci se Stopwatch (např. měření běhu projektoru), nebo ho z výčtu vypustit. „Programatický logger SQL dotazů“ nahradit „middleware pro počítání SQL dotazů“.

**Ověření (potvrzeno, relevance střední):** Úvod 16.10 (ř. 1385) slibuje čtyři vrstvy nástrojů včetně komponenty Stopwatch. Ta se v kapitole objevuje jen v tomto výčtu, bez sekce i bez ukázky. Výraz „programatický logger SQL dotazů“ je nepřesný: kapitola ukazuje QueryCountingMiddleware, tedy počítání dotazů.

**Lepší oprava:** Pokud se nepřidává podsekce, výčet zúžit na tři vrstvy: „vývojový profiler, produkční profiling a middleware pro počítání SQL dotazů“.

#### testing_ddd.md – `#testovani-domain-events`

> Druhý test hlídá pravidlo, které stavově ukládaný agregát nemá jak porušit.

Tvrzení neplatí: i stavově ukládaný agregát, který používá `record()`, může nechat událost v bufferu. Skutečný rozdíl je v tom, že v event sourcingu jsou události samotný stav.

Návrh: „Druhý test hlídá pravidlo, které u event-sourced agregátu váží víc než u stavově ukládaného: neúspěšná operace nesmí nechat v bufferu událost. Události jsou zde samotný stav.“
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Věta na ř. 622 tvrdí, že stavově ukládaný agregát pravidlo „neúspěšná operace nesmí nechat v bufferu událost“ porušit nemůže. Agregát s `record()`/`releaseEvents()`, který kniha používá všude, ho ale poruší úplně stejně: když `record()` proběhne před kontrolou invariantu, událost v bufferu zůstane a odejde do outboxu. Rozdíl je jen ve váze, protože v event sourcingu je událost samotným stavem.

**Lepší oprava:** „Druhý test hlídá pravidlo, které u event-sourced agregátu váží víc než u stavově ukládaného: neúspěšná operace nesmí nechat v bufferu událost. Událost je zde samotný stav.“ (Tím se zároveň vyhneme opakování podmětu „události“.)

#### testing_ddd.md – `#pokryti-a-best-practices`, sady v `phpunit.dist.xml`

> `tests/UserManagement/Registration/Command/RegisterUserHandlerTest.php`

Test z 17.04 nespadá do žádné ze čtyř sad. PHPUnit by ho tiše přeskočil, před čímž varuje komentář v témže XML.

Návrh: přidat `<directory>tests/*/*/Command</directory>` do sady Application, nebo test přesunout pod `tests/UserManagement/Application/`.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance střední):** Sady v `phpunit.dist.xml` pokrývají `tests/*/Domain`, `tests/*/Application`, `tests/*/Infrastructure`, `tests/*/Functional` a `tests/*/*/Controller`. Test `tests/UserManagement/Registration/Command/RegisterUserHandlerTest.php` (ř. 736, stejná cesta i v cqrs.md:1811) do žádné z nich nespadne a PHPUnit ho tiše vynechá. Před přesně tímhle varuje komentář v témže XML.

**Lepší oprava:** Do sady Application doplnit `<directory>tests/*/*/Command</directory>` s komentářem o feature slice, stejně jako u `Controller`. Test nepřesouvat: cqrs.md i implementation_in_symfony.md používají slice `Registration/Command`, přesun by ho s nimi rozešel.

#### testing_ddd.md – `#testovani-asynchronnich-toku`, FQCN příkazu

> `App\UserManagement\Application\Message\SendWelcomeEmail`

Handler je v `Application\MessageHandler`. Konvence knihy ukládá zprávy command busu do `…\Application\Command\…`.

Návrh: `App\UserManagement\Application\Command\SendWelcomeEmail` a handler vedle něj.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance střední):** `SendWelcomeEmail` jde na `command.bus` (ř. 1335), přesto leží v `App\UserManagement\Application\Message` a handler v `Application\MessageHandler`. Konvence knihy ukládá zprávy command busu do `…\Application\Command\…` a jinde v knize se tato třída nevyskytuje, takže sjednocení nic dalšího nerozbije.

**Lepší oprava:** Změnit FQCN na `App\UserManagement\Application\Command\SendWelcomeEmail` a handler na `…\Application\Command\SendWelcomeEmailHandler`. Změnu je potřeba udělat najednou v routovacím řádku (ř. 1336), v `use` obou funkčních testů (ř. 1356, 1420) i v testu idempotence (ř. 1473–1474).

#### migration_from_crud.md – `#strangler-struktura-heading` vs. `#command-extraction-heading`

> `UserManagement/Application/Command/RegisterUser.php` vs. `src/UserManagement/Registration/Command/`

Strom ukazuje jedno umístění příkazu, ukázka CQRS druhé. Konvence knihy předepisuje `…\Application\Command\…`.

Návrh: sjednotit strom i ukázku na `UserManagement/Application/Command/` (nebo ve stromu uvést `Registration/Command/`) podle repozitáře ukázek.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance střední):** Strom na ř. 154–156 ukazuje `UserManagement/Application/Command/RegisterUser.php`, ukázka na ř. 1105–1124 ale `src/UserManagement/Registration/Command/`. Tutéž cestu `Registration/Command` používají cqrs.md i implementation_in_symfony.md, takže si kapitola odporuje sama.

**Lepší oprava:** Upravit strom na `Registration/Command/` (feature slice), nikoli ukázku: cqrs.md uvádí `RegisterUser.php` jako „týž soubor jako v kap. 10“ s namespace `Registration\Command`, přesun ukázky by tu vazbu rozbil.

#### migration_from_crud.md – `#datova-migrace-strangler-heading`

> nový běží navíc a jeho chyba nesmí shodit požadavek

Možný rozpor s větou „Dual-write zde znamená zápis do dvou datových modelů v jedné databázové transakci“. V jedné transakci selhání nového zápisu stáhne celý požadavek, pokud se neizoluje.

Návrh: doplnit „…chyba nového zápisu se izoluje (např. savepointem), aby nestrhla celou transakci“.
V angličtině přeloženo tak, jak je.

**Ověření (potvrzeno, relevance střední):** Ř. 203 říká, že chyba nového zápisu „nesmí shodit požadavek“. Ř. 208–209 ale definuje dual-write jako zápis v jedné transakci, „která buď proběhne celá, nebo vůbec“. V jedné transakci selhání druhého zápisu bez izolace (savepoint) celou transakci stáhne a v Doctrine navíc zavře EntityManager. Obě věty si tak odporují.

#### ddd_pain_points.md – `#c2-stavy`, blok kódu

> `public function __construct(` u `Order`

Kanonický `Order` (A5 v téže kapitole) má privátní konstruktor a vzniká jen přes `place()`. Veřejný konstruktor je proti konvenci.

Návrh: změnit na `private function __construct(` a v komentáři ponechat poznámku, že továrnu `place()` výřez vynechává.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance střední):** Výřez v C2 (ř. 831) má public function __construct, kanonický Order v A5 téže kapitoly (ř. 356) má konstruktor private a vzniká přes place(). Veřejný konstruktor dovolí vytvořit objednávku bez události OrderPlaced, což je proti konvenci knihy. Komentář výřezu přitom sám uvádí, že továrnu place() vynechává.

#### ddd_pain_points.md – `#c3-acl`, `StripePaymentGateway::refund()`

> `/** @throws RefundFailedException */` na portu

Adaptér nechytá výjimky Stripe a nepřekládá je na `RefundFailedException`, takže výjimka Stripe protéká skrz ACL.

Návrh: obalit volání `refunds->create()` do `try/catch (\Stripe\Exception\ApiErrorException $e)` a vyhodit `RefundFailedException`, nebo v textu přiznat, že výřez překlad chyb u refundu vynechává.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance střední):** Port deklaruje @throws RefundFailedException, ale StripePaymentGateway::refund() volá $this->stripe->refunds->create() bez try/catch. Výjimky Stripe tak protékají přes ACL, a ukázka tím jde proti vlastní tezi. Totéž v menší míře platí pro charge(), který chytá jen CardException.

**Lepší oprava:** V refund() chytat \Stripe\Exception\ApiErrorException a vyhodit RefundFailedException s previous. V charge() zvážit totéž pro ApiErrorException, nejen pro CardException.

#### ddd_pain_points.md – `#d1-form` / `#d2-api-platform`

> `items: array_map(fn($i) => new OrderItemDto(...), $data->items)` (D1) vs. `items: $data->items` (D2)

Stejná varianta `PlaceOrder` dostává `items` ve dvou různých tvarech. D1 navíc používá variantu `PlaceOrder` s `orderId`, kterou zavádí až D2.

Návrh: sjednotit tvar položek (buď `OrderItemDto` v obou, nebo pole s phpdoc `list<array{productId: string, quantity: int}>`) a v D1 odkázat na variantu `PlaceOrder` z D2.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance střední):** D1 (ř. 1020–1027) volá new PlaceOrder(orderId:, customerId:, items: array_map(... new OrderItemDto ...)). Variantu s orderId ale zavádí až D2 a ta má items: $data->items jako holé pole. Tvar položek se tak liší a D1 používá variantu, kterou čtenář ještě nezná.

#### anti_patterns.md – `#anemicky-domenovy-model`

> Fowler sám uznal, že argument čistotou OOP nestačí, a připojil druhý, nákladový

Věta Fowlerovi přisuzuje víc, než řekl. Neříká, že argument OOP nestačí, jen přidává druhý, nákladový.

Návrh: „K argumentu čistotou OOP připojil Fowler druhý, nákladový“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Fowler v AnemicDomainModel (2003) označuje rozpor s OOP za „fundamental horror“ a k němu přidává argument, že anémický model nese náklady doménového modelu bez jeho přínosů. Nikde neuznává, že argument čistotou OOP nestačí. Věta mu tedy přisuzuje tvrzení, které nevyslovil.

#### anti_patterns.md – `#ubiq-spravne-heading` a `#ubiq-mapa-heading`

> Pojistné plnění → Claim

Mapování je nepřesné. „Pojistné plnění“ je výplata pojišťovny, kdežto claim je žádost pojištěnce (nárok, hlášení škody).

Návrh: „Nárok na pojistné plnění (hlášení škody) → Claim“.
V angličtině vykresleno jako „Insurance claim“.

**Ověření (potvrzeno, relevance střední):** „Pojistné plnění“ je výplata pojišťovny. Claim je nárok nebo hlášení škody, které podává pojištěnec, a přesně tak ho modeluje kód: PolicyHolder::fileClaimFor() → Claim::open(). V kapitole, jejímž tématem je přesnost Ubiquitous Language, je to nepřesné mapování (ř. 1161 i glosář na ř. 1224).

#### when_not_to_use_ddd.md – `#small-team` a `#unclear-domain`

> V bodě 7 experti existují, ale doména samotná je nejasná a nikdo neví, co modelovat.

Sekce si odporují. Bod 7 se jmenuje „experti nejsou k dispozici“ a říká „Doménový expert buď neexistuje, nebo nemá čas spolupracovat“.

Návrh: „V bodě 7 nechybí jen experti: nejasná je doména sama a nikdo neví, co modelovat.“
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Sekce 22.04 (ř. 230) tvrdí „V bodě 7 experti existují“, ale nadpis bodu 7 je „experti nejsou k dispozici“ a jeho text říká „Doménový expert buď neexistuje, nebo nemá čas spolupracovat“ a „nikdo nechápe, ani potenciální experti“. Jde o skutečný vnitřní rozpor.

**Lepší oprava:** „V bodě 7 je hlavní problém jinde: nejasná je doména sama a nikdo neví, co modelovat, ani potenciální experti.“

#### practical_examples.md – `#workery` (úvod instalace těsně před ním), odstavec o balíčcích

> `twig-bundle` a `form` potřebují kontrolery, které vracejí HTML.

Závislost je obrácená: kontrolery potřebují balíčky, ne naopak.

Návrh: „Kontrolery, které vracejí HTML, potřebují `twig-bundle` a `form`.“
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Ve větě „`twig-bundle` a `form` potřebují kontrolery, které vracejí HTML“ má „kontrolery“ stejný tvar v 1. i 4. pádě. Při běžném slovosledu SVO se tak věta čte obráceně: balíčky potřebují kontrolery. Navržený přeslovosled dvojznačnost odstraňuje.

#### practical_examples.md – `#user-mgmt-structure`

> `ValueObject/UserId.php, Email.php, HashedPassword.php`

Řádek `ValueObject/` ve stromu neuvádí `UserName`, který agregát `User` i následující text používají.

Návrh: `ValueObject/UserId.php, UserName.php, Email.php, HashedPassword.php`
V angličtině opraveno (jde o výpis adresáře, ne PHP, počet řádků zůstal).

**Ověření (potvrzeno, relevance střední):** Řádek 522 stromu uvádí „ValueObject/UserId.php, Email.php, HashedPassword.php“. Agregát User přitom používá UserName (ř. 542, 549, 558, 599) a text na ř. 569 ho výslovně jmenuje mezi hodnotovými objekty.

#### practical_examples.md – FAQ „Lze strukturu z těchto příkladů přímo převzít…“

> chybí jim autentizace, autorizace

Odporuje sekci 23.03, která obsahuje Authentication slice i integraci Security.

Návrh: „chybí jim úplná autentizace a autorizace“.
V angličtině opraveno („complete authentication and authorization“).

**Ověření (potvrzeno, relevance střední):** FAQ tvrdí, že ukázkám „chybí autentizace, autorizace“. Sekce 23.03 přitom má slice Authentication/Controller a agregát User implementuje UserInterface a PasswordAuthenticatedUserInterface pro Symfony Security. Tvrzení o autentizaci je tedy v rozporu s textem.

#### practical_examples.md – `#add-item-handler`

> `ProductRepository` ve struktuře projektu výše nefiguruje záměrně: v Cart kontextu existuje jen jako rozhraní (port)

Pokud port žije v kontextu Cart, patří do stromu pod `Cart/Domain/Repository/`. Vynechání nevysvětluje to, odkud je implementace.

Návrh: přidat `ProductRepository.php` do stromu vedle `CartRepository.php`, nebo přeformulovat na „implementaci ve struktuře záměrně nemá – dodává ji kontext Catalog“.
V angličtině neopraveno, věta přeložena tak, jak je.

**Ověření (potvrzeno, relevance střední):** Zdůvodnění je nelogické: CartRepository je také jen rozhraní (port) a ve stromu pod Cart/Domain/Repository/ je. Pokud rozhraní ProductRepository žije v kontextu Cart, mělo by být ve stromu vedle něj. Chybí jen implementace z kontextu Catalog.

**Lepší oprava:** Doplnit do stromu `Repository/CartRepository.php, ProductRepository.php` a větu změnit na: „Rozhraní `ProductRepository` je v Cart kontextu jen jako port; implementaci ve struktuře záměrně nemá, dodává ji kontext Catalog, který ukázka vynechává.“

#### case_study.md – `#architecture`, poslední odstavec

> Konkrétní ukázka projekce, která naslouchá událostem ze tří kontextů

`ProjectListProjection` zpracovává události jen ze dvou kontextů, ProjectManagement a TaskManagement.

Návrh: „…která naslouchá událostem ze dvou kontextů (ProjectManagement a TaskManagement)…“
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** ProjectListProjection importuje a zpracovává jen ProjectCreated, MemberAdded, MemberRemoved (ProjectManagement) a TaskCreated (TaskManagement). Jde tedy o dva kontexty, ne tři.

#### case_study.md – `#co-neukazuje-heading`

> `save()`, `findById()`, `findByMemberId()`, `all()`

Callout tvrdí, že rozhraní repozitáře lze odvodit z volajícího kódu, žádný ukázaný kód ale `findById()` nevolá. `AssignTaskHandler` volá `$this->taskRepository->get($taskId)`.

Návrh: „`save()`, `get()`, `findByMemberId()`, `all()`“.
V angličtině opraveno (jen próza).

**Ověření (potvrzeno, relevance střední):** Callout tvrdí, že rozhraní repozitářů jde odvodit z volajícího kódu, a uvádí findById(). Ukázaný kód ale volá taskRepository->get($taskId) (ř. 1153), save() a findByMemberId(). findById() nevolá nikde.

#### case_study.md – `#trade-off-sync-acl-heading`

> Synchronní ACL přes port vs. asynchronní reakce na event

Nadpis i poučení 10 („synchronní ACL přes port“) odporují sekci `#architecture`, která výslovně říká „Hranici … drží port, ne Anti-Corruption Layer“ a že „ACL“ jen pojmenovává cílový stav.

Návrh: nadpis „Synchronní ověření přes port vs. asynchronní reakce na event“, poučení 10 „synchronní ověření přes port“.
V angličtině opraveno, kotva se nemění.

**Ověření (potvrzeno, relevance střední):** Sekce #architecture (ř. 215–222) výslovně říká „Hranici … drží port, ne Anti-Corruption Layer“ a že „ACL“ v diagramu je jen cílový stav. Nadpis rozhodnutí 3 i poučení 10 přesto mluví o „synchronním ACL přes port“. Kotva trade-off-sync-acl-heading může zůstat.

#### ddd_ai.md – `#ubiquitous-language`

> Fine-tuning navíc dělá levný model levnějším a rychlejším.

Věta nedává smysl a neodpovídá tomu, co uvádí InfoQ. Evans říká, že fine-tuning dělá levný model levnějším a rychlejším než drahý.

Návrh: „Doladěný levný model je navíc levnější a rychlejší než drahý univerzální.“
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** InfoQ doslova uvádí „fine-tuning makes an inexpensive model cheaper and faster than an expensive model“. Česká věta (ř. 41–42) vypouští srovnání s drahým modelem, a tím ztrácí smysl.

**Lepší oprava:** „Doladěný levný model je navíc levnější a rychlejší než drahý model.“ (InfoQ mluví o drahém modelu, ne o „univerzálním“)

#### ddd_ai.md – `#llm-jako-komponenta` vs. `#zdroje`

> aplikace Domain Navigator

Tělo kapitoly říká, že název Domain Navigator se objevuje až v textu z ledna 2026, položka zdrojů k článku ze srpna 2025 ale píše „aplikace Domain Navigator“.

Návrh: „Evansův vlastní text: aplikace (později pojmenovaná Domain Navigator) a rozlišení…“
V angličtině opraveno.

**Ověření (potvrzeno, relevance střední):** Článek ze srpna 2025 (24. 8. 2025) název Domain Navigator neobsahuje. Tělo kapitoly (ř. 260–261) to samo říká, položka zdrojů (ř. 476) si tedy odporuje.

#### ddd_ai.md – FAQ 1

> Proč AI nástroje generují lepší kód v projektech s Ubiquitous Language?

Otázka bere jako fakt něco, co odpověď sama označuje za nezměřené.

Návrh: „Proč by AI nástroje měly generovat lepší kód v projektech s Ubiquitous Language?“
V angličtině opraveno („Why would AI tools…“).

**Ověření (potvrzeno, relevance střední):** Odpověď hned začíná „Kontrolovaná měření k tomu zatím chybějí“, otázka přitom účinek předpokládá jako fakt. Jde o logický rozpor uvnitř FAQ, které jde i do strukturovaných dat.

### Relevance: nízká

#### basic_concepts.md – `#aggregates`, `Order::totalAmount()`

> `throw EmptyOrderException::cannotBePlaced();`

Výpočet součtu není „umístění“ objednávky, zpráva výjimky volajícího mate.

Návrh: vlastní factory výjimky, např. `EmptyOrderException::hasNoTotal()`, nebo
`totalAmount()` s parametrem měny, který vrátí `Money::zero()`. Při změně
upravit i výčet factory metod v `/implementace-v-symfony#custom-exception-heading`.

**Ověření (potvrzeno, relevance nízká):** `totalAmount()` vyhazuje `EmptyOrderException::cannotBePlaced()`, ačkoli `place()` prázdnou objednávku povoluje, takže název továrny matoucí je. Samotná hláška „Order must contain at least one item.“ (implementation_in_symfony.md ř. 1606) ale volajícího nemate. Stejný vzor je i v aggregate_design.md, anti_patterns.md a event_storming.md, kde `cannotBePlaced` v `placePhysical()` dává smysl.

**Lepší oprava:** Pro `totalAmount()` doplnit vlastní továrnu (např. `hasNoItems()`) do výčtu v implementation_in_symfony.md a změnu provést ve všech kapitolách, kde `totalAmount()` tento kód opakuje (basic_concepts, aggregate_design, anti_patterns, event_storming). `cannotBePlaced` ponechat pro `place*()` v lesser_known_patterns.

#### team_topologies.md – 05.01, nadpis bez kotvy

> ### Tři případy z praxe

Jediný nadpis sekce v kapitole bez kotvy.

Návrh: doplnit `{#tri-pripady}` (nová kotva, žádnou existující nemění) a stejnou
kotvu přidat do anglické verze.

**Ověření (potvrzeno, relevance nízká):** „### Tři případy z praxe“ (ř. 60) je jediný nadpis kapitoly bez explicitní kotvy (nadpisy `## 1.` atd. na ř. 543+ jsou uvnitř bloku kódu). CLAUDE.md vyžaduje u nadpisů explicitní kotvy. Doplnění novou kotvou nic nerozbije.

#### team_topologies.md – `#cognitive-load-rubric`

> Vysoké body 1+2 znamenají… Vysoké body 3+4… Vysoký bod 5…

„Body“ se čte jako skóre i jako položky.

Návrh: „Vysoké skóre u bodů 1+2 znamená…“, obdobně u 3+4 a 5.

**Ověření (potvrzeno, relevance nízká):** „Vysoké body 1+2 znamenají…“ se dá číst jako „body“ ve smyslu skóre i ve smyslu položek rubriky. Šablona přitom pracuje se „Skóre 1–5“ a „Průměr 1+2“. Jde o drobnou nejednoznačnost.

**Lepší oprava:** „Vysoký průměr u položek 1+2 znamená…“, protože šablona v Vyhodnocení počítá průměry.

#### team_topologies.md – `#facilitating`

> Facilitating, který trvá rok a déle, se z definice mění v Center of Excellence.

Tabulka kapitoly definuje CoE rolí schvalovatele, ne délkou; „z definice“ přehání.

Návrh: „…se fakticky mění v Center of Excellence.“

**Ověření (potvrzeno, relevance nízká):** Anti-vzor #antivzor-coe definuje CoE jako permanentní útvar se schvalovací pravomocí, ne délkou trvání. Dlouhý Facilitating sice ztrácí časové omezení, schvalovací roli ale nezíská „z definice“. Formulace přehání.

#### team_topologies.md – `#westrum`, tabulka

> Sdílení informací | Skryto | Ignorováno | Aktivně podporováno

Westrum takový řádek nemá (jeho řádky: messengers, responsibilities, bridging,
failure, novelty). Volná parafráze.

Návrh: „Posel špatných zpráv | Trestán | Přehlížen | Vítán“, nebo tabulku označit
jako zjednodušení.

**Ověření (potvrzeno, relevance nízká):** Westrumova typologie (2004) má řádky: cooperation, messengers (shot/neglected/trained), responsibilities, bridging, failure (scapegoating/justice/inquiry), novelty (crushed/leads to problems/implemented). Řádek „Sdílení informací | Skryto | Ignorováno | Aktivně podporováno“ v ní není. Je to volné shrnutí podané jako součást Westrumovy tabulky, i když ostatní řádky odpovídají.

**Lepší oprava:** „Poslové špatných zpráv | Umlčeni | Přehlíženi | Vítáni (trénováni)“, což odpovídá Westrumovu „shot / neglected / trained“.

#### subdomains.md – `#summary`, bod 1

> Core Domain je vzácné, ne jediné

Neshoda rodu.

Návrh: „Core Domain je vzácná, ne jediná“ (nebo „Core je vzácné, ne jediné“).

**Ověření (potvrzeno, relevance nízká):** „Core Domain je vzácné, ne jediné“ neshoduje rod s termínem Core Domain (doména, ženský rod). Jinde kapitola s neutrem „Core je…“ pracuje správně, protože tam samotné „Core“ stojí bez „Domain“.

#### subdomains.md – `#dvs-template`, ukázka

> Recommendation BC (cross-context, čte z Pricing eventy)

Krkolomný slovosled.

Návrh: „čte eventy z Pricing“.

**Ověření (potvrzeno, relevance nízká):** „čte z Pricing eventy“ má krkolomný slovosled, i když je uvnitř markdownové šablony DVS. Jde o kosmetickou úpravu.

#### subdomains.md – `#symfony-implications`, adresářový strom

Core/Pricing obsahuje `Application/Handler/UpdatePriceHandler.php` i
`Infrastructure/Symfony/PricingMessageHandler.php` – vypadá to jako dva handlery
pro stejnou práci.

Návrh: `PricingMessageHandler.php` vypustit, nebo okomentovat („přijímá
integrační zprávy“).

**Ověření (potvrzeno, relevance nízká):** Ve stromu Core/Pricing stojí vedle sebe `Application/Handler/UpdatePriceHandler.php` a `Infrastructure/Symfony/PricingMessageHandler.php` a text roli druhého souboru nevysvětluje. Kniha jinde používá aplikační handlery přímo jako Messenger handlery, takže to vypadá jako duplicita.

**Lepší oprava:** Soubor přejmenovat a okomentovat podle role, např. `Infrastructure/Messaging/CatalogEventsSubscriber.php  (přijímá integrační zprávy jiných BC)`, nebo ho vypustit.

#### event_storming.md – `#dl-mapping`, `totalAmount()`

Vyhazuje `EmptyOrderException::cannotBePlaced()`, ale `Order::place()` prázdnou
objednávku povoluje – název výjimky tvrdí něco, co neplatí. Stejný nález jako
u basic_concepts.md `#aggregates`.

Návrh: `EmptyOrderException::hasNoTotal()`, nebo vracet `Money::zero()`.

**Ověření (potvrzeno, relevance nízká):** Stejný nález jako E002: `place()` v event_storming.md nebere položky a prázdnou objednávku povoluje, `totalAmount()` přitom hlásí `cannotBePlaced()`. Hláška sama je neutrální, matoucí je jméno továrny. Opravit by se mělo jednotně ve všech kapitolách.

#### event_storming.md – `#dl-mapping`, práce s časem

`confirm()` vytváří `new \DateTimeImmutable()` uvnitř domény, `cancel()` bere `$when`.

Návrh: `confirm(\DateTimeImmutable $when)` kvůli konzistenci (drobnost).

**Ověření (potvrzeno, relevance nízká):** V event_storming.md `confirm()` vytváří `new \DateTimeImmutable()` uvnitř domény, kdežto `cancel()` dostává `$when`. Kanonický agregát v aggregate_design.md ř. 540 má `confirm(?\DateTimeImmutable $at = null)`. Jde o drobnou nekonzistenci.

**Lepší oprava:** Sjednotit s aggregate_design.md: `confirm(?\DateTimeImmutable $at = null)` a v události použít `$at ?? new \DateTimeImmutable()`, nebo povinné `$when` jako u `cancel()`.

#### event_storming.md – `#bp-postup`, krok 1

> Pak workshop odstartuje tím, že napíše první event…

Gramaticky event píše workshop.

Návrh: „Pak facilitátor workshop odstartuje: napíše první event…“

**Ověření (potvrzeno, relevance nízká):** „Pak workshop odstartuje tím, že napíše…“ je gramaticky přípustné (nevyjádřený podmět facilitátor, „workshop“ v akuzativu). Slovosled ale svádí číst „workshop“ jako podmět, takže věta je dvojznačná.

**Lepší oprava:** „Pak facilitátor workshop odstartuje: napíše první event…“

#### context_mapping.md – `#shared-kernel`

> SK musí být malý, stabilní a recenzovaný oběma týmy

SK je definovaný jako sdílený „dvěma a více Bounded Contexts“ a stejná sekce
mluví o „souhlasu tří týmů“.

Návrh: „…recenzovaný všemi zúčastněnými týmy“.

**Ověření (potvrzeno, relevance nízká):** Ř. 236 píše „recenzovaný oběma týmy“, ale o dva řádky výš (ř. 234) stojí „souhlas tří týmů“. Ř. 230 také mluví o „všech zúčastněných týmech“. Je to vnitřní nesoulad.

#### context_mapping.md – `#partnership`, „Symfony detail“

> infrastruktura (DI kontejner, RabbitMQ, databázový server) je společná. Komunikují in-process přes synchronní transport…

RabbitMQ ve výčtu sdílené infrastruktury mate, když hned další věta říká, že
kontexty komunikují synchronně in-process.

Návrh: RabbitMQ z výčtu vypustit, nebo „RabbitMQ slouží jen pro asynchronní zprávy ven“.

**Ověření (potvrzeno, relevance nízká):** Na ř. 120 je RabbitMQ ve výčtu sdílené infrastruktury, a hned další věta říká, že kontexty spolu komunikují synchronně in-process. Čtenář pak neví, k čemu RabbitMQ v tomto uspořádání slouží. Mate to, chyba to ale není.

#### context_mapping.md – FAQ „Můžu mít více než 1 typ vztahu…“

> Anti-Corruption Layer je technika downstream strany

Sekce 03.02 ACL pečlivě řadí jako roli, ne techniku.

Návrh: „…je role downstream strany“.

**Ověření (potvrzeno, relevance nízká):** Sekce 03.02 (ř. 65, 78) výslovně dělí osm jmen na vztahy a role, ACL je role downstreamu. FAQ na ř. 1088 ho nazývá „technikou“, což tomu dělení terminologicky odporuje.

#### lesser_known_patterns.md – `#ds-priklad`, vlastnost 3

> Vyhazuje doménové výjimky – `InsufficientFundsException`, `\DomainException`

Holá `\DomainException` stojí jako vzor; konvence knihy ji připouští jen jako
přiznanou zkratku.

Návrh: „…`InsufficientFundsException`, případně holou `\DomainException` jako
vědomou zkratku…“

**Ověření (potvrzeno, relevance nízká):** Ve výčtu rysů (ř. 919–920) stojí holá `\\DomainException` jako rovnocenný příklad doménové výjimky. Komentář v kódu na ř. 899 ji přitom správně označuje za zkratku. Výčet tak konvenci knihy oslabuje.

#### lesser_known_patterns.md – `#spec-subsumption`, komentář v kódu

> Rozhraní si ponechává and/or/not ze sekce 08.02

Ukázka sama leží v sekci 08.02 – odkaz míří sám na sebe.

Návrh: „…z plného rozhraní výše“.

**Ověření (potvrzeno, relevance nízká):** Komentář na ř. 527 leží v sekci 08.02 (#spec-subsumption, ř. 508) a odkazuje na „sekci 08.02“, tedy sám na sebe. Rozhraní je definované v podsekci #spec-interface.

**Lepší oprava:** „Rozhraní si ponechává and/or/not z podsekce Interface a abstraktní kompozit; přibývá jen pátá metoda.“

#### lesser_known_patterns.md – `#spec-doctrine`, závěrečné citace

Pro část o Doctrine uvádí Gomeze (2015), ale ne Eberleie (2013), kterého text
cituje jako původní zdroj.

Návrh: doplnit „Eberlei, B., *On Taming Repository Classes in Doctrine* (2013)“.

**Ověření (potvrzeno, relevance nízká):** Text na ř. 743 cituje Eberleie (2013) jako původní zdroj, závěrečný výčet zdrojů k Doctrine části (ř. 806) ale uvádí jen Gomeze (2015). Bibliografie je neúplná.

#### lesser_known_patterns.md – FAQ „Má Domain Service mít stav?“

> Se stavem se ztrácí idempotence…

Stav hlavně škodí determinismu a bezpečnosti při souběhu; idempotence je jiná vlastnost.

Návrh: „Se stavem se ztrácí předvídatelnost (výsledek závisí na předchozích
voláních) a bezpečnost při souběhu.“

**Ověření (potvrzeno, relevance nízká):** Stav ve službě škodí hlavně determinismu (výsledek závisí na předchozích voláních) a bezpečnosti při souběhu. Idempotence je jiná vlastnost a ukázkový převod peněz idempotentní není ani bez stavu. Formulace na ř. 1652 je tedy pojmově nepřesná.

#### aggregate_design.md – `#vernon-rules`, komentář u `cancel()`

> tam nastupuje kompenzace v ságe

Překlep v lokálu.

Návrh: „v sáze“.

**Ověření (potvrzeno, relevance nízká):** Ř. 618: lokál od „sága“ je „v sáze“, tvar „v ságe“ je chybný (slovakismus).

#### aggregate_design.md – `#aggregate-size` („Konkurence.“) a `#workflow` (krok 5)

> Konkurence. / Odhadněte konkurenci

Kalk z „concurrency“; česky „konkurence“ znamená soutěž.

Návrh: „Souběh.“, „Odhadněte souběh zápisů“ (kapitola jinde používá „souběžný“).

**Ověření (potvrzeno, relevance nízká):** „Konkurence“ (ř. 160) a „Odhadněte konkurenci“ (ř. 1397) jsou kalk z anglického concurrency, česky to znamená soutěž. Zbytek kapitoly důsledně používá „souběh“ a „souběžný“ (ř. 16, 247, 1254, 1294).

**Lepší oprava:** „Souběh.“ a „Odhadněte souběh zápisů.“

#### aggregate_design.md – `#reference-strategies`

> UUID v7 (případně ULID) … **Doporučená volba**

Čte se, jako by ULID byl doporučený rovnocenně; konvence knihy ho připouští jen
jako alternativu.

Návrh: „**UUID v7.** … **Doporučená volba** … ULID má podobné vlastnosti a zůstává
alternativou.“

**Ověření (potvrzeno, relevance nízká):** Na ř. 1351–1352 stojí „UUID v7 (případně ULID)… Doporučená volba“, takže lze číst, že doporučené jsou obě možnosti rovnocenně. Callout hned pod tím (ř. 1368) sice upřesňuje, že ULID je jen alternativa, odrážka sama ale konvenci knihy oslabuje.

#### architectural_styles.md – `#vs-rozdil-heading`

> místo `Controller/, Service/, Domain/, Infrastructure/` máte `Ordering/PlaceOrder/, …`

Věta odporuje konvenci knihy v `#konvence-heading`, kde `{BC}/Domain/` zůstává
sdílené. `Domain/` tedy nemizí.

Návrh: „místo `Controller/, Service/, Domain/, Infrastructure/` na nejvyšší úrovni máte `Ordering/PlaceOrder/, Ordering/CancelOrder/, Ordering/GetOrderHistory/` vedle sdíleného `Ordering/Domain/`.“

**Ověření (potvrzeno, relevance nízká):** Odrážka (ř. 1113) stojí hned pod calloutem konvence, kde {BC}/Domain/ zůstává sdílené, a výčet tvrdí, že Domain/ nahradí feature složky. Hned další odrážka sice říká, že se sdílí agregáty a VO, ale samotná věta je nepřesná.

#### implementation_in_symfony.md – `#autowiring-bc-example-heading`, komentář v YAML

> # Kontexty z kapitol o Outboxu a ságách

Blok obsahuje také `App\Identity\` z kapitoly o autorizaci a další komentář sám
zmiňuje kapitolu 11. Čísla kapitol v komentářích (11, 14, 15, 12.15) jsou navíc
křehká, pokud se kapitoly přečíslují.

Návrh: „# Kontexty z kapitol o autorizaci, Outboxu a ságách“

**Ověření (potvrzeno, relevance nízká):** Blok obsahuje App\Identity\ (kapitola 11 o autorizaci), App\Reporting\ a App\Infrastructure\ (12.15), zatímco nadpis komentáře zmiňuje jen Outbox a ságy; komentář pod ním přitom sám uvádí kapitolu 11. Drobná nekonzistence v komentáři kódu.

#### authorization_in_ddd.md – `#tri-chyby-vse-voter-heading`

> Agregát má veřejné API `setStatus()`, `setTotal()`, `setCustomerId()` a Voter „natáhne“ autorizaci přes ně

„Natáhne autorizaci přes settery“ je nejasné. Voter čte gettery, settery
nepoužívá.

Návrh: „…a Voter kontroluje pravidla zvenku, nad stavem čteným přes odpovídající gettery.“

V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Voter v ukázce (ř. 76–103) čte getCustomerId(), getStatus(), getPlacedAt(), settery nepoužívá. Formulace „natáhne autorizaci přes ně“ (tj. přes settery) je nejasná až zavádějící; pointa (veřejné settery obcházejí invariant) je vysvětlena až pod kódem.

#### authorization_in_ddd.md – `#tri-chyby-controller-heading`, kód

> `#[Route('/order/{id}/cancel', methods: ['POST'])]`

V souboru chybí `use Symfony\Component\Routing\Attribute\Route;`. Jde o kód,
proto se neměnil.

Návrh: doplnit `use Symfony\Component\Routing\Attribute\Route;` mezi importy.

**Ověření (potvrzeno, relevance nízká):** Anti-vzorový OrderController (ř. 43–46) importuje jen AbstractController, Response a OrderRepository, ale používá #[Route]; při načtení rout by Symfony hledalo App\Controller\Route. Ukázka je anti-vzor, chyba je tedy kosmetická, ale skutečná.

#### authorization_in_ddd.md – `#testing-voter-heading`, kód

> `use App\Identity\Infrastructure\Security\SecurityUser;`

V `OrderVoterTest` jsou nepoužité oba importy: `SecurityUser` i `use …\Voter\Vote;`.
Jde o kód, proto se neměnil.

Návrh: oba importy odstranit.

**Ověření (potvrzeno, relevance nízká):** V OrderVoterTest (ř. 1892, 1900) se SecurityUser ani Vote nepoužívají; uživatele vyrábí SecurityUserFixture a test volá jen vote() a Voter::ACCESS_*. Nepoužité importy jsou kosmetická vada.

#### authorization_in_ddd.md – `#antivzory`

> Čtyři anti-vzory mají strukturu „symptom – důsledek – náprava“.

Anti-vzory 1 a 3 nemají výslovnou část „Důsledek“.

Návrh: doplnit u anti-vzoru 1 „Důsledek: vstupní bod, který podmínku vynechá, autorizaci obejde.“ a u anti-vzoru 3 „Důsledek: po změně jedné kopie se Voter a agregát rozejdou.“ Nebo větu zmírnit: „mají zhruba strukturu…“.

V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Anti-vzor 1 (ř. 2140) má jen Symptom a Náprava, anti-vzor 3 (ř. 2148–2150) také; důsledek je jen implicitní v symptomu. Úvodní věta o struktuře „symptom – důsledek – náprava“ tak neplatí pro všechny čtyři.

#### cqrs.md – `#symfony-messenger`, odstavec za konfigurací

> Transport `doctrine://default` dodává balíček `symfony/doctrine-messenger`

Konfigurace nad tím `doctrine://default` nikde neukazuje, používá
`%env(MESSENGER_TRANSPORT_DSN)%`. Čtenář tak neví, odkud se DSN bere.

Návrh: „Transport `doctrine://` (např. `MESSENGER_TRANSPORT_DSN=doctrine://default`) dodává balíček `symfony/doctrine-messenger`…“

**Ověření (potvrzeno, relevance nízká):** Na ř. 275 text mluví o `doctrine://default`, ale konfigurace nad ním (ř. 227, 230) používá jen `%env(MESSENGER_TRANSPORT_DSN)%`. Komentář v YAML zmiňuje jen „doctrine://“. Odkud se DSN bere, je tedy potřeba si domyslet. Je to drobnost, ne chyba ve faktech.

#### cqrs.md – `#idempotence-heading`, název události

> opakované doručení `OrderPlaced` po `OrderShipped`

Podobně „Když `OrderShipped` dorazí dřív než `OrderPlaced`“. Projektor
neobsluhuje `OrderPlaced`, ale `OrderPlacedIntegrationEvent`, takže název
události v textu je špatně.

Návrh: v obou místech nahradit `OrderPlaced` za `OrderPlacedIntegrationEvent`.

**Ověření (potvrzeno, relevance nízká):** Projektor obsluhuje `OrderPlacedIntegrationEvent` (ř. 1211–1221), ne doménovou `OrderPlaced`, a ta v knize existuje jako jiná třída. Na ř. 1289 a 1298–1299 text píše `OrderPlaced`, což může splést. Věcně je mechanismus popsaný správně.

#### event_sourcing.md – SQL a PHP komentáře (`event_store`, `projection_checkpoint`, `EventSerializer`, `applyEvent()`)

> napr. ordering.order

Překlep: „napr.“ bez háčku, vyskytuje se pětkrát.

Návrh: „např.“

**Ověření (potvrzeno, relevance nízká):** „napr.“ (slovenský tvar) se v event_sourcing.md vyskytuje přesně pětkrát (ř. 437, 438, 560, 884, 1759), správně česky je „např.“. V ostatních kapitolách se tento překlep nevyskytuje.

#### event_sourcing.md – `#breaking-changes-heading`

> Čtyři možné cesty, podle závažnosti:

Není jasné, kterým směrem řazení jde. Strategie 4 navíc míří na publikované
události, ne na uvedené problémy interního streamu.

Návrh: „Čtyři možné cesty, od nejinvazivnější po nejmírnější (poslední se týká publikovaných událostí):“

**Ověření (potvrzeno, relevance nízká):** Z „podle závažnosti“ (ř. 2537) není jasné, kterým směrem se řadí. Strategie 1 (copy-and-replace) je nejinvazivnější a Strategie 4 sama sebe označuje za „nejméně invazivní cestu u publikovaných událostí“, řadí se tedy od nejinvazivnější. Strategie 4 navíc míří na publikované události, ne na problémy interního streamu vyjmenované výše.

#### event_sourcing.md – `#es-warning-heading`

> selektivně na bounded contexts

Nekonzistentní pojem. Kniha jinde píše Bounded Context s velkými písmeny.

Návrh: „selektivně na Bounded Contexts“

V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Ř. 144–145 píše „selektivně na bounded contexts“ malými písmeny. Zbytek kapitoly (ř. 123, FAQ ř. 2692) i kniha píší „Bounded Context(s)“ velkými. Jde o kosmetickou nekonzistenci.

#### event_sourcing.md – `#es-pojmy-heading`, `#es-cqrs-tok-heading`

> (oba nadpisy končí dvojtečkou)

Typografie: oba nadpisy končí dvojtečkou.

Návrh: „Pojmy Event Sourcingu“, „Datový tok v architektuře ES + CQRS“.

V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Nadpisy na ř. 63 („Pojmy Event Sourcingu:“) a ř. 92 („Datový tok v architektuře ES + CQRS:“) končí dvojtečkou, což je u nadpisu typografická chyba. Stejný problém má i cqrs.md ř. 40 „Základní principy CQRS:“.

**Lepší oprava:** Odstranit dvojtečku i v cqrs.md:40 („Základní principy CQRS“); kotvy zůstávají beze změny.

#### sagas.md – `#saga-recovery-heading`

> Třetí nástroj je replay od checkpointu: u idempotentní ságy stačí smazat stav a přehrát všechny její události…

Text říká „od checkpointu“, ale pak popisuje přehrání všech událostí od začátku.

Návrh: „Třetí nástroj je replay od počáteční události: …“

**Ověření (potvrzeno, relevance nízká):** Ř. 1884–1887: „replay od checkpointu“, hned potom ale „smazat stav a přehrát všechny její události“ s podmínkou znát počáteční událost. Popsaný postup je replay od začátku, žádný checkpoint v něm nefiguruje.

**Lepší oprava:** „Třetí nástroj je replay od začátku: u idempotentní ságy stačí smazat stav a přehrát všechny její události…“

#### sagas.md – `#saga-unit-test-heading`, komentář v testu

> integrační událost má pět polí, testy z nich mění dvě

`OrderPlacedIntegrationEvent` má šest polí a pomocná metoda mění tři.

Návrh: „integrační událost má šest polí, testy z nich mění tři“

**Ověření (potvrzeno, relevance nízká):** OrderPlacedIntegrationEvent (ř. 2139–2150) má šest polí: eventId, orderId, customerId, items, totalAmountCents a occurredAt. Pomocná metoda orderPlaced() má tři parametry. Komentář s „pět/dvě“ je tedy věcně špatně.

#### sagas.md – `#idempotent-saga-transitions-heading`

> Krokové události z [14.05](#process-manager-heading) proto nesou `eventId`

Události jsou definované pod `#step-events-heading`, ne ve výpisu Process
Manageru.

Návrh: odkaz na `(#step-events-heading)`.

**Ověření (potvrzeno, relevance nízká):** Číslo sekce 14.05 sedí, protože „Události kroků“ (ř. 893) patří do 14.05. Odkaz ale míří na výpis OrderProcessManageru, kde definice událostí s eventId nejsou. Ty jsou pod #step-events-heading.

**Lepší oprava:** „Krokové události z [14.05](#step-events-heading) proto nesou `eventId`“

#### sagas.md – FAQ, otázka 4

> v sekci Idempotentní state transitions

Text odkazu neodpovídá nadpisu „Vzor: idempotentní state transitions + UNIQUE
constraint“. Stejná odpověď má „při selhání workera“, zatímco zbytek kapitoly
píše „workeru“.

Návrh: „v sekci Vzor: idempotentní state transitions + UNIQUE constraint“ a „workeru“.

**Ověření (potvrzeno, relevance nízká):** Chyba je jen ve tvaru „workera“: kapitola všude jinde píše neživotné „workeru“ (ř. 230, 1426, 1427, 2172…). Zkrácený text odkazu „sekci Idempotentní state transitions“ je srozumitelný a cíl sedí. To je věc vkusu, ne chyba.

**Lepší oprava:** Změnit jen „při selhání workera“ na „při selhání workeru“, text odkazu ponechat.

#### sagas.md – `#selhani-kompenzace`

> zrušení odeslané objednávky už je reklamace, ne kompenzace

Zrušení odeslané objednávky je vrácení zboží nebo odstoupení od smlouvy, ne
reklamace.

Návrh: „…už je vrácení zboží, ne kompenzace“

**Ověření (potvrzeno, relevance nízká):** Reklamace je v českém právu uplatnění vady zboží. Zrušení již odeslané objednávky je odstoupení od smlouvy nebo vrácení zboží. Pointa věty (jde o jiný obchodní proces mimo ságu) zůstává, jen termín je nepřesný.

**Lepší oprava:** „…zrušení odeslané objednávky už je vrácení zboží (odstoupení od smlouvy), ne kompenzace.“

#### sagas.md – `#step-handlers-heading`, kód

> `InMemoryStockService`

Kód, neopraveno. Třída importuje `Symfony\Component\Uid\Uuid` a nepoužívá ho.

Návrh: odstranit nepoužité `use` v ukázce i v repozitáři.

**Ověření (potvrzeno, relevance nízká):** InMemoryStockService (ř. 1144–1163) importuje Symfony\Component\Uid\Uuid, ale nepoužívá ho. Uuid potřebuje jen InMemoryShippingService. Jde o mrtvý import, kosmetika.

#### outbox_pattern.md – `#relay-cdc-heading`

> SMT automaticky odfiltruje `DELETE` operace…

Zkratka SMT se nikde nevysvětluje.

Návrh: „SMT (Single Message Transform) automaticky odfiltruje …“

**Ověření (potvrzeno, relevance nízká):** Zkratka SMT se v kapitole objevuje jen na ř. 1149 a 1156 a nikde není rozepsaná. Kafka Connect ji používá pro Single Message Transformation a Outbox Event Router je právě SMT.

**Lepší oprava:** „Router jako SMT (Single Message Transformation Kafka Connectu) automaticky odfiltruje…“, případně rozepsat už u první zmínky transformace Outbox Event Router.

#### outbox_pattern.md – `#anti-no-unique-heading`

> Outbox bez UNIQUE constraintu na `id` / inbox bez UNIQUE na `(event_id, consumer)`

Text hned říká, že unikátnost `id` v outboxu drží primární klíč, takže první
polovina nadpisu popisuje chybu, která nastat nemůže. Kotvu měnit nelze, jde jen
o text nadpisu.

Návrh: „Inbox bez UNIQUE na `(event_id, consumer)`“, případně „Spoléhání na unikátní `id` v outboxu / inbox bez UNIQUE na `(event_id, consumer)`“.

**Ověření (potvrzeno, relevance nízká):** Hned první věta pod nadpisem říká, že unikátnost id v outboxu drží primární klíč. Schéma v 15.03 má PRIMARY KEY (id). První polovina nadpisu tedy popisuje chybu, která při schématu z kapitoly nastat nemůže, a skutečným tématem je falešný pocit bezpečí z unikátního id.

**Lepší oprava:** Varianta „Spoléhání na unikátní `id` v outboxu / inbox bez UNIQUE na `(event_id, consumer)`“ lépe vystihuje obsah callout, kotvu ponechat.

#### outbox_pattern.md – `#order-aggregate-heading` a `#serializer-heading`, kód

> `use Symfony\Component\Uid\Uuid;`

Mrtvé importy v ukázce. Výřez `Order` importuje `Symfony\Component\Uid\Uuid`
a nepoužívá ho, `IntegrationEventSerializer` stejně tak importuje nepoužitý
`SerializerInterface`. Je to změna kódu, proto zůstala i v angličtině.

Návrh: oba importy odstranit v obou jazycích a v repozitáři ukázek. Pozor: v `Order` i `IntegrationEventSerializer` se tím posune číslování řádků, `highlights` ale tyto bloky nemají.

**Ověření (potvrzeno, relevance nízká):** Výřez Order (od ř. 447) importuje Uuid a v bloku ho nikde nepoužije. IntegrationEventSerializer (ř. 749) importuje SerializerInterface, ale používá jen NormalizerInterface. Oba importy jsou mrtvé.

#### performance_aspects.md – `#agregat-hranice`, `getWithItems()`

> find() dostává OrderId, ne řetězec: vlastní typ order_id převádí na SQL jen hodnotový objekt, řetězec odmítne.

Komentář a kód si v ukázce odporují, v angličtině neopraveno, protože by se
změnil kód. Další metoda volá `setParameter('id', $id->value)` s řetězcem. V DQL
to funguje, protože se typ odvodí jako řetězec, ale čtenář dostane protichůdné
signály.

Návrh: `->setParameter('id', $id, 'order_id')`, nebo komentář vysvětlující, proč DQL s řetězcem projde.

**Ověření (potvrzeno, relevance nízká):** Chyba v chování tu není. OrderIdType::convertToDatabaseValue řetězec opravdu odmítne, takže find() potřebuje OrderId. DQL parametr bez typu se naopak naváže jako řetězec do sloupce char(36) a projde. Komentář o odmítnutí řetězce ale stojí hned nad setParameter('id', $id->value), takže čtenář dostává protichůdný signál.

**Lepší oprava:** Upřednostnit `->setParameter('id', $id, 'order_id')`. Je konzistentní s komentářem i s find() a typ se aplikuje explicitně.

#### performance_aspects.md – `#uuid-vs-integer`

> UUID lze bezpečně přenášet do API bez rizika enumeration útoků

Věcný odstín: výchozí UUID v7 z knihy prozrazuje čas vzniku.

Návrh: doplnit „UUID v7 ovšem prozrazuje čas vzniku.“

V angličtině opraveno v textu.

**Ověření (potvrzeno, relevance nízká):** Proti enumeraci tvrzení platí, protože UUID v7 má dost náhodných bitů. Kniha ale UUID v7 doporučuje jako výchozí a ten v prvních 48 bitech nese čas vzniku. RFC 9562 v Security Considerations upozorňuje, že vložený timestamp může prozradit informace. Bez této výhrady je „bezpečně přenášet do API“ neúplné.

**Lepší oprava:** Za bod doplnit: „UUID v7 ovšem prozrazuje čas vzniku záznamu; kde to vadí, patří do API UUID v4.“

#### performance_aspects.md – `#uvodem` (drobnost)

> Sekce 16.02, 16.03, 16.06 a 16.08 mluví o write straně…

Mapa sekcí je nepřesná. 16.02 obsahuje keyset paging nad tabulkou read modelu,
což je read strana. 16.05 a 16.10 nejsou přiřazeny ani jedné straně. V angličtině
neopraveno.

Návrh: „Sekce 16.02 (kromě keyset pagingu), 16.03, 16.06 a 16.08…“ a zmínit, že 16.05 a 16.10 se týkají obou stran.

**Ověření (potvrzeno, relevance nízká):** Sekce 16.02 obsahuje „Hluboké stránkování a keyset paging“ s příkladem „nad tabulkou read modelu“ (ř. 269–306), a to je read strana. Sekce 16.05 a 16.10 nejsou zařazené k žádné straně. Mapa, kterou text uvádí slovy „nesmějí plést“, je tedy nepřesná, dopad je ale malý.

#### testing_ddd.md – `#testovani-asynchronnich-toku`, „Test idempotence handleru“

> po pádu workera dorazí tatáž zpráva podruhé

At-least-once doručení znamená, že zpráva může dorazit znovu, ne že dorazí.

Návrh: „po pádu workera může tatáž zpráva dorazit podruhé“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Ř. 1455: at-least-once znamená, že zpráva může dorazit znovu, ne že dorazí vždy. Formulace „dorazí tatáž zpráva podruhé“ zní jako jistota.

#### testing_ddd.md – `#funkcni-testy`, komentář v `testReturns422ForInvalidEmail`

> Problem Details (RFC 7807)

RFC 9457 nahradilo RFC 7807.

Návrh: „(RFC 9457, dříve RFC 7807)“.
V angličtině opraveno (jen komentář).

**Ověření (potvrzeno, relevance nízká):** RFC 9457 (červenec 2023) zrušilo RFC 7807 (obsoletes). V komentáři na ř. 1257 je jen starší číslo. Symfony samo v kódu dosud odkazuje na 7807, chyba je tedy kosmetická.

#### testing_ddd.md – `#pokryti-a-best-practices`, callout o pokrytí, aplikační vrstva

> technické větve: logování, mapování výjimek na HTTP kódy

Komentář k Deptracu v téže kapitole říká, že výjimky na HTTP kódy mapují controllery v prezentační vrstvě, ne aplikační vrstva.

Návrh: „technické větve: logování a překlad výjimek“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Ř. 1705 řadí do aplikační vrstvy „mapování výjimek na HTTP kódy“. Komentář v Deptrac konfiguraci (ř. 1623–1624) ale výslovně říká, že doménové výjimky na HTTP status překládají kontrolery v prezentační vrstvě. Jde o vnitřní nekonzistenci kapitoly.

#### testing_ddd.md – `#test-doubles`, docblock `InMemoryUserRepository`

> pro unit a integrační testy

Kapitola sama říká, že integrační testy běží proti skutečné databázi, takže fake do nich nepatří.

Návrh: „pro testy, které běží bez databáze“.
V angličtině opraveno (jen komentář).

**Ověření (potvrzeno, relevance nízká):** Docblock na ř. 676 říká „pro unit a integrační testy“. Kapitola přitom tvrdí, že integrační testy běží proti skutečné databázi (ř. 84 a 768), a fake tam proto nepatří. Je to rozpor, i když jen v komentáři.

#### testing_ddd.md – `#unit-testy-domeny`, `testImmutabilityViaNewInstance`

> `testImmutabilityViaNewInstance`

Test jen vytvoří dvě různé instance, o neměnnosti tedy nic neprokazuje.

Návrh: přejmenovat na `testDifferentValuesAreDifferentInstances`, nebo ověřit, že zápis do `readonly` vlastnosti vyhodí `\Error`.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance nízká):** Test `testImmutabilityViaNewInstance` (ř. 176) jen vytvoří dvě různé instance a porovná je, neměnnost tedy neověřuje. Duplikuje předchozí test nerovnosti a jeho název je zavádějící.

#### testing_ddd.md – `#testovani-domain-events`, `OrderEventsTest`

> `$createdEvent`

Proměnná drží událost `OrderPlaced`, jmenuje se ale podle opuštěného `create()`, ne `place()`.

Návrh: `$placedEvent`.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance nízká):** Na ř. 514–519 drží `$createdEvent` událost `OrderPlaced`. Název je pozůstatek po `create()`, kanonická továrna se jmenuje `Order::place()`.

#### migration_from_crud.md – `#recept-business-logika-controlleru-heading`, krok 1

> Vytvořte `Command` DTO + `CommandHandler` v Application vrstvě.

Věta vede k příponě `Command`, kterou kniha vyhrazuje konzolovým příkazům.

Návrh: „Vytvořte DTO commandu (např. `CancelOrder`) a jeho handler (`CancelOrderHandler`) v Application vrstvě.“
V angličtině opraveno (jen próza).

**Ověření (potvrzeno, relevance nízká):** Ř. 1551 „Vytvořte `Command` DTO + `CommandHandler`“ je zapsané v kódovém formátu, takže to vypadá jako názvy tříd. Kniha přitom příponu `Command` vyhrazuje konzolovým příkazům a zprávy busu pojmenovává bez přípony (`CancelOrder`). Návrh je v pořádku.

#### migration_from_crud.md – `#recept-anemic-entita-heading`, krok 5

> [Domain Services vs. Application Services](/mene-zname-vzory#domain-services) a [Anti-vzor: Anemic Domain Model](/anti-vzory)

Text odkazu nesedí s nadpisem cíle („Domain Services“) a druhý odkaz vede na kapitolu bez kotvy.

Návrh: text odkazu sladit s nadpisem cíle („Domain Services“), u anti-vzoru doplnit kotvu sekce Anemic Domain Model.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Odkaz `/anti-vzory` nemá kotvu, přitom sekce `#anemicky-domenovy-model` (anti_patterns.md:45) existuje. Text „Domain Services vs. Application Services“ obsahově sedí: sekce 08.03 má podsekci „Domain Service vs. Application Service vs. Infrastructure Service“ s kotvou `#ds-srovnani`.

**Lepší oprava:** Text druhého odkazu ponechat a zacílit ho na `/mene-zname-vzory#ds-srovnani`. U anti-vzoru doplnit `/anti-vzory#anemicky-domenovy-model`.

#### migration_from_crud.md – `#rizika-a-doporuceni`, odrážka o ORM

> [sekce 18.06](#extrakce-domainove-vrstvy) a v Receptu 2 „v [sekci 18.06]“

Odkaz odkazuje číslem sekce, proti pravidlu pojmenovávat odkazy podle nadpisu.

Návrh: „v sekci [Krok 2: Extrakce doménové vrstvy](#extrakce-domainove-vrstvy)“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Ř. 1439 a 1525 nazývají odkaz číslem („sekce 18.06“). CLAUDE.md požaduje odkazy bez čísel kapitol, protože číslování se mění. Kotva sama je funkční.

#### migration_from_crud.md – Recepty 1–4 (též 4 a 7), „Souvisí“ (drobnost)

> 5. Souvisí: …

Křížový odkaz je číslovaný jako krok postupu.

Návrh: „Souvisí:“ psát jako samostatný řádek pod seznamem.
V angličtině ponecháno beze změny.

**Ověření (potvrzeno, relevance nízká):** V receptech 1, 4, 7 a 9 je „Souvisí:“ očíslované jako další krok postupu (ř. 1510, 1545, 1570, 1587), krokem ale není. Vada je jen strukturní a kosmetická.

#### microservices_and_ddd.md – `#kdy-modular-heading` (a `#modular-monolith`)

> H2 „Kdy zvolit modular monolith“ a H3 „Kdy zvolit modulární monolit“

Nadpisy jsou téměř totožné a H2 míchá angličtinu.

Návrh: H2 „Kdy zvolit modulární monolit“, H3 „Indikátory pro modulární monolit“.
V angličtině opraveno (H3 přejmenován).

**Ověření (potvrzeno, relevance nízká):** Řádek 102 má H2 „19.03 Kdy zvolit modular monolith“ a hned na řádku 112 je H3 „Kdy zvolit modulární monolit“. Nadpisy jsou skoro stejné a H2 míchá angličtinu s češtinou, která se jinak v textu používá. Kotvy zůstanou beze změny, takže úprava nic nerozbije.

#### microservices_and_ddd.md – FAQ 1 a FAQ 2

> Kolik je správná velikost jednoho microservice?

Rod slova „microservice“ je nekonzistentní („Microservice je správně velký“ vs. „v jedné microservice“, v textu ženský „service“) a „Kolik je velikost“ je negramatické.

Návrh: „Jaká je správná velikost jedné microservice?“, „Microservice má správnou velikost, když ji…“.
V angličtině nelze použít, angličtina rod nemá.

**Ověření (potvrzeno, relevance nízká):** Ve FAQ stojí „Kolik je správná velikost“, což je nespisovné, správně je „Jaká je“. Rod se opravdu liší: mužský je v „jednoho microservice“, „správně velký… ho“ a na ř. 47 v „správně oddělený microservice“, ženský v „v jedné microservice“ (ř. 1168).

**Lepší oprava:** V kapitole převažuje mužský rod, proto sjednotit na něj: „Jaká je správná velikost jednoho microservice?“ a „Můžu mít 2 Bounded Contexty v jednom microservice?“. Ženský rod podle návrhu by vyžadoval víc změn (ř. 47, odpověď FAQ 1).

#### microservices_and_ddd.md – `#faze-1-heading` vs. `#faze-2-heading`

> Provést…, Reorganizovat… (fáze 1) vs. Postavte…, Zkopírujte… (fáze 2)

Styl kroků se mezi oběma seznamy liší: fáze 1 používá infinitivy, fáze 2 rozkazovací způsob.

Návrh: fázi 1 přepsat do rozkazovacího způsobu („Proveďte…“, „Reorganizujte…“, „Zaveďte…“, „Převeďte…“, „Určete…“).
V angličtině opraveno (rozkazovací způsob v obou fázích).

**Ověření (potvrzeno, relevance nízká):** Fáze 1 (ř. 1044–1048) píše kroky v infinitivu („Provést“, „Reorganizovat“, „Zavést“, „Identifikovat“). Fáze 2 (ř. 1054–1058) používá rozkazovací způsob („Postavte“, „Zkopírujte“, „replikujte“). Podle CLAUDE.md patří imperativ do postupů, takže sjednocení na imperativ je v pořádku.

#### microservices_and_ddd.md – `#summary`

> ne 2PC, které v tomhle stacku není použitelné

„Tomhle“ je hovorové.

Návrh: „v tomto stacku“.
V angličtině je text neutrální.

**Ověření (potvrzeno, relevance nízká):** Na ř. 1137 stojí „v tomhle stacku“, což je hovorový tvar a do odborného registru knihy nesedí (srov. pravidlo „Zde nikdy Tady“). Kniha má ale takových tvarů zhruba 12, je to tedy kosmetika.

#### ddd_pain_points.md – `#a5-identity`

> Mapování identifikátoru v Doctrine. Ukázka mapuje primitivní string; …

První věta je fragment bez slovesa.

Návrh: „Následuje mapování identifikátoru v Doctrine. Ukázka mapuje primitivní string; …“
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Na ř. 384 začíná odstavec bezslovesným fragmentem „Mapování identifikátoru v Doctrine.“, který funguje jako popisek a teprve pak navazuje věta. V próze to působí neuměle. Jde o kosmetiku.

#### ddd_pain_points.md – `#a1-transakce`

> Obhajitelná je jen některá z výjimek, které rozebírá sekce …

Formulace je těžkopádná a čte se jako „právě jedna z výjimek“.

Návrh: „Obhájit lze jen výjimky, které rozebírá sekce …“
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Formulace „Obhajitelná je jen některá z výjimek“ je těžkopádná a nejasná (jedna z výjimek? kterákoli?). Návrh „Obhájit lze jen výjimky, které rozebírá sekce“ ale posouvá smysl. Myšlenka je, že jedna transakce přes dva agregáty je obhajitelná jen tehdy, když spadá pod některou z výjimek.

**Lepší oprava:** „Obhájit ji lze jen tehdy, když spadá pod některou z výjimek, které rozebírá sekce [Kdy se vodítko poruší](...)…“

#### anti_patterns.md – `#logika-v-infrastrukture`, odstavec za kódem

> Zde vede hranice, kterou lze přehlédnout, a netvoří ji sběrnice.

Věta je nejasná: není zřejmé, co hranici tvoří, když ne sběrnice.

Návrh: „Právě tady vede hranice, kterou lze snadno přehlédnout. Netvoří ji sběrnice, ale třída události a její kontrakt.“
V angličtině opraveno částečně: věta je upřesněna, třída a její kontrakt se ale jmenují až v následující větě, stejně jako v češtině.

**Ověření (potvrzeno, relevance nízká):** Věta „Zde vede hranice…, a netvoří ji sběrnice“ je opravdu nejasná. Co hranici tvoří, se čtenář dozví až o dvě věty později („Rozdíl nese třída a její kontrakt“). Navržená oprava ale porušuje CLAUDE.md: obsahuje zakázané „tady“ a „snadno“.

**Lepší oprava:** „Zde vede hranice, kterou lze přehlédnout. Netvoří ji sběrnice, ale třída události a její kontrakt.“ Následující větu „Rozdíl nese třída a její kontrakt“ pak upravit, aby se neopakovala.

#### anti_patterns.md – `#ubiq-spravne-heading`, komentář v `PolicyHolder`

> // Specifický pojišťovací identifikátor

Věcná chyba u `BirthNumber`: rodné číslo je národní identifikátor osoby, ne pojišťovací.

Návrh: `// Rodné číslo – národní identifikátor osoby`
V angličtině opraveno (jen komentář).

**Ověření (potvrzeno, relevance nízká):** Komentář u BirthNumber (ř. 1180) zní „Specifický pojišťovací identifikátor“. Rodné číslo je ale obecný národní identifikátor osoby, ne identifikátor specifický pro pojišťovnictví. Ve zdravotním pojištění sice slouží i jako číslo pojištěnce, výraz „specifický“ je přesto nepřesný.

#### anti_patterns.md – `#udalosti-spravne-heading`, komentář v `OrderPlaced`

> Kdy to zapsal systém - údaj patří infrastruktuře, ne doméně.

Komentář odporuje kódu, který `recordedAt` nastavuje v konstruktoru doménové události.

Návrh: „Kdy to zapsal systém – údaj infrastruktury, ve výřezu kvůli stručnosti nastavený zde.“
V angličtině opraveno (jen komentář).

**Ověření (potvrzeno, relevance nízká):** Komentář na ř. 888 tvrdí, že recordedAt patří infrastruktuře, ne doméně, a hned pod ním ho nastavuje konstruktor doménové události. Komentář a kód si odporují, aniž by výřez zkratku přiznal.

#### anti_patterns.md – `#mutovatelne-udalosti`

> v event sourcingu

Nekonzistentní termín: zbytek knihy píše název vzoru jako Event Sourcing.

Návrh: „v Event Sourcingu“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Kniha píše název vzoru téměř všude jako „Event Sourcing“ (desítky výskytů). Malými písmeny je jen ř. 802 v anti_patterns.md a dva výskyty v team_topologies.md.

#### anti_patterns.md – `#sdilena-databaze`, kód anti-vzoru

> `use App\Ordering\Domain\ValueObject\OrderId;`

`DoctrineOrderRepository` importuje `OrderId`, který nepoužívá. Jde o kosmetiku.

Návrh: odstranit tento `use`.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance nízká):** DoctrineOrderRepository v anti-vzoru importuje App\Ordering\Domain\ValueObject\OrderId, ale používá jen CustomerId. Import je zbytečný, jde o kosmetiku.

#### when_not_to_use_ddd.md – `#migration-paradox-heading`

> legacy → nech být

Tykání, které kniha zakazuje i v hesle.

Návrh: „legacy → nechat být“.
V angličtině se netýká (angličtina tykání nerozlišuje, „leave it alone“).

**Ověření (potvrzeno, relevance nízká):** Ř. 446: „legacy → nech být“ je tykající imperativ. CLAUDE.md tykání zakazuje a výjimku pro hesla nemá. Oprava na infinitiv „nechat být“ je triviální.

#### when_not_to_use_ddd.md – FAQ 1 (`#crud-admin`)

> například přes EasyAdmin nebo Sonata Admin

FAQ doporučuje alternativu, kterou sekce nezmiňuje. Sekce uvádí EasyAdmin 5, API Platform a Forms + Doctrine, Sonata Admin je jen v FAQ.

Návrh: „například přes EasyAdmin nebo API Platform“, nebo doplnit Sonatu do seznamu.
V angličtině neopraveno, překlad zůstává věrný.

**Ověření (potvrzeno, relevance nízká):** Sekce 22.02 uvádí EasyAdmin 5, API Platform a Forms + Doctrine. Sonata Admin se objevuje jen ve FAQ (ř. 528), takže FAQ doporučuje něco, o čem sekce mlčí. Navíc jsem neověřil, zda Sonata Admin podporuje Symfony 8, kdežto u EasyAdmin 5 to sekce výslovně tvrdí.

**Lepší oprava:** „například přes EasyAdmin nebo API Platform“. Sonatu nedoplňovat do seznamu, dokud není ověřena podpora Symfony 8.

#### practical_examples.md – tentýž odstavec

> každá položka ale odpovídá jedné kapitole

Doslova to neplatí, např. `egulias/email-validator` a `doctrine-messenger` vlastní kapitolu nemají.

Návrh: „každá položka ale má důvod v některé z kapitol“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** „Každá položka ale odpovídá jedné kapitole“ svádí ke čtení 1:1. Navazující text přitom zdůvodňuje balíčky skupinově nebo technicky (serializer a property-access kvůli outboxu, egulias kvůli Assert\Email), ne „jedna položka, jedna kapitola“. Navržená formulace „má důvod v některé z kapitol“ je přesnější.

#### practical_examples.md – `#cart-aggregate`

> Agregát `Cart` hlídá pravidlo: … Obě metody nesoucí invariant…

Věta jmenuje jedno pravidlo, ale pak mluví o „obou metodách“. `checkout()` hlídá i další invarianty.

Návrh: „Agregát `Cart` hlídá mimo jiné pravidlo: …“
V angličtině opraveno („among other things“).

**Ověření (potvrzeno, relevance nízká):** Ř. 208–209 jmenují jedno pravidlo (sčítání množství v addItem), hned pak ale mluví o „obou metodách nesoucích invariant“. Druhá z nich, checkout(), hlídá dva další invarianty (prázdný košík, dvojí odbavení), které věta nezmiňuje.

**Lepší oprava:** „Agregát `Cart` hlídá tři pravidla: u stejného `productId` navyšuje množství…, z prázdného košíku objednávka nevznikne a košík se odbaví jen jednou. Obě metody nesoucí invarianty mají plné tělo…“

#### case_study.md – FAQ 1

> strategické (context map)

Malé písmeno nesedí s „Context Map“ jinde v knize.

Návrh: „(Context Map)“.
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Ve FAQ 1 (ř. 1837) stojí „(context map)“ s malým písmenem, zatímco kapitola jinde důsledně píše „Context Map“/„Context Mapa“ (ř. 121, 164, 170, 180, 1812, 1847). Jde o typografickou nekonzistenci.

#### case_study.md – `#architecture`, adresářový strom

> (chybí `MemberRemoved.php`, `AssigneeNotProjectMemberException.php`, `ProjectNotFoundException.php`)

Strom vynechává soubory, na které kód kapitoly spoléhá: `MemberRemoved.php` v `ProjectManagement/Domain/Event/` a obě výjimky v `TaskManagement/Domain/Exception/`, všechny importované v `Project.php` a `AssignTaskHandler.php`.

Návrh: doplnit tyto tři soubory do stromu.
Jde o kód, v angličtině beze změny (strom je blok kódu, počet řádků se nemění).

**Ověření (potvrzeno, relevance nízká):** Strom ProjectManagement/Domain/Event má jen ProjectCreated a MemberAdded. Kód přitom importuje a definuje MemberRemoved (ř. 468, 572, 808, 828). TaskManagement/Domain/Exception má jen InvalidTaskStateTransition a TaskNotFound, AssignTaskHandler ale importuje AssigneeNotProjectMemberException a ProjectNotFoundException (ř. 1126–1127).

#### case_study.md – `#project-model-heading`, za kódem

> `ProjectOwnerCannotBeRemovedException` dědí z `\DomainException`

Strom obsahuje i `SharedKernel/Domain/Exception/DomainException.php` „Základní doménová výjimka“, takže není jasné, která základní třída se myslí.

Návrh: buď „dědí z `App\SharedKernel\Domain\Exception\DomainException`“, nebo základní výjimku ze stromu odstranit.
Jde o kód, v angličtině beze změny.

**Ověření (potvrzeno, relevance nízká):** Strom obsahuje SharedKernel/Domain/Exception/DomainException.php („Základní doménová výjimka“), text ale říká, že výjimka dědí z \DomainException. Odkazovaná kapitola Implementace v Symfony také dědí z \DomainException (InvalidOrderStateTransitionException). Čtenář tak neví, k čemu sdílená třída slouží.

**Lepší oprava:** Jednodušší a konzistentní se zbytkem knihy je odstranit DomainException.php ze stromu SharedKernel, protože žádný kód kapitoly ho nepoužívá. Případně uvést, že sdílená třída sama dědí z \DomainException.

#### ddd_ai.md – `#zaver`

> Fowler a Beck jsou opatrně optimističtí a volají po nových nástrojích a metrikách.

Kapitola ukazuje po nových metrikách volat jen Fowlera. Beck argumentuje disciplínou přes TDD.

Návrh: „…opatrně optimističtí; Fowler volá po nových nástrojích a metrikách, Beck po disciplíně přes testy.“
V angličtině opraveno.

**Ověření (potvrzeno, relevance nízká):** Po nových metrikách volá v kapitole jen Fowler (ř. 168 a tabulka). Beck je v tabulce „TDD jako kontrolní mechanismus; augmented coding“, takže souhrn mu připisuje postoj, který kapitola nedokládá.

#### ddd_ai.md – celá kapitola

> Bounded Contexts (nadpis a FAQ) vs. Bounded Contexty (text)

Čeština míchá dvě podoby množného čísla.

Návrh: používat jednu podobu důsledně.
V angličtině opraveno (všude „Bounded Contexts“).

**Ověření (potvrzeno, relevance nízká):** I v souvislém textu kapitoly se tvary míchají: ř. 55 „samostatné Bounded Contexty“, ř. 127 „Bounded Contexts na tenhle typ problému míří“. Napříč knihou převažuje „Bounded Contexts“ (asi 93 výskytů proti 23).

**Lepší oprava:** Sjednotit na „Bounded Contexts“, které kniha používá převážně. V této kapitole tedy stačí opravit ř. 55, nadpis ai.02 a jeho kotvu neměnit.

#### ddd_ai.md – úvod

> …má vlastní sekci.

Věta neříká, kterou sekci.

Návrh: „…má vlastní [sekci ai.05](#llm-jako-komponenta).“
V angličtině opraveno částečně: doplněno číslo „(ai.05)“, odkaz ne, aby se zachoval počet odkazů.

**Ověření (potvrzeno, relevance nízká):** Úvod (ř. 30) říká „má vlastní sekci“ a neuvádí kterou. Čtenář sekci ai.05 #llm-jako-komponenta musí hledat. Odkaz s číslem sekce to vyřeší.

#### migration_from_crud.md – `#acl-legacy`

> Postup je v kapitole [Architektonické testy](/testovani-ddd#architektonicke-testy)

Odkaz míří na sekci, text ji ale nazývá kapitolou.

Návrh: „Postup popisuje sekce [Architektonické testy](/testovani-ddd#architektonicke-testy) kapitoly Testování DDD.“

**Ověření (potvrzeno, relevance nízká):** Ř. 359–360 píše „v kapitole [Architektonické testy]“, cíl `#architektonicke-testy` je ale sekce 17.08 kapitoly Testování DDD. Označení je nepřesné.

#### microservices_and_ddd.md – `#ops-pravidlo-heading` a `#kdy-modular-heading`

> (orchestrátor, centralizované logging, distributed tracing, …)

Neshoda rodu: „logging“ je mužského rodu a v jednotném čísle. V `#kdy-modular-heading` stejná chyba ve větě „žádné centralizované logging a tracing“.

Návrh: „centralizovaný logging“; v druhém místě „žádný centralizovaný logging ani tracing“.

**Ověření (potvrzeno, relevance nízká):** Na ř. 592 stojí „centralizované logging“ v jednotném čísle, ale „logging“ je mužského rodu, správně je „centralizovaný logging“. Na ř. 119 („žádné centralizované logging a tracing“) jde obhájit množné číslo u dvou souřadných podstatných jmen. Tvar „žádný centralizovaný logging ani tracing“ je ale přirozenější.

#### templates/ddd/glossary.html.twig – `term-port`, `term-stub`, `term-mock`, `term-fake`, `term-event-store`, `term-causation-id`, `term-invariant`

Span jen opakuje heslo („Port (Port)“).

Návrh: tyto spany odstranit.

**Ověření (potvrzeno, relevance nízká):** U Invariant, Port, Event Store, Causation ID, Stub, Mock a Fake span opakuje heslo. Čtenář vidí „Port (Port)“ a index vyhledávání vytvoří titulek „Port (Port)“. Jde o kosmetickou redundanci.

#### templates/ddd/glossary.html.twig – JSON-LD

Chybí `"inLanguage": "cs"` a `mainEntityOfPage.@id` se skládá z `pathInfo`.

Návrh: doplnit `"inLanguage": "cs"` a použít `{{ url('glossary') }}`.

**Ověření (potvrzeno, relevance nízká):** JSON-LD glosáře inLanguage opravdu nemá, ostatní české šablony (index, huby, security_policy) uvádějí „cs-CZ“. Skládání @id z pathInfo ale chybou není, stejný vzor používají cheat_sheet i huby a výsledná URL je bez query stringu.

**Lepší oprava:** Doplnit "inLanguage": "cs-CZ" kvůli shodě s ostatními šablonami (ne "cs"). mainEntityOfPage.@id ponechat.

#### templates/ddd/resources.html.twig – B05

> Implementing DDD, CQRS and Hexagonal Architecture in Symfony

Název článku Jakuba Skowrona vypadá zkráceně; slug URL zní „Elevate your Symfony
projects: implementing DDD, CQRS and hexagonal architecture“.

Návrh: ověřit a použít plný název v obou jazycích. Neověřeno.

**Ověření (potvrzeno, relevance nízká):** Na Medium se článek jmenuje „Elevate Your Symfony Projects: Implementing DDD, CQRS, and Hexagonal Architecture“. Kniha uvádí zkrácený a upravený název s dovětkem „in Symfony“, který originál nemá.

**Lepší oprava:** Použít originální název „Elevate Your Symfony Projects: Implementing DDD, CQRS, and Hexagonal Architecture“.

#### templates/ddd/security_policy.html.twig – meta_description, deck, `#disclosure`

Střídá se „já“ a „my“: meta „jak s nimi nakládáme“, deck „jakým s hlášeními
nakládám“, `#disclosure` „který společně dohodneme“.

Návrh: meta „…a jak se s nimi nakládá.“, v `#disclosure` „…v rozumném časovém
horizontu, na kterém se strany dohodnou.“ (nebo všude „já“).

**Ověření (potvrzeno, relevance nízká):** Meta description říká „nakládáme“, deck „nakládám“, a to je skutečná nekonzistence. Výraz „který společně dohodneme“ v #disclosure je ale inkluzivní plurál (oznamovatel a autor), ten je v pořádku.

**Lepší oprava:** Opravit jen meta: „…a jak se s nimi nakládá.“ (nebo „nakládám“). Formulaci v #disclosure ponechat.

#### templates/ddd/security_policy.html.twig – úvodní odstavec

> chyby v kódu šablon, problematickou závislost, či konfiguraci serveru

Zbytečná čárka před „či“; „konfiguraci serveru“ neříká, co je s ní špatně.

Návrh: „…chyby v kódu šablon, problematickou závislost nebo chybnou konfiguraci serveru.“

**Ověření (potvrzeno, relevance nízká):** Před „či“ v prostém výčtu se čárka nepíše, je to tedy pravopisná chyba (ř. 43–44). Přívlastek „chybnou“ navíc upřesní, co je na konfiguraci špatně.

#### templates/ddd/security_policy.html.twig – callout Kontakt

> hlaste prosím … prosím odložte

„Prosím“ ve dvou sousedních větách.

Návrh: „Veřejné zveřejnění (issue, blogpost) odložte do doby, než bude problém opraven.“

**Ověření (potvrzeno, relevance nízká):** „prosím“ stojí ve dvou sousedních větách calloutu (ř. 49 a 51), což porušuje pravidlo o opakování slov. Navržená oprava je v pořádku.

## Sporné (18)

Diskutabilní nebo neověřitelné – rozhodne autor.

### microservices_and_ddd.md – `#symfony-handler-heading`, kód

> `OrderPlacedReceivedHandler`, `UniqueConstraintViolationException`

Možný problém, neověřeno. `UniqueConstraintViolationException` z vnitřního `doctrine_transaction` obvykle zavře EntityManager. Přijatá zpráva navíc běží přes `command.bus` (výchozí sběrnice) s middlewarem `doctrine_transaction`, jehož vnější flush nebo commit může selhat, i když catch duplicitu spolkne.

Návrh: ověřit v repozitáři ukázek; případně zpracovávat příchozí zprávy na busu bez `doctrine_transaction` nebo po zachycení duplikátu resetovat EntityManager.
Jde o kód, v angličtině beze změny. Neověřeno.

**Ověření (sporné, relevance střední):** Část o zavřeném EntityManageru neplatí: markProcessed() je DBAL insert (outbox_pattern.md ř. 1389), výjimku tedy nevyhodí ORM flush. Zpráva z events_in ale opravdu běží přes default_bus command.bus s doctrine_transaction (ř. 684, 718–722), takže vnořený dispatch je jen savepoint uvnitř vnější transakce. Pokud handler CreateInvoiceForOrder persistuje fakturu před markProcessed(), zůstane po spolknutém duplikátu v UnitOfWork a vnější middleware ji při flush() zapíše, čímž vznikne duplicitní faktura. S DBAL 3 bez savepointů by navíc commit spadl na rollback-only. Bez kódu CreateInvoiceForOrderHandler to nelze rozhodnout jistě.

**Lepší oprava:** Integrační události přijímat na vlastní sběrnici bez doctrine_transaction (např. event.bus) a nastavit to v messenger.yaml billing-svc. Případně po zachycení duplikátu zavolat $em->clear() a v handleru commandu volat markProcessed() před persistem faktury.

### ddd_ai.md – `#testovani` a `#zdroje`

> DHH, The New Stack, 2025

Neověřeno. Citát o „competence draining“ je připsán The New Stack, seznam zdrojů ale uvádí jako zdroj přepis Lex Fridman. Stažený přepis tu větu neobsahuje (možná není doslovná, nebo je při střihu vynechána).

Návrh: ověřit proti audiu; případně změnit zdrojový řádek na „Zdroj citátu „crud monkeys“…; výrok „competence draining…“ přináší referát The New Stack“.
V angličtině neopraveno, ponecháno jako v češtině. Neověřeno.

**Ověření (sporné, relevance střední):** Psaný přepis na lexfridman.com větu „competence draining“ neobsahuje. Ppc.land ji ale řadí k rozhovoru z 12. 7. 2025 s YouTube ID vagyIcmIGOQ, což je právě video Lex Fridman Podcastu, takže zdrojový řádek zřejmě platí (přepis je nejspíš zkrácený). Nesoulad je jinde: citát je podepsán „The New Stack“, kdežto zdroje i text ho řadí k podcastu. Přesné znění v audiu jsem neověřil.

**Lepší oprava:** Podpis citátu změnit na „– DHH, Lex Fridman Podcast, 2025 (via The New Stack)“. Zdrojový řádek ponechat, případně doplnit, že psaný přepis větu nemá.

### basic_concepts.md – `#money`, `Money::subtract()`

Odečtení pod nulu skončí `InvalidArgumentException('Money cannot be negative')`
z konstruktoru. Podle pravidla kapitoly v `#vo-validation` je to porušení
doménového pravidla hlášené jako chyba formátu.

Návrh: jedna věta v textu („Odečtení do záporu skončí výjimkou z konstruktoru;
kontext, který záporné částky potřebuje (dobropisy), si zavede vlastní typ.“),
nebo kontrola s pojmenovanou výjimkou přímo v `subtract()`.

**Ověření (sporné, relevance nízká):** Sekce #vo-validation výslovně řadí „zápornou částku“ mezi porušení formátu, které hlásí konstruktor přes `InvalidArgumentException`, takže kód je s pravidlem kapitoly konzistentní. Zda je odečtení do záporu byznys pravidlo, je otázka modelu. Jednovětá poznámka do textu by pomohla, chybou to ale není.

### context_mapping.md – `#separate-ways`

> odhlášení platí hned, jak požaduje GDPR (čl. 7 odst. 3 a čl. 21 odst. 3)

Články „hned“ nestanoví. Požadují, aby odvolání souhlasu bylo stejně snadné jako
jeho udělení a aby zpracování pro přímý marketing skončilo.

Návrh: „odhlášení je stejně snadné jako přihlášení a zpracování pro přímý marketing
hned končí, jak požaduje GDPR…“

**Ověření (sporné, relevance nízká):** Čl. 7 odst. 3 GDPR požaduje, aby odvolání souhlasu bylo stejně snadné jako jeho udělení. Čl. 21 odst. 3 stanoví, že po námitce se údaje pro přímý marketing „již nezpracovávají“. Slovo „hned“ ani lhůta v článcích nestojí, ale okamžité ukončení zpracování z čl. 21 odst. 3 v praxi vyplývá. Formulace je tedy mírně zjednodušená, nikoli chybná.

**Lepší oprava:** „odhlášení je stejně snadné jako přihlášení a zpracování pro přímý marketing tím končí, jak požaduje GDPR (čl. 7 odst. 3 a čl. 21 odst. 3)…“

### aggregate_design.md – `#symfony-doctrine`, úvod

> Šest pravidel pro Doctrine ORM 3, na která pak navazuje výčet toho, co za vás Doctrine nevymůže:

Věta bez přísudku.

Návrh: „Pro Doctrine ORM 3 platí šest pravidel; po nich následuje výčet toho, co
za vás Doctrine nevymůže:“

**Ověření (sporné, relevance nízká):** Ř. 835–836 je jmenná věta uvozující výčet. V češtině je taková věta před dvojtečkou přípustná, po plné větě s přísudkem ale působí jako torzo. Jde o stylistickou neobratnost, ne o gramatickou chybu.

**Lepší oprava:** „Pro Doctrine ORM 3 platí šest pravidel; za nimi následuje výčet toho, co za vás Doctrine nevymůže:“

### architectural_styles.md – `#clean-pattern-heading`

> `PlaceOrderUseCase::execute()` ≈ `PlaceOrderHandler::__invoke()`

`PlaceOrderHandler` z `#hexagonal-symfony-di-heading` má metodu `handle()`, ne
`__invoke()`. Ta je Messenger podoba z kapitoly CQRS, takže čtenář dostane dvě
signatury téže třídy.

Návrh: „`PlaceOrderUseCase::execute()` ≈ `PlaceOrderHandler::__invoke()` (Messenger podoba handleru z kapitoly CQRS; hexagonální varianta výše má `handle()`)“

**Ověření (sporné, relevance nízká):** Callout výslovně srovnává s CQRS Command Handlerem z kapitoly CQRS (Messenger, __invoke), takže kontext je daný. Ve stejné kapitole ale hexagonální PlaceOrderHandler (ř. 514–521) má handle(), což může čtenáře zmást; upřesnění je neškodné, ne nutné.

### architectural_styles.md – `#srovnani-rozhodnuti-heading`

> do 50 Layered, 50–500 Hexagonal nebo Vertical Slice, nad 200 Clean nebo hybrid

Pásma 200–500 se bez vysvětlení překrývají. Matice v `#srovnani` navíc uvádí
Onion od 100, což otázka vynechává. V angličtině se to neopravovalo, protože
každá oprava by přidala tvrzení, které v originále není.

Návrh: „…50–500 Hexagonal nebo Vertical Slice, nad 200 Clean nebo hybrid (mezi 200 a 500 se pásma překrývají, rozhoduje zkušenost týmu)“, případně sladit pásma s maticí.

**Ověření (sporné, relevance nízká):** Věta je uvozena „Řádově“ a překryv odpovídá matici (Hexagonal/VS 50–500, Clean 200+), takže jde o záměrně hrubé vodítko, ne o rozpor. Vynechání Onion v otázce chybou není; poznámka o překryvu by jen zpřesnila.

### architectural_styles.md – `#hexagonal-kdy-heading` a `#srovnani-rozhodnuti-heading`

> Aplikace s 50–500 endpointy

V rozhodovací otázce se se stejnými čísly píše „Kolik bude use casů“. Endpointy
a use casy se používají, jako by byly zaměnitelné.

Návrh: ustálit jednu jednotku, např. „Aplikace s 50–500 use casy (endpointy)“.

**Ověření (sporné, relevance nízká):** Matice (ř. 1173) a #hexagonal-kdy-heading měří endpointy, rozhodovací otázka (ř. 1195) use casy se stejnými čísly; ř. 661 obojí míchá v jedné odrážce. Mírná nekonzistence jednotek, význam je ale řádově srozumitelný.

### implementation_in_symfony.md – FAQ „Mají doménové operace vyhazovat výjimky…“

> Kontrolery zachytávají jen doménové podtypy, nikdy obecnou Exception.

Ukázka controlleru v `#controller-example-heading` ve skutečnosti zachytává
`HandlerFailedException` a rozbaluje ji.

Návrh: „Kontrolery reagují jen na doménové podtypy (u Messengeru rozbalené z `HandlerFailedException`), obecnou `Exception` nikdy nechytají.“

**Ověření (sporné, relevance nízká):** Controller (ř. 2001) chytá HandlerFailedException, reaguje jen na zabalenou DuplicateEmailException a zbytek vyhazuje dál, takže duch věty („nikdy obecnou Exception“) platí. Doslovné „zachytávají jen doménové podtypy“ je nepřesné, upřesnění o rozbalení z obálky je užitečné, ne nutné.

### implementation_in_symfony.md – `#register-race-heading`

> obě projdou kontrolou (databáze ještě neviděla zápis té druhé)

Není jasné, k jaké registraci se „té druhé“ vztahuje, protože každá z nich
nevidí tu druhou.

Návrh: „obě projdou kontrolou (žádná z nich ještě nevidí zápis té druhé)“

**Ověření (sporné, relevance nízká):** Věta „databáze ještě neviděla zápis té druhé“ se dá číst distributivně (každá nevidí tu druhou) a smysl TOCTOU je z kontextu jasný. Navržená formulace je čitelnější, ale původní není chybná.

### testing_ddd.md – `#pokryti-a-best-practices`, „Konfigurace a spouštění“

> Starší název tedy dál funguje

Není jasné, který soubor je „starší název“.

Návrh: „Starší název `phpunit.xml.dist` tedy dál funguje“.
V angličtině opraveno.

**Ověření (sporné, relevance nízká):** Ř. 1774 vyjmenuje tři názvy a hned dodá „jen má nejnižší prioritu“, takže „starší název“ se dá odvodit (`phpunit.xml.dist` je ve výčtu poslední). Doplnění názvu čtení zpřehlední, chybou to ale není.

### migration_from_crud.md – `#before-after-heading`, `User::activate()`

> (každý stav jiný než `PendingVerification` vyhodí `UserAlreadyActivatedException`)

Chyba v chování kódu. Zablokovaný účet (`Blocked`) není „již aktivovaný“. Navíc `reconstitute()` se stavem PendingVerification a tokenem `null` skončí voláním `null->equals()`, tedy fatální chybou, přitom legacy translator `verification_token` NULL připouští.

Návrh: rozlišit `Blocked`/`Inactive` vlastní výjimkou a ošetřit `verificationToken === null` (např. `InvalidVerificationTokenException`). Opravit v repozitáři ukázek i v obou jazycích.
Jde o kód, v angličtině beze změny.

**Ověření (sporné, relevance nízká):** Tvrzení o fatální chybě neplatí. Konstruktor dělá `$this->verificationToken = $verificationToken ?? VerificationToken::generate();` (ř. ~660), takže `reconstitute()` s tokenem `null` vygeneruje nový token a k `null->equals()` nedojde. Pravdivá je jen sémantická drobnost: u stavu `Blocked`/`Inactive` vyhodí `activate()` výjimku `UserAlreadyActivatedException`, jejíž zpráva „already activated“ nesedí.

**Lepší oprava:** Ošetření `null` netřeba. Pokud se má něco opravit, jen u stavů `Blocked`/`Inactive` vyhodit vlastní výjimku (např. `UserCannotBeActivatedException`), a to nejdřív v repozitáři ukázek a pak v obou jazycích. Jiná a možná podstatnější vada: tichá generace nového tokenu při rekonstituci zneplatní legacy aktivační odkaz, což komentář v `reconstitute()` sám popisuje jako problém.

### migration_from_crud.md – `#cqrs-postupne`, „Začít s Command stranou“

> Čtení může zpočátku zůstat na přímých Doctrine dotazech; optimalizované SQL jako read model je … plnohodnotný trvalý stav, ne provizorium.

„Zpočátku“ naznačuje dočasný stav, druhá polovina věty říká, že je trvalý.

Návrh: „Čtení může zůstat na přímých Doctrine dotazech; optimalizované SQL jako read model…“
V angličtině přeloženo věrně.

**Ověření (sporné, relevance nízká):** Na ř. 1068–1069 znamená „zpočátku“ dočasnost a druhá polovina věty mluví o trvalém stavu. Dá se to ale číst i tak, že jde o dvě různé věci: Doctrine dotazy jako výchozí bod a optimalizované SQL jako trvalý read model. Formulace je nejasná, chybou v pravém smyslu ale není.

**Lepší oprava:** Buď vypustit „zpočátku“, nebo rozdělit do dvou vět: „Čtení může zůstat na přímých Doctrine dotazech. Optimalizované SQL jako read model je v DDD systému plnohodnotný trvalý stav, ne provizorium.“

### microservices_and_ddd.md – `#kdy-rozdelit-heading`

> Detail v [Team Topologies](/team-topologies) (Skelton & Pais 2019).

Text odkazu jmenuje knihu, odkaz ale vede na kapitolu „Conway's Law a Team Topologies“.

Návrh: „Detail v kapitole [Conway's Law a Team Topologies](/team-topologies) (podle Skeltona a Paise 2019).“
V angličtině opraveno.

**Ověření (sporné, relevance nízká):** Odkaz vede na kapitolu „Conway's Law a Team Topologies“ (/team-topologies) a ta knihu Skeltona a Paise rozebírá. Text odkazu se jménem knihy a citací ale může vzbudit dojem, že odkaz vede přímo na knihu. Je to drobná nejasnost, ne chyba.

### microservices_and_ddd.md – `#proc-distributed-monolith-heading`

> Vnitřní volání monolitu je volání funkce (~µs) … Rozdíl tří řádů

Volání funkce v rámci procesu trvá nanosekundy, ne mikrosekundy, takže skutečný rozdíl proti ~ms je větší než tři řády. Tvrzení rozdíl podhodnocuje.

Návrh: „(~ns až µs) … Rozdíl tří až šesti řádů“.
V angličtině neopraveno (ponecháno autorovi k rozhodnutí).

**Ověření (sporné, relevance nízká):** Volání metody v PHP trvá řádově desítky až stovky ns, „~µs“ je tedy horní odhad (platí spíš pro volání, které dělá nějakou práci). Uvedená čísla jsou vnitřně konzistentní: µs proti ms jsou tři řády a 10 volání dá desítky ms. Rozdíl je spíš podhodnocený než nadsazený, tvrzení tedy čtenáře neklame v neprospěch argumentu.

### anti_patterns.md – `#infra-spravne-heading`, kód

> `new UserNotFoundException($command->userId)`

Dvě chyby. „Tenký“ `UserController` leží v namespace `App\UserManagement\Registration\Command` a chybí mu `use` pro `MessageBusInterface` a `ActivateUser`. A výjimka bere syrový string v konstruktoru, zatímco ostatní výjimky knihy mají pojmenované konstruktory typu `::forUser(UserId)`.

Návrh: dát controlleru vlastní blok s `namespace App\UserManagement\Registration\Controller;` a chybějícími importy; použít `UserNotFoundException::withId(new UserId(...))`.
Jde o kód, v angličtině beze změny.

**Ověření (sporné, relevance nízká):** Tvrzení o chybějících importech neplatí. UserController je ve stejném bloku jako namespace App\UserManagement\Registration\Command, kde už je use MessageBusInterface, a ActivateUser leží ve stejném namespace. Controller v namespace Command je jen nepěkná zkratka výřezu. UserNotFoundException se jinde v knize nedefinuje, konstruktor se stringem tedy chybou není, jen se liší od stylu OrderNotFoundException::withId().

### when_not_to_use_ddd.md – `#crud-compare-heading`, kód

> `private array $domainEvents = []` a `Article::create`

Předimenzovaný příklad `Article` nepoužívá API knihy, tedy `AggregateRoot::record()`. Je to obhajitelné, protože jde o záměrný anti-vzor.

Návrh, jen pokud se konzistence chce: `final class Article extends AggregateRoot` a `$this->record(new ArticleRenamed(...))`.
Jde o kód, v angličtině beze změny.

**Ověření (sporné, relevance nízká):** Ukázka je záměrný anti-vzor (over-engineering CRUDu), ale CLAUDE.md říká „All examples use this API“ (AggregateRoot::record). Vlastní pole $domainEvents i Article::create nic nerozbíjí a pro pointu ukázky je to jedno. Sjednocení je otázkou důslednosti, ne korektnosti.

### ddd_ai.md – `#testovani`

> Kent Beck, autor TDD a Extreme Programming

Beck TDD znovuobjevil a zpopularizoval, není jeho jediným autorem.

Návrh: „Kent Beck, který TDD zpopularizoval a stojí za Extreme Programming“.
V angličtině opraveno („who popularized TDD and created Extreme Programming“).

**Ověření (sporné, relevance nízká):** Beck o sobě říká, že TDD „znovuobjevil“, ale běžně se uvádí jako jeho tvůrce a „autor TDD“ je obvyklá zkratka. Přesnější formulace neuškodí, chybou to však není.

**Lepší oprava:** „Kent Beck, tvůrce Extreme Programming, který TDD zpopularizoval,“

## Nepotvrzené (36)

Ověření ukázalo, že nejde o chybu (preference, citace už neplatí, text je v kontextu v pořádku). Ponecháno pro úplnost.

### basic_concepts.md – `#aggregates`, `Order::cancel()`

Guard pokrývá jen stavy Shipped a Delivered. Už zrušenou objednávku lze zrušit
znovu bez chyby.

Návrh: přidat `OrderStatus::Cancelled` do seznamu v `in_array`, nebo samostatnou
kontrolu před přechodem.

**Ověření (nepotvrzeno, relevance nízká):** V basic_concepts má `cancel()` podobu bez událostí, takže opakované storno jen znovu nastaví stav `Cancelled` a chová se idempotentně. Kanonický agregát v aggregate_design.md (ř. 627–630) opakované storno záměrně bere jako no-op, ne jako chybu, takže navrhované vyhození výjimky by se s ním rozešlo. Skutečná chyba je v event_storming.md ř. 324–336: tam opakované storno zaznamená druhou `OrderCancelled`.

**Lepší oprava:** V basic_concepts nic neměnit. V event_storming.md doplnit před `record()` stejnou idempotentní větev jako v aggregate_design (`if ($this->status === OrderStatus::Cancelled) { return; }`).

### basic_concepts.md – `#value-objects`

> Hodnotový objekt nemá identitu… Evans ho proto doporučuje držet neměnný

„Proto“ je volná kauzalita. Absence identity neměnnost umožňuje, nevyžaduje.

Návrh: „Protože nemá identitu, nic nebrání držet ho neměnný, a Evans to doporučuje.“

**Ověření (nepotvrzeno, relevance nízká):** Evans neměnnost hodnotových objektů opravdu odvozuje z toho, že nemají identitu: jdou volně sdílet a nahrazovat (DDD Reference: „treat it as immutable“). Kauzální „proto“ tak jeho úvahu věrně zkracuje. Jde o stylistickou preferenci.

### team_topologies.md – `#bc-team-boundary`

> Opačně to podle Vernona jde: jeden tým může mít na starosti více Bounded Contexts.

„Opačně to jde“ je těžkopádné a dvojznačné.

Návrh: „Opačný poměr Vernon připouští: jeden tým může mít na starosti více Bounded Contexts.“

**Ověření (nepotvrzeno, relevance nízká):** V kontextu („Bounded Context má patřit jedinému týmu. Opačně to podle Vernona jde: jeden tým může mít…“) je význam jednoznačný, protože dvojtečka ho hned vysvětluje. Jde o stylistickou preferenci.

### subdomains.md – `#too-many-cores-heading`

> máte 5 Core domén

Zbytek kapitoly píše „Core subdomén“.

Návrh: „Když test říká, že máte 5 Core subdomén“.

**Ověření (nepotvrzeno, relevance nízká):** „Core domén“ je běžný český plurál termínu Core Domain, který kapitola používá v nadpisech i v textu. Kapitola střídá „Core Domain“ a „Core subdoména“ záměrně, chyba to není. Kotva se změnou textu nadpisu nemění, takže úprava je možná jen jako sjednocení.

### subdomains.md – FAQ 1

> sekci 02.05 Mapování subdomén na BC

Text odkazu neodpovídá nadpisu „Mapování subdomén na Bounded Contexts“.

Návrh: použít celé znění nadpisu.

**Ověření (nepotvrzeno, relevance nízká):** Zkratka BC se v kapitole běžně používá a odkaz vede na správnou kotvu #subdomeny-na-bc. Zkrácený text odkazu chybou není.

### subdomains.md – `#symfony-implications`

> od kapitoly o základních konceptech

Volný odkaz bez linku.

Návrh: „od [kapitoly Základní koncepty DDD](/zakladni-koncepty)“.

**Ověření (nepotvrzeno, relevance nízká):** Zmínka bez odkazu nic neporušuje a CLAUDE.md odkaz nevyžaduje. Odkaz `/zakladni-koncepty` by čtenáři pomohl, je to ale jen vylepšení.

### event_storming.md – `#pl-postup`, krok 4

> Po `PaymentRequested` volám Stripe, čekám na…

Jediný krok v první osobě.

Návrh: „Po `PaymentRequested` systém volá Stripe a čeká na `StripePaymentSucceeded`.“

**Ověření (nepotvrzeno, relevance nízká):** Věta v uvozovkách je ukázka toho, co účastník na workshopu říká nebo píše na lístek. Okolní kroky také citují promluvy („Kdykoliv OrderPlaced, pošli…“). Nejde o osobní komentář autora, takže voice pravidla porušena nejsou.

### lesser_known_patterns.md – `#spec-query-kombinatory`

> `happyr/doctrine-specification` má přes 900 tisíc instalací

Číslo zastarává a nemá zdroj.

Návrh: číslo vypustit, nebo doplnit datum („podle Packagistu k 2026-09“).

**Ověření (nepotvrzeno, relevance nízká):** Podle Packagist API má balíček dnes 987 986 instalací, takže tvrzení „přes 900 tisíc“ platí. Údaj sice časem zastará, chyba to ale není a výrok je ověřitelný.

### lesser_known_patterns.md – `#vernon-rule-heading`

Callout má `type="pattern"`, obsahem je ale atribuce zdroje, ne doporučený vzor.

Návrh: `type="note"`.

**Ověření (nepotvrzeno, relevance nízká):** Callout (ř. 1232–1252) nekončí jen atribucí, ale doporučením („V PHP 8.4 z toho plyne: privátní konstruktor a statické `::place()`… Factory class až tehdy…“). Typ `pattern` je proto obhajitelný a změna je věcí vkusu.

### aggregate_design.md – odkazy na sekce (`#invariants`, `#transactional-consistency`, FAQ)

Názvy sekcí v odkazech nesedí s nadpisy:
- „Mapování v Doctrine ORM 3“, „[Mapování v Doctrine](#symfony-doctrine)“ → „Mapování v Symfony 8 a Doctrine ORM 3“
- „Velikost agregátu“ → „Velikost agregátu a její dopady“
- „Transakční konzistence“ → „Transakční konzistence: jeden agregát na transakci“
- „Strategie referencování“ → „Strategie referencování napříč agregáty“
- „Postup návrhu“, „[Postup návrhu](#workflow)“ → „Postup návrhu krok za krokem“
- „Checklist“ → „Checklist návrhu agregátu“

Návrh: plné znění nadpisu, nebo odkaz přeformulovat jako volný.

**Ověření (nepotvrzeno, relevance nízká):** Odkazy typu „sekce Velikost agregátu“ nebo „[Postup návrhu](#workflow)“ jsou běžné zkrácené pojmenování a vedou na správné kotvy. Nikoho nematou a plné znění nadpisu je jen věc preference.

### architectural_styles.md – `#symfony-messenger-heading`

> Díky `allow_no_handlers: false` se dotaz bez handleru prozradí hned při dispatchi.

`query.bus` v konfiguraci `allow_no_handlers` vůbec nenastavuje. Věta působí,
jako by bylo nastaveno, ale jde o výchozí hodnotu.

Návrh: „Díky výchozímu `allow_no_handlers: false` se dotaz bez handleru prozradí hned při dispatchi.“

V angličtině opraveno.

**Ověření (nepotvrzeno, relevance nízká):** Předchozí věta výslovně říká, že query.bus „si vystačí s výchozím chováním“, a allow_no_handlers je ve Symfony skutečně výchozí false. Tvrzení je věcně správné a kontext jasný; doplnění „výchozímu“ je jen stylistické.

### architectural_styles.md – `#hexagonal-symfony-di-heading`

> (viz [Konfigurace per-context](#symfony-config-heading))

Text odkazu neodpovídá celému nadpisu „Konfigurace per-context v Symfony 8“.

Návrh: „(viz [Konfigurace per-context v Symfony 8](#symfony-config-heading))“

**Ověření (nepotvrzeno, relevance nízká):** Zkrácený text odkazu (ř. 458) jednoznačně identifikuje cíl a anchor #symfony-config-heading existuje. Pravidla knihy přesné opakování nadpisu v textu odkazu nevyžadují.

### architectural_styles.md – `#hybrid-priklad-heading` (drobnost)

> Klasifikace kontextů sleduje e-shop z kapitoly [Subdomény](/subdomeny#subdomeny-na-bc)

Odkaz míří na sekci, ale text jmenuje celou kapitolu a „Subdomény“ není přesný
název kapitoly.

Návrh: „…e-shop ze sekce [Mapování subdomén na Bounded Contexts](/subdomeny#subdomeny-na-bc) kapitoly Subdomény“ (použít přesný český nadpis sekce 02.05).

**Ověření (nepotvrzeno, relevance nízká):** „Subdomény“ je běžná zkrácená podoba názvu kapitoly („Subdomény: Core, Supporting, Generic“) a odkaz míří na sekci 02.05, kde je e-shop s tabulkou. Jde o vkus.

### implementation_in_symfony.md – texty odkazů neodpovídající nadpisům

> sekce [Persisted Object Pattern]

Týká se `#mapping-volba-heading` („sekce [Persisted Object Pattern]“),
`#doctrine-custom-types` („v sekci [Persisted Object Pattern]“),
`#doctrine-hydration-heading` („v sekci [Doctrine custom types]“) a FAQ („sekci
Aplikační služby“, „sekci Strategie zpracování chyb“). Skutečné nadpisy jsou
„Persisted Object Pattern – oddělený persistence model“, „Doctrine custom types
pro Value Objects“, „Implementace aplikačních služeb“ a „Strategie zpracování
chyb v DDD“.

Návrh: použít přesné nadpisy, např. „v sekci [Doctrine custom types pro Value Objects](#doctrine-custom-types)“ a „v sekci [Implementace aplikačních služeb](#application-services)“.

**Ověření (nepotvrzeno, relevance nízká):** Zkrácené texty odkazů (Persisted Object Pattern, Doctrine custom types, Aplikační služby, Strategie zpracování chyb) jednoznačně odpovídají cílovým sekcím a anchory existují. Pravidla knihy shodu s celým nadpisem nevyžadují; jde o preferenci.

### cqrs.md – `#query-bus-example-heading`, komentář

> Read model se ptá po customerId

Pole dotazu i read repozitář pracují s `userId`. Kód mlčky předpokládá
`userId == customerId` a komentář to neříká. Jde jen o komentář, přeložil se věrně.

Návrh: „Read model hledá podle identity agregátu (userId, v knize totožné s customerId)…“

**Ověření (nepotvrzeno, relevance nízká):** Komentář říká, že read model hledá podle customerId, a kód předává `customerId()->value` do pole `userId`. SQL read repozitáře (ř. 716–717 `o.customer_id = u.id`) ukazuje, že identita uživatele a zákazníka je stejná, takže kód je konzistentní. Upřesnění by bylo kosmetické.

### outbox_pattern.md – `#place-order-handler-heading`, komentář v `PlaceOrder`

> musí odchytit kontroler (viz 12.12) a přeložit na 422

V kapitole 15 „12.12“ neukazuje jasně kam, míní se sekce kapitoly CQRS. Počet
řádků se změnou nemění.

Návrh: „(viz CQRS, sekce 12.12)“

**Ověření (nepotvrzeno, relevance nízká):** Čísla sekcí v knize nesou prefix kapitoly, takže „12.12“ jednoznačně ukazuje na CQRS 12.12. Ta 422 při ValidationFailedException opravdu ukazuje (cqrs.md ř. 1440–1457). Stejný styl odkazů v komentářích používají i jiné kapitoly („viz 06.04“, „viz 16.04“).

### performance_aspects.md – `#cachovani` („Cache invalidace při doménových událostech“)

> Když agregát změní stav a nahraje doménovou událost…

Nekonzistentní pojem. Také „jeho `changeEmail()` žádnou událost nenahrává“.
Kniha používá „zaznamenat událost“ (`record()`), „nahrát“ se čte jako upload.

Návrh: „…a zaznamená doménovou událost…“, „…žádnou událost nezaznamenává“.

**Ověření (nepotvrzeno, relevance nízká):** Pro record() kniha soustavně používá „nahrávat“: aggregate_design ř. 776, implementation_in_symfony ř. 330, testing_ddd ř. 267 a 543, practical_examples ř. 419 a 570, sagas ř. 1244. Performance_aspects je s tím v souladu, nekonzistence tu není.

### performance_aspects.md – `#replicy-pooling-heading`

> [CQRS – eventual consistency v UI](/cqrs#eventual-consistency)

Text odkazu neodpovídá cílovému nadpisu „Eventual Consistency v praxi“.

Návrh: „[CQRS – Eventual Consistency v praxi](/cqrs#eventual-consistency)“

**Ověření (nepotvrzeno, relevance nízká):** Cílová sekce cqrs#eventual-consistency obsahuje podsekci „Strategie řešení v UI“, takže text odkazu obsah cíle popisuje přesně. Text odkazu nemusí doslovně opakovat nadpis.

### testing_ddd.md – `#test-doubles`, „Testovací data“

> (motivace opakuje `User::register(...)`, následný builder je ale `OrderBuilder`)

Čtenář se může ptát, proč se problém ukazuje na `User` a řeší na `Order`.

Návrh: doplnit větu „Ukázka builderu níže pracuje s agregátem `Order`, na kterém vzor předvádějí i autoři.“
V angličtině opraveno (věta doplněna).

**Ověření (nepotvrzeno, relevance nízká):** Text už to vysvětluje. Ř. 866 říká, že autoři metodu ukazují „právě na `OrderBuilder` s metodou `anOrder()`“, a právě proto ukázka přechází na Order. Navrhovaná věta by to jen zopakovala.

### testing_ddd.md – `#architektonicke-testy`, phparkitect

> `vendor/bin/phparkitect generate-baseline` a `prune-baseline`

Neověřeno. Baseline se podle překladatele generuje přes `check --generate-baseline` a příkaz `prune-baseline` snad neexistuje.

Návrh: ověřit proti README phparkitectu a případně nahradit `vendor/bin/phparkitect check --generate-baseline`.
Jde o kód, v angličtině beze změny. Neověřeno.

**Ověření (nepotvrzeno, relevance nízká):** Překladatel se mýlí. Aktuální README phparkitectu uvádí samostatné příkazy `phparkitect generate-baseline` (zapíše `phparkitect-baseline.json`) i `phparkitect prune-baseline`. Starší volba `check --generate-baseline` už podle README selže s odkazem na nový příkaz. Kód v knize je správně.

### testing_ddd.md – `#test-doubles` (drobnost)

> `SilneHeslo123!` a `SilneHeslo123`

Testovací hesla se mísí ve dvou podobách. Testům to nevadí, jen to působí neuklizeně.

Návrh: sjednotit.
Jde o kód, v angličtině zachováno stejné míchání.

**Ověření (nepotvrzeno, relevance nízká):** Obě hesla splní validaci `Assert\Length(min: 12)` (13 a 14 znaků), testy tedy fungují. Míchání dvou podob je čistě kosmetické a chybou není.

### ddd_pain_points.md – `#b1-outbox`, FAQ „Jak řešit Outbox Pattern…“

> Kombinace s idempotentními konzumenty zajišťuje at-least-once doručení bez duplicit na straně zpracování.

Věta míchá, kdo co zaručuje. At-least-once doručení zajišťuje outbox, duplicitnímu zpracování brání idempotentní konzumenti.

Návrh: „Outbox sám zaručuje doručení at-least-once; idempotentní konzumenti zajistí, že opakované doručení nezpůsobí duplicitní zpracování.“
V angličtině opraveno.

**Ověření (nepotvrzeno, relevance nízká):** Věta říká, že kombinace outboxu a idempotentních konzumentů dává doručení at-least-once bez duplicitního zpracování, a to je věcně správně. Návrh jen rozepisuje, co zajišťuje která část. Je o něco jasnější, chybu ale neopravuje.

### ddd_pain_points.md – `#d2-code-heading`

> StateProcessor jako adapter k Application Service

Processor odesílá command na sběrnici, nevolá Application Service. Totéž platí pro „adaptéry k Application Services“.

Návrh: „StateProcessor jako adaptér k aplikační vrstvě“.
V angličtině opraveno ve větě; text nadpisu je přeložen doslova kvůli shodě s češtinou.

**Ověření (nepotvrzeno, relevance nízká):** Kniha command handler výslovně ztotožňuje s Application Service (architectural_styles.md ř. 846, case_study.md, event_storming.md ř. 205). Processor, který odesílá command na sběrnici k handleru, je tedy v terminologii knihy adaptér k Application Service. Jedinou drobností je anglický pravopis „adapter“ místo „adaptér“ v nadpisu.

### ddd_pain_points.md – `#e1-management`

> metrika „bugů na tisíc řádků“ je u refaktoringu zavádějící sama o sobě

Metrika se objeví odnikud. V tabulce není, čtenář tedy neví, proč se odmítá.

Návrh: „Oblíbená metrika „bugů na tisíc řádků“ chybí v tabulce záměrně: u refaktoringu je zavádějící sama o sobě, mění se jí jmenovatel.“
V angličtině přeloženo tak, jak je.

**Ověření (nepotvrzeno, relevance nízká):** Věta jmenuje metriku „bugů na tisíc řádků“ a hned zdůvodňuje, proč je u refaktoringu zavádějící (mění se jmenovatel). Je to obecně známá metrika a z kontextu je jasné, proč v tabulce chybí. Návrh je stylistická preference.

### anti_patterns.md – `#agregat-spravny-heading`, kód

> `EmptyOrderException::cannotBePlaced()` v `totalAmount()` vs. `::cannotConfirm()` v `confirm()`

Pro tutéž situaci prázdné objednávky existují dva názvy a „cannot be placed“ se k výpočtu součtu nehodí.

Návrh: použít na obou místech jeden pojmenovaný konstruktor, např. `EmptyOrderException::noItems()`.
Jde o kód, v angličtině beze změny.

**Ověření (nepotvrzeno, relevance nízká):** Kanonická EmptyOrderException (implementation_in_symfony.md ř. 1599) definuje obě továrny, cannotConfirm() i cannotBePlaced(). Zpráva té druhé („Order must contain at least one item.“) k prázdné objednávce v totalAmount() sedí. Přejmenování na noItems() by výřez odchýlilo od kanonické třídy.

### when_not_to_use_ddd.md – `#when-ddd-fits`

> Tam, kde neplatí ani většina z pěti podmínek

Větu lze číst jako „kde neplatí ani většina“.

Návrh: „Tam, kde většina z pěti podmínek neplatí“.
V angličtině opraveno („Where most of the five conditions do not hold“).

**Ověření (nepotvrzeno, relevance nízká):** „Kde neplatí ani většina z pěti podmínek“ znamená, že neplatí ani tři, tedy většina neplatí. Obě čtení vedou ke stejnému významu, takže jde o stylistickou preferenci. Navržená formulace je o něco přímější, ale chybou původní věta není.

### when_not_to_use_ddd.md – `#startup` a `#no-knowledge`

> [Bounded Contextů](/zakladni-koncepty) a [agregáty, Bounded Contexty, …](/zakladni-koncepty)

Odkaz na Bounded Context vede na kapitolu o stavebních blocích. Ta sice má sekci `#bounded-contexts`, strategické vysvětlení je ale v `/context-mapping` nebo `/co-je-ddd`.

Návrh: odkaz „Bounded Contextů“ vést na `/zakladni-koncepty#bounded-contexts`.
V angličtině neopraveno, cesty odkazů zůstávají.

**Ověření (nepotvrzeno, relevance nízká):** Odkaz /zakladni-koncepty (basic_concepts.md) je funkční a kapitola začíná sekcí 06.01 Bounded Contexts {#bounded-contexts}. Na ř. 293 odkaz pokrývá výčet více pojmů, takže míří správně na celou kapitolu. Doplnit kotvu #bounded-contexts na ř. 161 je drobné zlepšení, ne oprava chyby.

### when_not_to_use_ddd.md – `#migration-paradox-heading`

> O obětování architektury rozhoduje tým, který ji napsal.

Neověřeno. Výrok je připsán Fowlerovu článku *Sacrificial Architecture*, překladatel ho z paměti nepotvrdil a článek nezkontroloval.

Návrh: ověřit zdroj; pokud tam věta není, přepsat jako parafrázi bez „rozhoduje“.
V angličtině přeloženo tak, jak je. Neověřeno.

**Ověření (nepotvrzeno, relevance nízká):** Fowlerův článek Sacrificial Architecture obsahuje větu „The team that writes the sacrificial architecture is the team that decides it's time to sacrifice it.“ Česká věta je věrná parafráze. Druhý výrok o modularitě („Good modularity is a vital part of a healthy code base“) také sedí.

### practical_examples.md – tatáž odpověď ve FAQ

> Doporučená dlouhodobá architektura v kapitole …

Větě chybí sloveso.

Návrh: „Doporučenou dlouhodobou architekturu popisuje kapitola …“
V angličtině opraveno.

**Ověření (nepotvrzeno, relevance nízká):** Jde o eliptickou větu bez slovesa, jakou kniha ve FAQ používá soustavně („Podrobněji v sekci…“, „Konkrétní požadavky v sekci Požadavky“). Gramaticky ani stylově vůči pravidlům knihy to chyba není.

### ddd_ai.md – `#testovani`, citát Fowlera

> You've got to treat every slice as a PR from a rather dodgy collaborator…

Neověřeno. Přesné znění se nepodařilo ověřit.

Návrh: zkontrolovat proti podcastu nebo článku; pokud to nejde potvrdit, parafrázovat (Fowler radí brát každý kus vygenerované práce jako PR od velmi produktivního, ale nedůvěryhodného spolupracovníka).
V angličtině parafrázováno. Neověřeno.

**Ověření (nepotvrzeno, relevance nízká):** Citát je ověřený. Přepis podcastu The Pragmatic Engineer (How AI will change software engineering, 29:43) obsahuje „You've got to treat every slice as a PR from a rather dodgy collaborator who's very productive in the lines of code…“. Liší se jen interpunkcí v části „lines-of-code sense“. Parafráze není nutná.

### ddd_ai.md – `#komplexita-vs-crud`

> over-complicating things

V přepisu je „over complicating“ bez pomlčky. K atribuci chybí rok.

Návrh: shodovat se s přepisem a doplnit rok: „– DHH, Lex Fridman Podcast, 2025“.
V angličtině opraveno obojí.

**Ověření (nepotvrzeno, relevance nízká):** Přepis na lexfridman.com obsahuje obě podoby: „over complicating“ v úvodní ukázce a „over-complicating“ v hlavním textu. Pomlčka tedy chybou není. Chybějící rok pod citátem je jen kosmetická nekonzistence, rok 2025 uvádí text kapitoly i seznam zdrojů.

**Lepší oprava:** Volitelně doplnit rok: „– DHH, Lex Fridman Podcast, 2025“. Pomlčku ponechat.

### migration_from_crud.md – `#rizika-a-doporuceni`, „Proč migrace selhávají“

> [Knowledge silos](/ddd-v-praxi-kde-to-boli#e3-silos)

Text odkazu neodpovídá nadpisu cíle „Knowledge silos a bus factor“.

Návrh: „[Knowledge silos a bus factor](/ddd-v-praxi-kde-to-boli#e3-silos)“.

**Ověření (nepotvrzeno, relevance nízká):** Na ř. 1464–1465 věta „Bus factor a knowledge silos rozebírá sekce [Knowledge silos]“ jasně ukazuje na správný cíl `#e3-silos` (nadpis „Knowledge silos a bus factor“). Zkrácený text odkazu nikoho nezmate, plný nadpis by „bus factor“ zopakoval podruhé ve větě.

### migration_from_crud.md – `#bezpecne-zmeny` (Parallel Change)

> popisuje ji čtyřfázová migrace dat v sekci [Strangler Fig Pattern](#strangler-fig)

Čtyřfázová migrace dat leží v sekci `#datova-migrace-strangler-heading`, ne v sekci Strangler Fig Pattern.

Návrh: odkaz zacílit na `#datova-migrace-strangler-heading` (změnit v obou jazycích současně).

**Ověření (nepotvrzeno, relevance nízká):** Čtyřfázová migrace dat (`#datova-migrace-strangler-heading`, ř. 196) je podsekcí oddílu 18.02 Strangler Fig Pattern (ř. 103), tvrzení „v sekci Strangler Fig Pattern“ je tedy pravdivé. Přesnější kotva by čtenáři pomohla, chybou to ale není.

**Lepší oprava:** Volitelně: „popisuje ji [čtyřfázová migrace dat](#datova-migrace-strangler-heading) u Strangler Fig“, v obou jazycích současně.

### templates/ddd/glossary.html.twig – `term-big-ball-of-mud`, `term-anemicky-model`, `term-primitive-obsession`

> `<span class="term-en">(… – anti-vzor)</span>`

Span `term-en` drží „anti-vzor“. Parser vyhledávacího indexu ho čte jako anglický
název, takže se „anti-vzor“ indexuje jako anglický termín.

Návrh: ze spanů „anti-vzor“ vypustit (např. `<span class="term-en">(Anemic Domain Model)</span>`)
a to, že jde o anti-vzor, říct v definici.

**Ověření (nepotvrzeno, relevance nízká):** SearchIndexBuilder obsah spanu jen připojí do závorky k titulku: „Big Ball of Mud (anti-vzor)“. Ve výsledku hledání to vypadá dobře a dotaz „anti-vzor“ je dokonce najde. Nejde o chybu, nanejvýš o nepřesný název CSS třídy.

### templates/ddd/glossary.html.twig – `term-klicova-domena`, `term-podporna-subdomena`, `term-genericka-subdomena`, `term-vsudypritomny-jazyk` a další

Heslo je anglicky a span `term-en` drží český název („(jádrová doména)“) – opak
toho, co název třídy říká.

Návrh: v komentáři parseru uvést, že span znamená „druhý jazyk“, nebo pořadí prohodit.

**Ověření (nepotvrzeno, relevance nízká):** Čtenář ani vyhledávání chybu nevidí: „Core Domain (jádrová doména)“ funguje jako dvojjazyčný titulek. Nesedí jen sémantika názvu třídy term-en, což je interní kosmetika. Případně stačí upřesnit komentář v SearchIndexBuilder.php (ř. 146).

### templates/ddd/cheat_sheet.html.twig – `#must-read`

> Zdroje a další četba

Text odkazu nesedí s katalogovým názvem „Zdroje“ (`resources`).

Návrh: „na samostatné stránce <a>Zdroje</a>“, nebo ponechat, pokud H1 stránky
skutečně zní „Zdroje a další četba“.

**Ověření (nepotvrzeno, relevance nízká):** Stránka resources má v H1, breadcrumbu i title „Zdroje a další četba“. Text odkazu v cheat sheetu (ř. 402) s ní tedy souhlasí, „Zdroje“ je jen krátký název v katalogu.

## Vyřešené

(zatím nic)
