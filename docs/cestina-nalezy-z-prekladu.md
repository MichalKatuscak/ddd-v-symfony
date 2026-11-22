# Nálezy v české verzi z překladu do angličtiny

Při překladu a recenzi anglické verze se objevují místa, kde má problém už
český originál: nejasná nebo nelogická věta, věcná chyba, nekonzistentní pojem,
rozbitý odkaz. Překlad je opravuje jen v angličtině. Česká verze se upravuje
zvlášť, podle tohoto seznamu.

Formát: kapitola (soubor), kotva sekce, citace, problém, návrh.

## Otevřené

### what_is_ddd.md – `#priklad-selhani-heading`

> Pravidla, která doménový expert nezná, nemůže nikdo modelovat.

Ilustrativní scénář popisuje projekt **bez** doménového experta, takže věta
o tom, co expert „nezná“, nedává smysl. Ponaučení má říkat, že pravidla, která
v týmu nikdo nezná, nejde modelovat.

Návrh: „Pravidla, která v týmu nikdo nezná, nejde modelovat.“
(Anglicky: „Rules that nobody on the team knows cannot be modeled.“)

### basic_concepts.md – `#aggregates`, `Order::totalAmount()`

> `throw EmptyOrderException::cannotBePlaced();`

Výpočet součtu není „umístění“ objednávky, zpráva výjimky volajícího mate.

Návrh: vlastní factory výjimky, např. `EmptyOrderException::hasNoTotal()`, nebo
`totalAmount()` s parametrem měny, který vrátí `Money::zero()`. Při změně
upravit i výčet factory metod v `/implementace-v-symfony#custom-exception-heading`.

### basic_concepts.md – `#aggregates`, `Order::cancel()`

Guard pokrývá jen stavy Shipped a Delivered. Už zrušenou objednávku lze zrušit
znovu bez chyby.

Návrh: přidat `OrderStatus::Cancelled` do seznamu v `in_array`, nebo samostatnou
kontrolu před přechodem.

### basic_concepts.md – `#money`, `Money::subtract()`

Odečtení pod nulu skončí `InvalidArgumentException('Money cannot be negative')`
z konstruktoru. Podle pravidla kapitoly v `#vo-validation` je to porušení
doménového pravidla hlášené jako chyba formátu.

Návrh: jedna věta v textu („Odečtení do záporu skončí výjimkou z konstruktoru;
kontext, který záporné částky potřebuje (dobropisy), si zavede vlastní typ.“),
nebo kontrola s pojmenovanou výjimkou přímo v `subtract()`.

### basic_concepts.md – `#ubiquitous-language`

> kde jeden jazyk končí a začíná druhý, určuje hranice kontextu z [Context Mappingu]

Hranici určuje Bounded Context, ne Context Mapping.

Návrh: „Kde jeden jazyk končí a začíná druhý, určuje hranice Bounded Contextu;
vztahy mezi kontexty rozebírá [Context Mapping](/context-mapping).“

### basic_concepts.md – `#value-objects`

> Hodnotový objekt nemá identitu… Evans ho proto doporučuje držet neměnný

„Proto“ je volná kauzalita. Absence identity neměnnost umožňuje, nevyžaduje.

Návrh: „Protože nemá identitu, nic nebrání držet ho neměnný, a Evans to doporučuje.“

### team_topologies.md – `#komunikacni-struktura`

> Sám tím vysvětluje, proč vojensky řízené organizace…

Nejasný podmět „Sám“ – předchozí věta začíná „Obojí“.

Návrh: „Conway tím vysvětluje, proč…“

### team_topologies.md – 05.01, nadpis bez kotvy

> ### Tři případy z praxe

Jediný nadpis sekce v kapitole bez kotvy.

Návrh: doplnit `{#tri-pripady}` (nová kotva, žádnou existující nemění) a stejnou
kotvu přidat do anglické verze.

### team_topologies.md – `#bc-team-boundary`

> Opačně to podle Vernona jde: jeden tým může mít na starosti více Bounded Contexts.

„Opačně to jde“ je těžkopádné a dvojznačné.

Návrh: „Opačný poměr Vernon připouští: jeden tým může mít na starosti více Bounded Contexts.“

### team_topologies.md – `#cognitive-load-rubric`

> Vysoké body 1+2 znamenají… Vysoké body 3+4… Vysoký bod 5…

„Body“ se čte jako skóre i jako položky.

Návrh: „Vysoké skóre u bodů 1+2 znamená…“, obdobně u 3+4 a 5.

### team_topologies.md – `#facilitating`

> Facilitating, který trvá rok a déle, se z definice mění v Center of Excellence.

Tabulka kapitoly definuje CoE rolí schvalovatele, ne délkou; „z definice“ přehání.

Návrh: „…se fakticky mění v Center of Excellence.“

### team_topologies.md – `#westrum`, tabulka

> Sdílení informací | Skryto | Ignorováno | Aktivně podporováno

Westrum takový řádek nemá (jeho řádky: messengers, responsibilities, bridging,
failure, novelty). Volná parafráze.

Návrh: „Posel špatných zpráv | Trestán | Přehlížen | Vítán“, nebo tabulku označit
jako zjednodušení.

### subdomains.md – `#rozpoznat-core`, otázka 2

> Pokud ANO, výsledek je neutrální

Pravidlo „Tři a více ANO znamená kandidáta na Core“ přitom neutrální ANO
započítává do součtu – rozpor.

Návrh: doplnit „Otázka 2 je vylučovací: odpověď NE ukazuje na Generic bez ohledu
na ostatní; ANO se do součtu nezapočítává.“ Nebo otázku přeformulovat tak, aby
ANO znamenalo Core.

### subdomains.md – `#too-many-cores-heading`

> máte 5 Core domén

Zbytek kapitoly píše „Core subdomén“.

Návrh: „Když test říká, že máte 5 Core subdomén“.

### subdomains.md – `#summary`, bod 1

> Core Domain je vzácné, ne jediné

Neshoda rodu.

Návrh: „Core Domain je vzácná, ne jediná“ (nebo „Core je vzácné, ne jediné“).

### subdomains.md – `#dvs-template`, ukázka

> Recommendation BC (cross-context, čte z Pricing eventy)

Krkolomný slovosled.

Návrh: „čte eventy z Pricing“.

### subdomains.md – FAQ 1

> sekci 02.05 Mapování subdomén na BC

Text odkazu neodpovídá nadpisu „Mapování subdomén na Bounded Contexts“.

Návrh: použít celé znění nadpisu.

### subdomains.md – `#symfony-implications`

> od kapitoly o základních konceptech

Volný odkaz bez linku.

Návrh: „od [kapitoly Základní koncepty DDD](/zakladni-koncepty)“.

### subdomains.md – `#symfony-implications`, adresářový strom

Core/Pricing obsahuje `Application/Handler/UpdatePriceHandler.php` i
`Infrastructure/Symfony/PricingMessageHandler.php` – vypadá to jako dva handlery
pro stejnou práci.

Návrh: `PricingMessageHandler.php` vypustit, nebo okomentovat („přijímá
integrační zprávy“).

### event_storming.md – `#ds-scope`

> Jemný AS-IS pure ukáže, jak lidé pracují dnes. Hrubý AS-IS pure z toho udělá mapu.

Pořadí působí obráceně. U Hofera a Schwentnera je obvyklá cesta hrubý AS-IS pure →
jemný AS-IS pure → jemný TO-BE digitalized (ověřit proti knize).

Návrh: „Hrubý AS-IS pure dá přehled celého procesu. Jemný AS-IS pure rozepíše
bolavý úsek. Jemný TO-BE digitalized popíše cílový stav i se softwarem.“

### event_storming.md – `#ds-vs-es`, tabulka

> 4–8 pro Process Modelling

Rozpor s `#bp-online`, kde je „Process Modelling … 5–15 lidí“.

Návrh: sjednotit, nebo „4–8 (online 5–15) pro Process Modelling“.

### event_storming.md – `#dl-mapping`, `totalAmount()`

Vyhazuje `EmptyOrderException::cannotBePlaced()`, ale `Order::place()` prázdnou
objednávku povoluje – název výjimky tvrdí něco, co neplatí. Stejný nález jako
u basic_concepts.md `#aggregates`.

Návrh: `EmptyOrderException::hasNoTotal()`, nebo vracet `Money::zero()`.

### event_storming.md – `#dl-mapping`, práce s časem

`confirm()` vytváří `new \DateTimeImmutable()` uvnitř domény, `cancel()` bere `$when`.

Návrh: `confirm(\DateTimeImmutable $when)` kvůli konzistenci (drobnost).

### event_storming.md – `#pl-postup`, krok 4

> Po `PaymentRequested` volám Stripe, čekám na…

Jediný krok v první osobě.

Návrh: „Po `PaymentRequested` systém volá Stripe a čeká na `StripePaymentSucceeded`.“

### event_storming.md – `#bp-postup`, krok 1

> Pak workshop odstartuje tím, že napíše první event…

Gramaticky event píše workshop.

Návrh: „Pak facilitátor workshop odstartuje: napíše první event…“

### context_mapping.md – `#acl`, „Anti-vzor: prosakující ACL“

> Doménová logika v translátoru signalizuje *Application Service* schovanou v ACL.

Doménová logika patří do domény, na Application Service ukazuje orchestrace.

Návrh: „Obchodní pravidlo v translátoru patří do domény, orchestrace do Application
Service. Vyčleňte je.“

### context_mapping.md – `#ohs` vs. `#published-language`

> Verze v URL … je explicitní záruka, že se kontrakt nemění

v2 v ukázce existuje jen kvůli přidanému `availableStock`. Sekce 03.09 přitom říká,
že nové volitelné pole patří do v1 (tolerant reader) a nová verze přichází jen
s nekompatibilní změnou – ukázka OHS jí odporuje.

Návrh: v docblocku v2 „v2 mění význam/typ pole …“, nebo věta za ukázkou: „Přidání
pole samo o sobě v2 nevyžaduje; v ukázce slouží v2 jen k demonstraci souběhu verzí.“

### context_mapping.md – `#shared-kernel`

> SK musí být malý, stabilní a recenzovaný oběma týmy

SK je definovaný jako sdílený „dvěma a více Bounded Contexts“ a stejná sekce
mluví o „souhlasu tří týmů“.

Návrh: „…recenzovaný všemi zúčastněnými týmy“.

### context_mapping.md – `#partnership`, „Symfony detail“

> infrastruktura (DI kontejner, RabbitMQ, databázový server) je společná. Komunikují in-process přes synchronní transport…

RabbitMQ ve výčtu sdílené infrastruktury mate, když hned další věta říká, že
kontexty komunikují synchronně in-process.

Návrh: RabbitMQ z výčtu vypustit, nebo „RabbitMQ slouží jen pro asynchronní zprávy ven“.

### context_mapping.md – FAQ „Můžu mít více než 1 typ vztahu…“

> Anti-Corruption Layer je technika downstream strany

Sekce 03.02 ACL pečlivě řadí jako roli, ne techniku.

Návrh: „…je role downstream strany“.

### context_mapping.md – `#separate-ways`

> odhlášení platí hned, jak požaduje GDPR (čl. 7 odst. 3 a čl. 21 odst. 3)

Články „hned“ nestanoví. Požadují, aby odvolání souhlasu bylo stejně snadné jako
jeho udělení a aby zpracování pro přímý marketing skončilo.

Návrh: „odhlášení je stejně snadné jako přihlášení a zpracování pro přímý marketing
hned končí, jak požaduje GDPR…“

### lesser_known_patterns.md – FAQ „Jak vynutit hranice…“ a „třída na hranici dvou BC“ (chyba zobrazení)

> `App\\Ordering`, `App\\Billing\\Domain\\ValueObject\\CustomerId`

V YAML s jednoduchými uvozovkami zůstávají zpětná lomítka zdvojená, takže stránka
**skutečně zobrazuje** `App\\Ordering` (ověřeno parserem). Anglická verze má
stejnou chybu kvůli shodě s originálem.

Návrh: jednoduchá lomítka (`App\Ordering\Domain…`) v obou jazycích.

### lesser_known_patterns.md – `#spec-query-kombinatory`

> Zmizí i past s názvy parametrů…

Odkazuje na „past“, kterou kapitola nikde nezavedla.

Návrh: „Odpadá i riziko kolize názvů parametrů, které hrozí při ručním
`setParameter()` v QueryBuilderu: `Criteria` si placeholdery generuje sama…“

### lesser_known_patterns.md – `#vztahy`, tabulka

> (např. *OrderEligibleForFreeShipping*)

Není v minulém čase – porušuje konvenci pojmenování událostí.

Návrh: *OrderQualifiedForFreeShipping* nebo *FreeShippingGranted*.

### lesser_known_patterns.md – `#ds-priklad`, vlastnost 3

> Vyhazuje doménové výjimky – `InsufficientFundsException`, `\DomainException`

Holá `\DomainException` stojí jako vzor; konvence knihy ji připouští jen jako
přiznanou zkratku.

Návrh: „…`InsufficientFundsException`, případně holou `\DomainException` jako
vědomou zkratku…“

### lesser_known_patterns.md – `#spec-subsumption`, komentář v kódu

> Rozhraní si ponechává and/or/not ze sekce 08.02

Ukázka sama leží v sekci 08.02 – odkaz míří sám na sebe.

Návrh: „…z plného rozhraní výše“.

### lesser_known_patterns.md – `#spec-query-kombinatory`

> `happyr/doctrine-specification` má přes 900 tisíc instalací

Číslo zastarává a nemá zdroj.

Návrh: číslo vypustit, nebo doplnit datum („podle Packagistu k 2026-09“).

### lesser_known_patterns.md – `#vernon-rule-heading`

Callout má `type="pattern"`, obsahem je ale atribuce zdroje, ne doporučený vzor.

Návrh: `type="note"`.

### lesser_known_patterns.md – `#spec-doctrine`, závěrečné citace

Pro část o Doctrine uvádí Gomeze (2015), ale ne Eberleie (2013), kterého text
cituje jako původní zdroj.

Návrh: doplnit „Eberlei, B., *On Taming Repository Classes in Doctrine* (2013)“.

### lesser_known_patterns.md – FAQ „Má Domain Service mít stav?“

> Se stavem se ztrácí idempotence…

Stav hlavně škodí determinismu a bezpečnosti při souběhu; idempotence je jiná vlastnost.

Návrh: „Se stavem se ztrácí předvídatelnost (výsledek závisí na předchozích
voláních) a bezpečnost při souběhu.“

### aggregate_design.md – `#vernon-rules`, komentář u `cancel()`

> tam nastupuje kompenzace v ságe

Překlep v lokálu.

Návrh: „v sáze“.

### aggregate_design.md – odkazy na sekce (`#invariants`, `#transactional-consistency`, FAQ)

Názvy sekcí v odkazech nesedí s nadpisy:
- „Mapování v Doctrine ORM 3“, „[Mapování v Doctrine](#symfony-doctrine)“ → „Mapování v Symfony 8 a Doctrine ORM 3“
- „Velikost agregátu“ → „Velikost agregátu a její dopady“
- „Transakční konzistence“ → „Transakční konzistence: jeden agregát na transakci“
- „Strategie referencování“ → „Strategie referencování napříč agregáty“
- „Postup návrhu“, „[Postup návrhu](#workflow)“ → „Postup návrhu krok za krokem“
- „Checklist“ → „Checklist návrhu agregátu“

Návrh: plné znění nadpisu, nebo odkaz přeformulovat jako volný.

### aggregate_design.md – `#anti-patterns` (07.12)

> Stavové přechody mají být metody vyjadřující doménový záměr (`place()`, `ship()`, `cancel()`)

`place()` je factory, ne stavový přechod.

Návrh: „(`confirm()`, `ship()`, `cancel()`)“.

### aggregate_design.md – `#aggregate-size` („Konkurence.“) a `#workflow` (krok 5)

> Konkurence. / Odhadněte konkurenci

Kalk z „concurrency“; česky „konkurence“ znamená soutěž.

Návrh: „Souběh.“, „Odhadněte souběh zápisů“ (kapitola jinde používá „souběžný“).

### aggregate_design.md – `#reference-strategies`

> UUID v7 (případně ULID) … **Doporučená volba**

Čte se, jako by ULID byl doporučený rovnocenně; konvence knihy ho připouští jen
jako alternativu.

Návrh: „**UUID v7.** … **Doporučená volba** … ULID má podobné vlastnosti a zůstává
alternativou.“

### aggregate_design.md – `#symfony-doctrine`, úvod

> Šest pravidel pro Doctrine ORM 3, na která pak navazuje výčet toho, co za vás Doctrine nevymůže:

Věta bez přísudku.

Návrh: „Pro Doctrine ORM 3 platí šest pravidel; po nich následuje výčet toho, co
za vás Doctrine nevymůže:“

### architectural_styles.md – `#clean-pattern-heading`

> `PlaceOrderUseCase::execute()` ≈ `PlaceOrderHandler::__invoke()`

`PlaceOrderHandler` z `#hexagonal-symfony-di-heading` má metodu `handle()`, ne
`__invoke()`. Ta je Messenger podoba z kapitoly CQRS, takže čtenář dostane dvě
signatury téže třídy.

Návrh: „`PlaceOrderUseCase::execute()` ≈ `PlaceOrderHandler::__invoke()` (Messenger podoba handleru z kapitoly CQRS; hexagonální varianta výše má `handle()`)“

### architectural_styles.md – `#vs-rozdil-heading`

> místo `Controller/, Service/, Domain/, Infrastructure/` máte `Ordering/PlaceOrder/, …`

Věta odporuje konvenci knihy v `#konvence-heading`, kde `{BC}/Domain/` zůstává
sdílené. `Domain/` tedy nemizí.

Návrh: „místo `Controller/, Service/, Domain/, Infrastructure/` na nejvyšší úrovni máte `Ordering/PlaceOrder/, Ordering/CancelOrder/, Ordering/GetOrderHistory/` vedle sdíleného `Ordering/Domain/`.“

### architectural_styles.md – `#srovnani-rozhodnuti-heading`

> do 50 Layered, 50–500 Hexagonal nebo Vertical Slice, nad 200 Clean nebo hybrid

Pásma 200–500 se bez vysvětlení překrývají. Matice v `#srovnani` navíc uvádí
Onion od 100, což otázka vynechává. V angličtině se to neopravovalo, protože
každá oprava by přidala tvrzení, které v originále není.

Návrh: „…50–500 Hexagonal nebo Vertical Slice, nad 200 Clean nebo hybrid (mezi 200 a 500 se pásma překrývají, rozhoduje zkušenost týmu)“, případně sladit pásma s maticí.

### architectural_styles.md – `#symfony-messenger-heading`

> Díky `allow_no_handlers: false` se dotaz bez handleru prozradí hned při dispatchi.

`query.bus` v konfiguraci `allow_no_handlers` vůbec nenastavuje. Věta působí,
jako by bylo nastaveno, ale jde o výchozí hodnotu.

Návrh: „Díky výchozímu `allow_no_handlers: false` se dotaz bez handleru prozradí hned při dispatchi.“

V angličtině opraveno.

### architectural_styles.md – `#hexagonal-symfony-di-heading`

> (viz [Konfigurace per-context](#symfony-config-heading))

Text odkazu neodpovídá celému nadpisu „Konfigurace per-context v Symfony 8“.

Návrh: „(viz [Konfigurace per-context v Symfony 8](#symfony-config-heading))“

### architectural_styles.md – `#hybrid-priklad-heading` (drobnost)

> Klasifikace kontextů sleduje e-shop z kapitoly [Subdomény](/subdomeny#subdomeny-na-bc)

Odkaz míří na sekci, ale text jmenuje celou kapitolu a „Subdomény“ není přesný
název kapitoly.

Návrh: „…e-shop ze sekce [Mapování subdomén na Bounded Contexts](/subdomeny#subdomeny-na-bc) kapitoly Subdomény“ (použít přesný český nadpis sekce 02.05).

### architectural_styles.md – `#hexagonal-kdy-heading` a `#srovnani-rozhodnuti-heading`

> Aplikace s 50–500 endpointy

V rozhodovací otázce se se stejnými čísly píše „Kolik bude use casů“. Endpointy
a use casy se používají, jako by byly zaměnitelné.

Návrh: ustálit jednu jednotku, např. „Aplikace s 50–500 use casy (endpointy)“.

### implementation_in_symfony.md – `#specification-pattern`

> Plný výklad včetně implementace v PHP, kombinátorů a napojení na Doctrine na Doctrine najdete v kapitole [Specification Pattern](/mene-zname-vzory#specification).

„na Doctrine“ je dvakrát. Odkaz navíc nazývá „kapitolou“ sekci kapitoly
Doplňující taktické vzory.

Návrh: „Plný výklad včetně implementace v PHP, kombinátorů a napojení na Doctrine najdete v sekci [Specification Pattern](/mene-zname-vzory#specification) kapitoly Doplňující taktické vzory.“

### implementation_in_symfony.md – FAQ „Kdy použít Doctrine Custom Type pro Value Object?“

> …ukládá jako jednoduchá hodnota v jednom sloupci: peněžní částka, e-mail, URL, vlastní identifikátor.

Věta odporuje `Money` z knihy, které má dvě hodnoty (`amountInCents`
a `currency`). To je případ pro embeddable, ne pro custom type v jednom sloupci.

Návrh: „…v jednom sloupci: e-mail, URL, vlastní identifikátor. … Pro hodnotové objekty složené z více sloupců, například `Money` s částkou a měnou, je vhodnější `embeddable` mapování.“

### implementation_in_symfony.md – FAQ „Mají doménové operace vyhazovat výjimky…“

> Kontrolery zachytávají jen doménové podtypy, nikdy obecnou Exception.

Ukázka controlleru v `#controller-example-heading` ve skutečnosti zachytává
`HandlerFailedException` a rozbaluje ji.

Návrh: „Kontrolery reagují jen na doménové podtypy (u Messengeru rozbalené z `HandlerFailedException`), obecnou `Exception` nikdy nechytají.“

### implementation_in_symfony.md – `#autowiring-bc-example-heading`, komentář v YAML

> # Kontexty z kapitol o Outboxu a ságách

Blok obsahuje také `App\Identity\` z kapitoly o autorizaci a další komentář sám
zmiňuje kapitolu 11. Čísla kapitol v komentářích (11, 14, 15, 12.15) jsou navíc
křehká, pokud se kapitoly přečíslují.

Návrh: „# Kontexty z kapitol o autorizaci, Outboxu a ságách“

### implementation_in_symfony.md – `#register-race-heading`

> obě projdou kontrolou (databáze ještě neviděla zápis té druhé)

Není jasné, k jaké registraci se „té druhé“ vztahuje, protože každá z nich
nevidí tu druhou.

Návrh: „obě projdou kontrolou (žádná z nich ještě nevidí zápis té druhé)“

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

### authorization_in_ddd.md – `#tri-chyby-vse-voter-heading`

> Agregát má veřejné API `setStatus()`, `setTotal()`, `setCustomerId()` a Voter „natáhne“ autorizaci přes ně

„Natáhne autorizaci přes settery“ je nejasné. Voter čte gettery, settery
nepoužívá.

Návrh: „…a Voter kontroluje pravidla zvenku, nad stavem čteným přes odpovídající gettery.“

V angličtině opraveno.

### authorization_in_ddd.md – `#tri-chyby-controller-heading`, kód

> `#[Route('/order/{id}/cancel', methods: ['POST'])]`

V souboru chybí `use Symfony\Component\Routing\Attribute\Route;`. Jde o kód,
proto se neměnil.

Návrh: doplnit `use Symfony\Component\Routing\Attribute\Route;` mezi importy.

### authorization_in_ddd.md – `#aggregate-trace-heading`, krok 5

> *Kdyby nebyl → `AccessDeniedDomainException` → HTTP 403.*

V tomto HTTP toku zastaví cizího uživatele `#[IsGranted('order.cancel', …, statusCode: 404)]`
na controlleru odpovědí 404 ještě před handlerem. Tak to očekává i e2e test.

Návrh: ve 3. kroku doplnit „Cizího uživatele už předtím zastaví `#[IsGranted(..., statusCode: 404)]` odpovědí 404.“ a v 5. kroku psát „Kdyby nebyl a příkaz přišel jiným vstupním bodem než controllerem → `AccessDeniedDomainException` → HTTP 403.“

V angličtině opraveno.

### authorization_in_ddd.md – `#voter-handler-heading`, `#aggregate-level`, callout 403 vs. 409 a `#summary`

> Obě výjimky … jsou obyčejné doménové třídy. … a aplikační vrstva každou překládá na jiný HTTP status.

Stejné tvrzení je i ve tvaru „aplikační vrstva je překládá na 409“.
`AccessDeniedDomainException` leží v `Application\Exception`, takže to není
doménová třída. Do HTTP ji překládá `DomainExceptionListener` v
`Ordering\Infrastructure\Http`, ne aplikační vrstva.

Návrh: „Obě výjimky … jsou obyčejné třídy bez závislosti na frameworku… a HTTP vrstva každou překládá na jiný status.“ Všude jinde nahradit „aplikační vrstva je překládá/mapuje“ za „HTTP vrstva je překládá/mapuje“. Totéž v docblocku `AccessDeniedDomainException`: „HTTP vrstva to překládá na 403.“

V angličtině opraveno, včetně komentáře v docblocku.

### authorization_in_ddd.md – `#field-twig-heading` vs. `#use-case-voter`

> `{% if is_granted('order.audit_log', order) %}`

`OrderVoter` podporuje jen `order.view`, `order.cancel` a `order.refund`. Při
strategii `unanimous` s `allow_if_all_abstain: false` se tento atribut vždy
zamítne. Read model ve stejné sekci rozhoduje přes `ROLE_ADMIN`, takže pravidlo
má dvě různé definice. Jde o chování kódu, proto se neměnilo.

Návrh: přidat atribut `order.audit_log` do `OrderVoter` (s kontrolou `ROLE_ADMIN` přes `decide()`) a v read modelu volat `isGrantedForUser($user, 'order.audit_log', …)`. Případně v šabloně použít `is_granted('ROLE_ADMIN')`.

### authorization_in_ddd.md – `#aggregate-trace-heading`, krok 7

> v jedné transakci se uloží stav agregátu a událost `OrderCancelled` do outbox tabulky

Asynchronní `CancelOrderHandler` z kapitoly volá `flush()` a pak události
odesílá na `event.bus`. Do outboxu nezapisuje.

Návrh: „…uloží stav agregátu; s [Outbox Pattern](/outbox-pattern) se událost `OrderCancelled` zapíše v téže transakci do outbox tabulky, ukázka výše ji pro jednoduchost posílá rovnou na event bus.“

V angličtině opraveno.

### authorization_in_ddd.md – `#testing-voter-heading`, kód

> `use App\Identity\Infrastructure\Security\SecurityUser;`

V `OrderVoterTest` jsou nepoužité oba importy: `SecurityUser` i `use …\Voter\Vote;`.
Jde o kód, proto se neměnil.

Návrh: oba importy odstranit.

### authorization_in_ddd.md – `#antivzory`

> Čtyři anti-vzory mají strukturu „symptom – důsledek – náprava“.

Anti-vzory 1 a 3 nemají výslovnou část „Důsledek“.

Návrh: doplnit u anti-vzoru 1 „Důsledek: vstupní bod, který podmínku vynechá, autorizaci obejde.“ a u anti-vzoru 3 „Důsledek: po změně jedné kopie se Voter a agregát rozejdou.“ Nebo větu zmírnit: „mají zhruba strukturu…“.

V angličtině opraveno.

### cqrs.md – `#symfony-messenger`, odstavec za konfigurací

> Transport `doctrine://default` dodává balíček `symfony/doctrine-messenger`

Konfigurace nad tím `doctrine://default` nikde neukazuje, používá
`%env(MESSENGER_TRANSPORT_DSN)%`. Čtenář tak neví, odkud se DSN bere.

Návrh: „Transport `doctrine://` (např. `MESSENGER_TRANSPORT_DSN=doctrine://default`) dodává balíček `symfony/doctrine-messenger`…“

### cqrs.md – `#idempotence-heading`, počet příkazů

> Obě věty v ukázce proto nesou podmínku `updated_at < :updatedAt`

Projektor má tři příkazy, upsert a dva UPDATE. Podmínka upsertu je
`order_dashboard.updated_at < excluded.updated_at`, ne `:updatedAt`.

Návrh: „Všechny tři příkazy v ukázce proto nesou podmínku na `updated_at`…“

### cqrs.md – `#idempotence-heading`, název události

> opakované doručení `OrderPlaced` po `OrderShipped`

Podobně „Když `OrderShipped` dorazí dřív než `OrderPlaced`“. Projektor
neobsluhuje `OrderPlaced`, ale `OrderPlacedIntegrationEvent`, takže název
události v textu je špatně.

Návrh: v obou místech nahradit `OrderPlaced` za `OrderPlacedIntegrationEvent`.

### cqrs.md – `#idempotence-heading`, seznam alternativ

> **Upsert/Merge** – … Jednoduchý, ale méně flexibilní.

Upsert je nabídnut jako alternativa, ale callout těsně před tím tvrdí, že samotný
upsert nestačí (last-write-wins). Ukázka ho navíc už používá.

Návrh: „… Jednoduchý, ale méně flexibilní a bez podmínky jde o last-write-wins (viz výše).“

### cqrs.md – `#denorm-projekce-heading`, docblock projektoru

> Kanonický routing ho nechává na synchronním event.bus, takže řádek vzniká ve stejné transakci jako zápis agregátu.

Po odkomentování řádku z kapitoly 15 posílá kanonický routing z 12.05
`OrderPlacedIntegrationEvent` na `async_events`. Komentář v
`#async-example-heading` říká, že totéž dělá konfigurace ságy. Řádek pro
`OrderPlacedIntegrationEvent` se pak nezapisuje ve stejné transakci. Je to
komentář v kódu o routingu, proto se přeložil věrně.

Návrh: „Pro doménové události (`OrderShipped`, `OrderCancelled`) běží na synchronním event.bus ve stejné transakci; `OrderPlacedIntegrationEvent` po zapnutí routingu z kap. 15 přichází asynchronně přes outbox.“

### cqrs.md – `#query-bus-example-heading`, komentář

> Read model se ptá po customerId

Pole dotazu i read repozitář pracují s `userId`. Kód mlčky předpokládá
`userId == customerId` a komentář to neříká. Jde jen o komentář, přeložil se věrně.

Návrh: „Read model hledá podle identity agregátu (userId, v knize totožné s customerId)…“

### cqrs.md – FAQ „Co je CQRS?“

> architektonický vzor, který rozděluje aplikaci na dva oddělené modely

Věta odporuje 12.02 (podle Younga CQRS funguje uvnitř jednoho systému nebo
komponenty, ne napříč celou aplikací) i doporučení po Bounded Contextech.

Návrh: „…který rozděluje model systému nebo Bounded Contextu na dva oddělené modely“

### cqrs.md – FAQ „Jaký je rozdíl mezi CQS a CQRS?“

> každý s vlastními třídami, úložištěm i optimalizačním profilem

Věta odporuje tvrzení „Oddělené úložiště je volitelné“ (12.02) i mýtu o dvou
databázích.

Návrh: „každý s vlastními třídami a optimalizačním profilem, volitelně i s vlastním úložištěm“

### event_sourcing.md – `#event-store` (config/services.yaml) a `#domain-event-php-heading`

> `UpcasterChain` registruje `UserRegisteredV1ToV2Upcaster`

Nekonzistence v kódu, neopraveno. Zobrazená třída `UserRegistered` má
`schemaVersion() = 1` a `fromPayload()` čte `$payload['fullName']`. Upcaster
`fullName` maže, takže deserializace takové události padá na nedefinovaném
klíči. Rozbije se i rebuild přes `loadAll()`, který volá `toEvent()` na každé
události.

Návrh: „Registraci upcasteru ukázat až v sekci #upcaster-impl-heading spolu s verzí 2 třídy `UserRegistered` (firstName/lastName, `schemaVersion() = 2`), nebo v services.yaml u upcasteru uvést komentář, že předpokládá v2 třídy z oddílu 13.11.“

### event_sourcing.md – `#domain-event-php-heading` vs. `#gdpr-event-store-heading`

> `UserRegistered` ukládá `email` a `fullName` v čitelné podobě

Nekonzistence s radou kapitoly, neopraveno. GDPR callout označuje referenční
přístup za „první volbu“ pro osobní údaje.

Návrh: k ukázce přidat větu „Pro jednoduchost nese událost e-mail a jméno přímo; v produkci by tu podle sekce GDPR a immutable Event Store byl jen identifikátor subjektu.“

### event_sourcing.md – SQL a PHP komentáře (`event_store`, `projection_checkpoint`, `EventSerializer`, `applyEvent()`)

> napr. ordering.order

Překlep: „napr.“ bez háčku, vyskytuje se pětkrát.

Návrh: „např.“

### event_sourcing.md – `#event-store-php-heading`, odstavec za `EventStore.php`

> rebuild projekcí tak může obálky filtrovat, aniž by instancioval všechno

Text odporuje kódu. `RebuildProjectionCommand` volá `toEvent()` na každé
obálce dřív, než zkontroluje handler.

Návrh: „kód, který potřebuje jen část obálek, je tak může filtrovat, aniž by instancioval všechno.“

V angličtině opraveno.

### event_sourcing.md – `#pozice-projekce`

> Jde o odvozenou roli téhož záznamu. Primární je pozice.

Nejasné. Tabulka `projection_checkpoint` uvedená dál drží jen `event_id` na
projekci a žádnou pozici, takže nejde o „týž záznam“.

Návrh: „Jde o odvozenou roli checkpointu; primární je pozice. Tabulka v ukázce pozici nedrží, slouží jen k deduplikaci.“

V angličtině zmírněno.

### event_sourcing.md – `#multi-version-heading`

> Repozitář … rozhodne podle sloupce schema_version, který stream číst.

Nelogické. `schema_version` patří ke každé události a stream nevybírá. Věta
„teprve ta ho převede na nový tvar“ také neplatí, protože append-only store
stávající události nepřevádí.

Návrh: „Repozitář při rekonstrukci agregátu podle sloupce `schema_version` rozhodne, jak kterou událost přečíst. … Stávající streamy si ponechají události ve v1; od další doménové operace na agregátu pokračuje stream v novém tvaru (lazy migration).“

V angličtině opraveno.

### event_sourcing.md – `#breaking-changes-heading`

> Čtyři možné cesty, podle závažnosti:

Není jasné, kterým směrem řazení jde. Strategie 4 navíc míří na publikované
události, ne na uvedené problémy interního streamu.

Návrh: „Čtyři možné cesty, od nejinvazivnější po nejmírnější (poslední se týká publikovaných událostí):“

### event_sourcing.md – `#archivation-heading`

> Pokud agregát potřebuje plný replay, operátor jej explicitně obnoví ze snapshotu

Nelogické. Obnova ze snapshotu z definice není plný replay.

Návrh: „Pokud agregát potřebuje historii sahající do cold tieru, operátor jej explicitně obnoví ze snapshotu novějšího, než je hranice cold tieru.“

V angličtině opraveno.

### event_sourcing.md – `#es-warning-heading`

> selektivně na bounded contexts

Nekonzistentní pojem. Kniha jinde píše Bounded Context s velkými písmeny.

Návrh: „selektivně na Bounded Contexts“

V angličtině opraveno.

### event_sourcing.md – `#schema-strategie-heading`

> Weak schema – volné JSON a ad hoc upcastery

Možná věcná nepřesnost, přeloženo věrně. V Youngově knize je „weak schema“
hlavně tolerantní mapování: chybějící nebo nadbytečná pole dostanou výchozí
hodnoty, takže mnoho změn upcaster nepotřebuje.

Návrh: „Weak schema – deserializace toleruje chybějící a nadbytečná pole (doplní výchozí hodnoty), takže přidání pole upcaster nepotřebuje; …“ Nejdřív ověřit zdroj.

### event_sourcing.md – `#es-pojmy-heading`, `#es-cqrs-tok-heading`

> (oba nadpisy končí dvojtečkou)

Typografie: oba nadpisy končí dvojtečkou.

Návrh: „Pojmy Event Sourcingu“, „Datový tok v architektuře ES + CQRS“.

V angličtině opraveno.

### sagas.md – `#saga-recovery-heading`

> Třetí nástroj je replay od checkpointu: u idempotentní ságy stačí smazat stav a přehrát všechny její události…

Text říká „od checkpointu“, ale pak popisuje přehrání všech událostí od začátku.

Návrh: „Třetí nástroj je replay od počáteční události: …“

### sagas.md – `#perzistence-stavu`

> Ví tedy, že proces čekal na platbu (`AwaitingPayment`), a neztratil kontext.

`save()` běží před dispatchem, takže po pádu za uložením je stav už
`AwaitingStockReservation`. Věta platí jen pro pád před uložením.

Návrh: „Spadl-li worker před uložením stavu, ví tedy, že proces čekal na platbu…“

### sagas.md – `#semantic-lock-heading`

> PHP: Semantic lock přes stav *_PENDING

Kód sám říká „Příznak vedle stavu, ne nový stav“.

Návrh: „PHP: Semantic lock jako příznak místo stavu *_PENDING“

### sagas.md – `#saga-unit-test-heading`, komentář v testu

> integrační událost má pět polí, testy z nich mění dvě

`OrderPlacedIntegrationEvent` má šest polí a pomocná metoda mění tři.

Návrh: „integrační událost má šest polí, testy z nich mění tři“

### sagas.md – `#distributed-deadlock-heading`

> Když kompenzace vyvolá storno objednávky a zároveň zrušení refundu, čekají ságy jedna na druhou

Příklad cyklu je nejasný. Neříká, která sága čeká na kterou událost, kterou ta
druhá nikdy nevydá. Přeloženo doslova.

Návrh: přepsat s výslovným cyklem, např. „`OrderProcess` čeká na `RefundSucceeded`, který `RefundProcess` vydá až po `OrderCancelled`; storno přitom čeká na dokončení `OrderProcess`.“

### sagas.md – `#idempotent-saga-transitions-heading`

> Krokové události z [14.05](#process-manager-heading) proto nesou `eventId`

Události jsou definované pod `#step-events-heading`, ne ve výpisu Process
Manageru.

Návrh: odkaz na `(#step-events-heading)`.

### sagas.md – FAQ, otázka 4

> v sekci Idempotentní state transitions

Text odkazu neodpovídá nadpisu „Vzor: idempotentní state transitions + UNIQUE
constraint“. Stejná odpověď má „při selhání workera“, zatímco zbytek kapitoly
píše „workeru“.

Návrh: „v sekci Vzor: idempotentní state transitions + UNIQUE constraint“ a „workeru“.

### sagas.md – `#selhani-kompenzace`

> zrušení odeslané objednávky už je reklamace, ne kompenzace

Zrušení odeslané objednávky je vrácení zboží nebo odstoupení od smlouvy, ne
reklamace.

Návrh: „…už je vrácení zboží, ne kompenzace“

### sagas.md – `#parallel-steps-heading`, kód

> `onPaymentSucceeded()`

Jde o kód, neopraveno v žádném jazyce, jen nahlášeno. Paralelní
`onPaymentSucceeded()` nezapisuje `payment_charged` ani `transactionId`, takže
pozdější kompenzace platbu nevrátí. Žádná z metod také nemá guard `isTerminal()`.

Návrh: přidat do ukázky komentář, např. „výřez vynechává zápis `payment_charged`/`transactionId` a guard terminálního stavu z 14.05“, nebo obojí doplnit do kódu v obou jazycích a v repozitáři ukázek.

### sagas.md – `#saga-unit-test-heading`, kód

> `testPaymentFailedCancelsOrder`

Kód, neopraveno. Test kontroluje jen stav `Failed` a nikdy neověřuje, že byl
odeslán `CancelOrder`, takže název slibuje víc, než test ověřuje.

Návrh: přidat `assertInstanceOf(CancelOrder::class, …)`, nebo test přejmenovat na `testPaymentFailedFailsSaga`.

### sagas.md – `#step-handlers-heading`, kód

> `InMemoryStockService`

Kód, neopraveno. Třída importuje `Symfony\Component\Uid\Uuid` a nepoužívá ho.

Návrh: odstranit nepoužité `use` v ukázce i v repozitáři.

### outbox_pattern.md – `#inbox-retention-heading`

> Horní hranici retence určuje doba, po kterou může broker zprávu ještě doručit: maximální TTL zprávy plus nejdelší retry okno relay procesu.

Stejný odstavec říká, že kratší retence „otevře díru“. Ta doba je tedy minimum,
ne horní hranice.

Návrh: „Minimální retenci určuje doba, po kterou může broker zprávu ještě doručit: …“

### outbox_pattern.md – `#place-order-handler-heading`, komentář v `PlaceOrder`

> musí odchytit kontroler (viz 12.12) a přeložit na 422

V kapitole 15 „12.12“ neukazuje jasně kam, míní se sekce kapitoly CQRS. Počet
řádků se změnou nemění.

Návrh: „(viz CQRS, sekce 12.12)“

### outbox_pattern.md – frontmatter `meta_description`

> … konec dual-write problému. Podle Pata Hellanda.

Text kapitoly připisuje katalogovou definici vzoru Richardsonovi a Helland slovo
outbox nepoužívá.

Návrh: „Podle Pata Hellanda a Chrise Richardsona.“

### outbox_pattern.md – `#relay-cdc-heading`

> SMT automaticky odfiltruje `DELETE` operace…

Zkratka SMT se nikde nevysvětluje.

Návrh: „SMT (Single Message Transform) automaticky odfiltruje …“

### outbox_pattern.md – FAQ „Musím použít UUID/ULID…“

> Klient ho může vygenerovat předem a poslat jako event_id v Idempotency-Key headeru.

Věta slévá `event_id` (integrační událost v outboxu) s hlavičkou
`Idempotency-Key` (HTTP API). Podle kapitoly navíc ID outbox řádku deduplikaci
nenese.

Návrh: „Klient ho může vygenerovat předem a poslat například jako hodnotu hlavičky Idempotency-Key.“

### outbox_pattern.md – `#anti-no-unique-heading`

> Outbox bez UNIQUE constraintu na `id` / inbox bez UNIQUE na `(event_id, consumer)`

Text hned říká, že unikátnost `id` v outboxu drží primární klíč, takže první
polovina nadpisu popisuje chybu, která nastat nemůže. Kotvu měnit nelze, jde jen
o text nadpisu.

Návrh: „Inbox bez UNIQUE na `(event_id, consumer)`“, případně „Spoléhání na unikátní `id` v outboxu / inbox bez UNIQUE na `(event_id, consumer)`“.

### outbox_pattern.md – `#order-aggregate-heading` a `#serializer-heading`, kód

> `use Symfony\Component\Uid\Uuid;`

Mrtvé importy v ukázce. Výřez `Order` importuje `Symfony\Component\Uid\Uuid`
a nepoužívá ho, `IntegrationEventSerializer` stejně tak importuje nepoužitý
`SerializerInterface`. Je to změna kódu, proto zůstala i v angličtině.

Návrh: oba importy odstranit v obou jazycích a v repozitáři ukázek. Pozor: v `Order` i `IntegrationEventSerializer` se tím posune číslování řádků, `highlights` ale tyto bloky nemají.

### performance_aspects.md – `#bulk-operace`

> U verzované entity proto patří do `SET` i `o.version = o.version + 1`.

Kód se liší od textu, v angličtině neopraveno, protože by se změnilo chování
kódu. `BulkUpdateOrderStatusHandler` hned pod tím to nedělá, ačkoli kanonický
`Order` má `#[ORM\Version]`. Ukázka tak odporuje vlastnímu varování.

Návrh: do DQL doplnit `, o.version = o.version + 1` za `SET o.status = :newStatus`, nebo komentářem v kódu výslovně uvést, že ukázka verzi vědomě vynechává a proč.

### performance_aspects.md – `#cachovani` („Cache invalidace při doménových událostech“)

> Když agregát změní stav a nahraje doménovou událost…

Nekonzistentní pojem. Také „jeho `changeEmail()` žádnou událost nenahrává“.
Kniha používá „zaznamenat událost“ (`record()`), „nahrát“ se čte jako upload.

Návrh: „…a zaznamená doménovou událost…“, „…žádnou událost nezaznamenává“.

### performance_aspects.md – `#replicy-pooling-heading`

> [CQRS – eventual consistency v UI](/cqrs#eventual-consistency)

Text odkazu neodpovídá cílovému nadpisu „Eventual Consistency v praxi“.

Návrh: „[CQRS – Eventual Consistency v praxi](/cqrs#eventual-consistency)“

### performance_aspects.md – `#profiling`

> …čtyři vrstvy nástrojů: vývojový profiler, produkční profiling, programatický logger SQL dotazů a komponenta Stopwatch.

Slíbený nástroj nemá sekci: Stopwatch nedostal žádnou sekci ani ukázku.
„Logger SQL dotazů“ je ve skutečnosti middleware pro počítání dotazů.

Návrh: doplnit krátkou podsekci se Stopwatch (např. měření běhu projektoru), nebo ho z výčtu vypustit. „Programatický logger SQL dotazů“ nahradit „middleware pro počítání SQL dotazů“.

### performance_aspects.md – `#agregat-hranice`, `getWithItems()`

> find() dostává OrderId, ne řetězec: vlastní typ order_id převádí na SQL jen hodnotový objekt, řetězec odmítne.

Komentář a kód si v ukázce odporují, v angličtině neopraveno, protože by se
změnil kód. Další metoda volá `setParameter('id', $id->value)` s řetězcem. V DQL
to funguje, protože se typ odvodí jako řetězec, ale čtenář dostane protichůdné
signály.

Návrh: `->setParameter('id', $id, 'order_id')`, nebo komentář vysvětlující, proč DQL s řetězcem projde.

### performance_aspects.md – `#uuid-vs-integer`

> UUID lze bezpečně přenášet do API bez rizika enumeration útoků

Věcný odstín: výchozí UUID v7 z knihy prozrazuje čas vzniku.

Návrh: doplnit „UUID v7 ovšem prozrazuje čas vzniku.“

V angličtině opraveno v textu.

### performance_aspects.md – `#uvodem` (drobnost)

> Sekce 16.02, 16.03, 16.06 a 16.08 mluví o write straně…

Mapa sekcí je nepřesná. 16.02 obsahuje keyset paging nad tabulkou read modelu,
což je read strana. 16.05 a 16.10 nejsou přiřazeny ani jedné straně. V angličtině
neopraveno.

Návrh: „Sekce 16.02 (kromě keyset pagingu), 16.03, 16.06 a 16.08…“ a zmínit, že 16.05 a 16.10 se týkají obou stran.

### testing_ddd.md – `#testovani-domain-events`

> Druhý test hlídá pravidlo, které stavově ukládaný agregát nemá jak porušit.

Tvrzení neplatí: i stavově ukládaný agregát, který používá `record()`, může nechat událost v bufferu. Skutečný rozdíl je v tom, že v event sourcingu jsou události samotný stav.

Návrh: „Druhý test hlídá pravidlo, které u event-sourced agregátu váží víc než u stavově ukládaného: neúspěšná operace nesmí nechat v bufferu událost. Události jsou zde samotný stav.“
V angličtině opraveno.

### testing_ddd.md – `#testovani-asynchronnich-toku`, „Test idempotence handleru“

> po pádu workera dorazí tatáž zpráva podruhé

At-least-once doručení znamená, že zpráva může dorazit znovu, ne že dorazí.

Návrh: „po pádu workera může tatáž zpráva dorazit podruhé“.
V angličtině opraveno.

### testing_ddd.md – `#funkcni-testy`, komentář v `testReturns422ForInvalidEmail`

> Problem Details (RFC 7807)

RFC 9457 nahradilo RFC 7807.

Návrh: „(RFC 9457, dříve RFC 7807)“.
V angličtině opraveno (jen komentář).

### testing_ddd.md – `#pokryti-a-best-practices`, callout o pokrytí, aplikační vrstva

> technické větve: logování, mapování výjimek na HTTP kódy

Komentář k Deptracu v téže kapitole říká, že výjimky na HTTP kódy mapují controllery v prezentační vrstvě, ne aplikační vrstva.

Návrh: „technické větve: logování a překlad výjimek“.
V angličtině opraveno.

### testing_ddd.md – `#pokryti-a-best-practices`, „Konfigurace a spouštění“

> Starší název tedy dál funguje

Není jasné, který soubor je „starší název“.

Návrh: „Starší název `phpunit.xml.dist` tedy dál funguje“.
V angličtině opraveno.

### testing_ddd.md – `#test-doubles`, docblock `InMemoryUserRepository`

> pro unit a integrační testy

Kapitola sama říká, že integrační testy běží proti skutečné databázi, takže fake do nich nepatří.

Návrh: „pro testy, které běží bez databáze“.
V angličtině opraveno (jen komentář).

### testing_ddd.md – `#test-doubles`, „Testovací data“

> (motivace opakuje `User::register(...)`, následný builder je ale `OrderBuilder`)

Čtenář se může ptát, proč se problém ukazuje na `User` a řeší na `Order`.

Návrh: doplnit větu „Ukázka builderu níže pracuje s agregátem `Order`, na kterém vzor předvádějí i autoři.“
V angličtině opraveno (věta doplněna).

### testing_ddd.md – `#pokryti-a-best-practices`, sady v `phpunit.dist.xml`

> `tests/UserManagement/Registration/Command/RegisterUserHandlerTest.php`

Test z 17.04 nespadá do žádné ze čtyř sad. PHPUnit by ho tiše přeskočil, před čímž varuje komentář v témže XML.

Návrh: přidat `<directory>tests/*/*/Command</directory>` do sady Application, nebo test přesunout pod `tests/UserManagement/Application/`.
Jde o kód, v angličtině beze změny.

### testing_ddd.md – `#testovani-asynchronnich-toku`, FQCN příkazu

> `App\UserManagement\Application\Message\SendWelcomeEmail`

Handler je v `Application\MessageHandler`. Konvence knihy ukládá zprávy command busu do `…\Application\Command\…`.

Návrh: `App\UserManagement\Application\Command\SendWelcomeEmail` a handler vedle něj.
Jde o kód, v angličtině beze změny.

### testing_ddd.md – `#unit-testy-domeny`, `testImmutabilityViaNewInstance`

> `testImmutabilityViaNewInstance`

Test jen vytvoří dvě různé instance, o neměnnosti tedy nic neprokazuje.

Návrh: přejmenovat na `testDifferentValuesAreDifferentInstances`, nebo ověřit, že zápis do `readonly` vlastnosti vyhodí `\Error`.
Jde o kód, v angličtině beze změny.

### testing_ddd.md – `#testovani-domain-events`, `OrderEventsTest`

> `$createdEvent`

Proměnná drží událost `OrderPlaced`, jmenuje se ale podle opuštěného `create()`, ne `place()`.

Návrh: `$placedEvent`.
Jde o kód, v angličtině beze změny.

### testing_ddd.md – `#architektonicke-testy`, phparkitect

> `vendor/bin/phparkitect generate-baseline` a `prune-baseline`

Neověřeno. Baseline se podle překladatele generuje přes `check --generate-baseline` a příkaz `prune-baseline` snad neexistuje.

Návrh: ověřit proti README phparkitectu a případně nahradit `vendor/bin/phparkitect check --generate-baseline`.
Jde o kód, v angličtině beze změny. Neověřeno.

### testing_ddd.md – `#test-doubles` (drobnost)

> `SilneHeslo123!` a `SilneHeslo123`

Testovací hesla se mísí ve dvou podobách. Testům to nevadí, jen to působí neuklizeně.

Návrh: sjednotit.
Jde o kód, v angličtině zachováno stejné míchání.

### migration_from_crud.md – `#strangler-struktura-heading` vs. `#command-extraction-heading`

> `UserManagement/Application/Command/RegisterUser.php` vs. `src/UserManagement/Registration/Command/`

Strom ukazuje jedno umístění příkazu, ukázka CQRS druhé. Konvence knihy předepisuje `…\Application\Command\…`.

Návrh: sjednotit strom i ukázku na `UserManagement/Application/Command/` (nebo ve stromu uvést `Registration/Command/`) podle repozitáře ukázek.
Jde o kód, v angličtině beze změny.

### migration_from_crud.md – `#recept-business-logika-controlleru-heading`, krok 1

> Vytvořte `Command` DTO + `CommandHandler` v Application vrstvě.

Věta vede k příponě `Command`, kterou kniha vyhrazuje konzolovým příkazům.

Návrh: „Vytvořte DTO commandu (např. `CancelOrder`) a jeho handler (`CancelOrderHandler`) v Application vrstvě.“
V angličtině opraveno (jen próza).

### migration_from_crud.md – `#before-after-heading`, `User::activate()`

> (každý stav jiný než `PendingVerification` vyhodí `UserAlreadyActivatedException`)

Chyba v chování kódu. Zablokovaný účet (`Blocked`) není „již aktivovaný“. Navíc `reconstitute()` se stavem PendingVerification a tokenem `null` skončí voláním `null->equals()`, tedy fatální chybou, přitom legacy translator `verification_token` NULL připouští.

Návrh: rozlišit `Blocked`/`Inactive` vlastní výjimkou a ošetřit `verificationToken === null` (např. `InvalidVerificationTokenException`). Opravit v repozitáři ukázek i v obou jazycích.
Jde o kód, v angličtině beze změny.

### migration_from_crud.md – `#datova-migrace-strangler-heading`

> nový běží navíc a jeho chyba nesmí shodit požadavek

Možný rozpor s větou „Dual-write zde znamená zápis do dvou datových modelů v jedné databázové transakci“. V jedné transakci selhání nového zápisu stáhne celý požadavek, pokud se neizoluje.

Návrh: doplnit „…chyba nového zápisu se izoluje (např. savepointem), aby nestrhla celou transakci“.
V angličtině přeloženo tak, jak je.

### migration_from_crud.md – `#cqrs-postupne`, „Začít s Command stranou“

> Čtení může zpočátku zůstat na přímých Doctrine dotazech; optimalizované SQL jako read model je … plnohodnotný trvalý stav, ne provizorium.

„Zpočátku“ naznačuje dočasný stav, druhá polovina věty říká, že je trvalý.

Návrh: „Čtení může zůstat na přímých Doctrine dotazech; optimalizované SQL jako read model…“
V angličtině přeloženo věrně.

### migration_from_crud.md – `#recept-anemic-entita-heading`, krok 5

> [Domain Services vs. Application Services](/mene-zname-vzory#domain-services) a [Anti-vzor: Anemic Domain Model](/anti-vzory)

Text odkazu nesedí s nadpisem cíle („Domain Services“) a druhý odkaz vede na kapitolu bez kotvy.

Návrh: text odkazu sladit s nadpisem cíle („Domain Services“), u anti-vzoru doplnit kotvu sekce Anemic Domain Model.
V angličtině opraveno.

### migration_from_crud.md – `#rizika-a-doporuceni`, odrážka o ORM

> [sekce 18.06](#extrakce-domainove-vrstvy) a v Receptu 2 „v [sekci 18.06]“

Odkaz odkazuje číslem sekce, proti pravidlu pojmenovávat odkazy podle nadpisu.

Návrh: „v sekci [Krok 2: Extrakce doménové vrstvy](#extrakce-domainove-vrstvy)“.
V angličtině opraveno.

### migration_from_crud.md – Recepty 1–4 (též 4 a 7), „Souvisí“ (drobnost)

> 5. Souvisí: …

Křížový odkaz je číslovaný jako krok postupu.

Návrh: „Souvisí:“ psát jako samostatný řádek pod seznamem.
V angličtině ponecháno beze změny.

### microservices_and_ddd.md – `#kdy-modular-heading` (a `#modular-monolith`)

> H2 „Kdy zvolit modular monolith“ a H3 „Kdy zvolit modulární monolit“

Nadpisy jsou téměř totožné a H2 míchá angličtinu.

Návrh: H2 „Kdy zvolit modulární monolit“, H3 „Indikátory pro modulární monolit“.
V angličtině opraveno (H3 přejmenován).

### microservices_and_ddd.md – `#kdy-rozdelit-heading`

> Detail v [Team Topologies](/team-topologies) (Skelton & Pais 2019).

Text odkazu jmenuje knihu, odkaz ale vede na kapitolu „Conway's Law a Team Topologies“.

Návrh: „Detail v kapitole [Conway's Law a Team Topologies](/team-topologies) (podle Skeltona a Paise 2019).“
V angličtině opraveno.

### microservices_and_ddd.md – FAQ 1 a FAQ 2

> Kolik je správná velikost jednoho microservice?

Rod slova „microservice“ je nekonzistentní („Microservice je správně velký“ vs. „v jedné microservice“, v textu ženský „service“) a „Kolik je velikost“ je negramatické.

Návrh: „Jaká je správná velikost jedné microservice?“, „Microservice má správnou velikost, když ji…“.
V angličtině nelze použít, angličtina rod nemá.

### microservices_and_ddd.md – `#faze-1-heading` vs. `#faze-2-heading`

> Provést…, Reorganizovat… (fáze 1) vs. Postavte…, Zkopírujte… (fáze 2)

Styl kroků se mezi oběma seznamy liší: fáze 1 používá infinitivy, fáze 2 rozkazovací způsob.

Návrh: fázi 1 přepsat do rozkazovacího způsobu („Proveďte…“, „Reorganizujte…“, „Zaveďte…“, „Převeďte…“, „Určete…“).
V angličtině opraveno (rozkazovací způsob v obou fázích).

### microservices_and_ddd.md – `#summary`

> ne 2PC, které v tomhle stacku není použitelné

„Tomhle“ je hovorové.

Návrh: „v tomto stacku“.
V angličtině je text neutrální.

### microservices_and_ddd.md – `#proc-distributed-monolith-heading`

> Vnitřní volání monolitu je volání funkce (~µs) … Rozdíl tří řádů

Volání funkce v rámci procesu trvá nanosekundy, ne mikrosekundy, takže skutečný rozdíl proti ~ms je větší než tři řády. Tvrzení rozdíl podhodnocuje.

Návrh: „(~ns až µs) … Rozdíl tří až šesti řádů“.
V angličtině neopraveno (ponecháno autorovi k rozhodnutí).

### microservices_and_ddd.md – `#symfony-handler-heading`, kód

> `OrderPlacedReceivedHandler`, `UniqueConstraintViolationException`

Možný problém, neověřeno. `UniqueConstraintViolationException` z vnitřního `doctrine_transaction` obvykle zavře EntityManager. Přijatá zpráva navíc běží přes `command.bus` (výchozí sběrnice) s middlewarem `doctrine_transaction`, jehož vnější flush nebo commit může selhat, i když catch duplicitu spolkne.

Návrh: ověřit v repozitáři ukázek; případně zpracovávat příchozí zprávy na busu bez `doctrine_transaction` nebo po zachycení duplikátu resetovat EntityManager.
Jde o kód, v angličtině beze změny. Neověřeno.

### ddd_pain_points.md – `#b1-outbox`, FAQ „Jak řešit Outbox Pattern…“

> Kombinace s idempotentními konzumenty zajišťuje at-least-once doručení bez duplicit na straně zpracování.

Věta míchá, kdo co zaručuje. At-least-once doručení zajišťuje outbox, duplicitnímu zpracování brání idempotentní konzumenti.

Návrh: „Outbox sám zaručuje doručení at-least-once; idempotentní konzumenti zajistí, že opakované doručení nezpůsobí duplicitní zpracování.“
V angličtině opraveno.

### ddd_pain_points.md – `#c2-stavy`, blok kódu

> `public function __construct(` u `Order`

Kanonický `Order` (A5 v téže kapitole) má privátní konstruktor a vzniká jen přes `place()`. Veřejný konstruktor je proti konvenci.

Návrh: změnit na `private function __construct(` a v komentáři ponechat poznámku, že továrnu `place()` výřez vynechává.
Jde o kód, v angličtině beze změny.

### ddd_pain_points.md – `#c3-acl`, `StripePaymentGateway::refund()`

> `/** @throws RefundFailedException */` na portu

Adaptér nechytá výjimky Stripe a nepřekládá je na `RefundFailedException`, takže výjimka Stripe protéká skrz ACL.

Návrh: obalit volání `refunds->create()` do `try/catch (\Stripe\Exception\ApiErrorException $e)` a vyhodit `RefundFailedException`, nebo v textu přiznat, že výřez překlad chyb u refundu vynechává.
Jde o kód, v angličtině beze změny.

### ddd_pain_points.md – `#d1-form` / `#d2-api-platform`

> `items: array_map(fn($i) => new OrderItemDto(...), $data->items)` (D1) vs. `items: $data->items` (D2)

Stejná varianta `PlaceOrder` dostává `items` ve dvou různých tvarech. D1 navíc používá variantu `PlaceOrder` s `orderId`, kterou zavádí až D2.

Návrh: sjednotit tvar položek (buď `OrderItemDto` v obou, nebo pole s phpdoc `list<array{productId: string, quantity: int}>`) a v D1 odkázat na variantu `PlaceOrder` z D2.
Jde o kód, v angličtině beze změny.

### ddd_pain_points.md – `#d2-code-heading`

> StateProcessor jako adapter k Application Service

Processor odesílá command na sběrnici, nevolá Application Service. Totéž platí pro „adaptéry k Application Services“.

Návrh: „StateProcessor jako adaptér k aplikační vrstvě“.
V angličtině opraveno ve větě; text nadpisu je přeložen doslova kvůli shodě s češtinou.

### ddd_pain_points.md – `#a5-identity`

> Mapování identifikátoru v Doctrine. Ukázka mapuje primitivní string; …

První věta je fragment bez slovesa.

Návrh: „Následuje mapování identifikátoru v Doctrine. Ukázka mapuje primitivní string; …“
V angličtině opraveno.

### ddd_pain_points.md – `#a1-transakce`

> Obhajitelná je jen některá z výjimek, které rozebírá sekce …

Formulace je těžkopádná a čte se jako „právě jedna z výjimek“.

Návrh: „Obhájit lze jen výjimky, které rozebírá sekce …“
V angličtině opraveno.

### ddd_pain_points.md – `#e1-management`

> metrika „bugů na tisíc řádků“ je u refaktoringu zavádějící sama o sobě

Metrika se objeví odnikud. V tabulce není, čtenář tedy neví, proč se odmítá.

Návrh: „Oblíbená metrika „bugů na tisíc řádků“ chybí v tabulce záměrně: u refaktoringu je zavádějící sama o sobě, mění se jí jmenovatel.“
V angličtině přeloženo tak, jak je.

### anti_patterns.md – `#anemicky-domenovy-model`

> Fowler sám uznal, že argument čistotou OOP nestačí, a připojil druhý, nákladový

Věta Fowlerovi přisuzuje víc, než řekl. Neříká, že argument OOP nestačí, jen přidává druhý, nákladový.

Návrh: „K argumentu čistotou OOP připojil Fowler druhý, nákladový“.
V angličtině opraveno.

### anti_patterns.md – `#logika-v-infrastrukture`, odstavec za kódem

> Zde vede hranice, kterou lze přehlédnout, a netvoří ji sběrnice.

Věta je nejasná: není zřejmé, co hranici tvoří, když ne sběrnice.

Návrh: „Právě tady vede hranice, kterou lze snadno přehlédnout. Netvoří ji sběrnice, ale třída události a její kontrakt.“
V angličtině opraveno částečně: věta je upřesněna, třída a její kontrakt se ale jmenují až v následující větě, stejně jako v češtině.

### anti_patterns.md – `#ubiq-spravne-heading`, komentář v `PolicyHolder`

> // Specifický pojišťovací identifikátor

Věcná chyba u `BirthNumber`: rodné číslo je národní identifikátor osoby, ne pojišťovací.

Návrh: `// Rodné číslo – národní identifikátor osoby`
V angličtině opraveno (jen komentář).

### anti_patterns.md – `#udalosti-spravne-heading`, komentář v `OrderPlaced`

> Kdy to zapsal systém - údaj patří infrastruktuře, ne doméně.

Komentář odporuje kódu, který `recordedAt` nastavuje v konstruktoru doménové události.

Návrh: „Kdy to zapsal systém – údaj infrastruktury, ve výřezu kvůli stručnosti nastavený zde.“
V angličtině opraveno (jen komentář).

### anti_patterns.md – `#mutovatelne-udalosti`

> v event sourcingu

Nekonzistentní termín: zbytek knihy píše název vzoru jako Event Sourcing.

Návrh: „v Event Sourcingu“.
V angličtině opraveno.

### anti_patterns.md – `#ubiq-spravne-heading` a `#ubiq-mapa-heading`

> Pojistné plnění → Claim

Mapování je nepřesné. „Pojistné plnění“ je výplata pojišťovny, kdežto claim je žádost pojištěnce (nárok, hlášení škody).

Návrh: „Nárok na pojistné plnění (hlášení škody) → Claim“.
V angličtině vykresleno jako „Insurance claim“.

### anti_patterns.md – `#infra-spravne-heading`, kód

> `new UserNotFoundException($command->userId)`

Dvě chyby. „Tenký“ `UserController` leží v namespace `App\UserManagement\Registration\Command` a chybí mu `use` pro `MessageBusInterface` a `ActivateUser`. A výjimka bere syrový string v konstruktoru, zatímco ostatní výjimky knihy mají pojmenované konstruktory typu `::forUser(UserId)`.

Návrh: dát controlleru vlastní blok s `namespace App\UserManagement\Registration\Controller;` a chybějícími importy; použít `UserNotFoundException::withId(new UserId(...))`.
Jde o kód, v angličtině beze změny.

### anti_patterns.md – `#agregat-spravny-heading`, kód

> `EmptyOrderException::cannotBePlaced()` v `totalAmount()` vs. `::cannotConfirm()` v `confirm()`

Pro tutéž situaci prázdné objednávky existují dva názvy a „cannot be placed“ se k výpočtu součtu nehodí.

Návrh: použít na obou místech jeden pojmenovaný konstruktor, např. `EmptyOrderException::noItems()`.
Jde o kód, v angličtině beze změny.

### anti_patterns.md – `#sdilena-databaze`, kód anti-vzoru

> `use App\Ordering\Domain\ValueObject\OrderId;`

`DoctrineOrderRepository` importuje `OrderId`, který nepoužívá. Jde o kosmetiku.

Návrh: odstranit tento `use`.
Jde o kód, v angličtině beze změny.

### when_not_to_use_ddd.md – `#small-team` a `#unclear-domain`

> V bodě 7 experti existují, ale doména samotná je nejasná a nikdo neví, co modelovat.

Sekce si odporují. Bod 7 se jmenuje „experti nejsou k dispozici“ a říká „Doménový expert buď neexistuje, nebo nemá čas spolupracovat“.

Návrh: „V bodě 7 nechybí jen experti: nejasná je doména sama a nikdo neví, co modelovat.“
V angličtině opraveno.

### when_not_to_use_ddd.md – `#migration-paradox-heading`

> legacy → nech být

Tykání, které kniha zakazuje i v hesle.

Návrh: „legacy → nechat být“.
V angličtině se netýká (angličtina tykání nerozlišuje, „leave it alone“).

### when_not_to_use_ddd.md – `#when-ddd-fits`

> Tam, kde neplatí ani většina z pěti podmínek

Větu lze číst jako „kde neplatí ani většina“.

Návrh: „Tam, kde většina z pěti podmínek neplatí“.
V angličtině opraveno („Where most of the five conditions do not hold“).

### when_not_to_use_ddd.md – FAQ 1 (`#crud-admin`)

> například přes EasyAdmin nebo Sonata Admin

FAQ doporučuje alternativu, kterou sekce nezmiňuje. Sekce uvádí EasyAdmin 5, API Platform a Forms + Doctrine, Sonata Admin je jen v FAQ.

Návrh: „například přes EasyAdmin nebo API Platform“, nebo doplnit Sonatu do seznamu.
V angličtině neopraveno, překlad zůstává věrný.

### when_not_to_use_ddd.md – `#startup` a `#no-knowledge`

> [Bounded Contextů](/zakladni-koncepty) a [agregáty, Bounded Contexty, …](/zakladni-koncepty)

Odkaz na Bounded Context vede na kapitolu o stavebních blocích. Ta sice má sekci `#bounded-contexts`, strategické vysvětlení je ale v `/context-mapping` nebo `/co-je-ddd`.

Návrh: odkaz „Bounded Contextů“ vést na `/zakladni-koncepty#bounded-contexts`.
V angličtině neopraveno, cesty odkazů zůstávají.

### when_not_to_use_ddd.md – `#crud-compare-heading`, kód

> `private array $domainEvents = []` a `Article::create`

Předimenzovaný příklad `Article` nepoužívá API knihy, tedy `AggregateRoot::record()`. Je to obhajitelné, protože jde o záměrný anti-vzor.

Návrh, jen pokud se konzistence chce: `final class Article extends AggregateRoot` a `$this->record(new ArticleRenamed(...))`.
Jde o kód, v angličtině beze změny.

### when_not_to_use_ddd.md – `#migration-paradox-heading`

> O obětování architektury rozhoduje tým, který ji napsal.

Neověřeno. Výrok je připsán Fowlerovu článku *Sacrificial Architecture*, překladatel ho z paměti nepotvrdil a článek nezkontroloval.

Návrh: ověřit zdroj; pokud tam věta není, přepsat jako parafrázi bez „rozhoduje“.
V angličtině přeloženo tak, jak je. Neověřeno.

### practical_examples.md – `#workery` (úvod instalace těsně před ním), odstavec o balíčcích

> `twig-bundle` a `form` potřebují kontrolery, které vracejí HTML.

Závislost je obrácená: kontrolery potřebují balíčky, ne naopak.

Návrh: „Kontrolery, které vracejí HTML, potřebují `twig-bundle` a `form`.“
V angličtině opraveno.

### practical_examples.md – tentýž odstavec

> každá položka ale odpovídá jedné kapitole

Doslova to neplatí, např. `egulias/email-validator` a `doctrine-messenger` vlastní kapitolu nemají.

Návrh: „každá položka ale má důvod v některé z kapitol“.
V angličtině opraveno.

### practical_examples.md – `#cart-aggregate`

> Agregát `Cart` hlídá pravidlo: … Obě metody nesoucí invariant…

Věta jmenuje jedno pravidlo, ale pak mluví o „obou metodách“. `checkout()` hlídá i další invarianty.

Návrh: „Agregát `Cart` hlídá mimo jiné pravidlo: …“
V angličtině opraveno („among other things“).

### practical_examples.md – `#user-mgmt-structure`

> `ValueObject/UserId.php, Email.php, HashedPassword.php`

Řádek `ValueObject/` ve stromu neuvádí `UserName`, který agregát `User` i následující text používají.

Návrh: `ValueObject/UserId.php, UserName.php, Email.php, HashedPassword.php`
V angličtině opraveno (jde o výpis adresáře, ne PHP, počet řádků zůstal).

### practical_examples.md – FAQ „Lze strukturu z těchto příkladů přímo převzít…“

> chybí jim autentizace, autorizace

Odporuje sekci 23.03, která obsahuje Authentication slice i integraci Security.

Návrh: „chybí jim úplná autentizace a autorizace“.
V angličtině opraveno („complete authentication and authorization“).

### practical_examples.md – tatáž odpověď ve FAQ

> Doporučená dlouhodobá architektura v kapitole …

Větě chybí sloveso.

Návrh: „Doporučenou dlouhodobou architekturu popisuje kapitola …“
V angličtině opraveno.

### practical_examples.md – `#add-item-handler`

> `ProductRepository` ve struktuře projektu výše nefiguruje záměrně: v Cart kontextu existuje jen jako rozhraní (port)

Pokud port žije v kontextu Cart, patří do stromu pod `Cart/Domain/Repository/`. Vynechání nevysvětluje to, odkud je implementace.

Návrh: přidat `ProductRepository.php` do stromu vedle `CartRepository.php`, nebo přeformulovat na „implementaci ve struktuře záměrně nemá – dodává ji kontext Catalog“.
V angličtině neopraveno, věta přeložena tak, jak je.

### case_study.md – `#architecture`, poslední odstavec

> Konkrétní ukázka projekce, která naslouchá událostem ze tří kontextů

`ProjectListProjection` zpracovává události jen ze dvou kontextů, ProjectManagement a TaskManagement.

Návrh: „…která naslouchá událostem ze dvou kontextů (ProjectManagement a TaskManagement)…“
V angličtině opraveno.

### case_study.md – `#co-neukazuje-heading`

> `save()`, `findById()`, `findByMemberId()`, `all()`

Callout tvrdí, že rozhraní repozitáře lze odvodit z volajícího kódu, žádný ukázaný kód ale `findById()` nevolá. `AssignTaskHandler` volá `$this->taskRepository->get($taskId)`.

Návrh: „`save()`, `get()`, `findByMemberId()`, `all()`“.
V angličtině opraveno (jen próza).

### case_study.md – `#trade-off-sync-acl-heading`

> Synchronní ACL přes port vs. asynchronní reakce na event

Nadpis i poučení 10 („synchronní ACL přes port“) odporují sekci `#architecture`, která výslovně říká „Hranici … drží port, ne Anti-Corruption Layer“ a že „ACL“ jen pojmenovává cílový stav.

Návrh: nadpis „Synchronní ověření přes port vs. asynchronní reakce na event“, poučení 10 „synchronní ověření přes port“.
V angličtině opraveno, kotva se nemění.

### case_study.md – FAQ 1

> strategické (context map)

Malé písmeno nesedí s „Context Map“ jinde v knize.

Návrh: „(Context Map)“.
V angličtině opraveno.

### case_study.md – `#architecture`, adresářový strom

> (chybí `MemberRemoved.php`, `AssigneeNotProjectMemberException.php`, `ProjectNotFoundException.php`)

Strom vynechává soubory, na které kód kapitoly spoléhá: `MemberRemoved.php` v `ProjectManagement/Domain/Event/` a obě výjimky v `TaskManagement/Domain/Exception/`, všechny importované v `Project.php` a `AssignTaskHandler.php`.

Návrh: doplnit tyto tři soubory do stromu.
Jde o kód, v angličtině beze změny (strom je blok kódu, počet řádků se nemění).

### case_study.md – `#project-model-heading`, za kódem

> `ProjectOwnerCannotBeRemovedException` dědí z `\DomainException`

Strom obsahuje i `SharedKernel/Domain/Exception/DomainException.php` „Základní doménová výjimka“, takže není jasné, která základní třída se myslí.

Návrh: buď „dědí z `App\SharedKernel\Domain\Exception\DomainException`“, nebo základní výjimku ze stromu odstranit.
Jde o kód, v angličtině beze změny.

### ddd_ai.md – `#ubiquitous-language`

> Fine-tuning navíc dělá levný model levnějším a rychlejším.

Věta nedává smysl a neodpovídá tomu, co uvádí InfoQ. Evans říká, že fine-tuning dělá levný model levnějším a rychlejším než drahý.

Návrh: „Doladěný levný model je navíc levnější a rychlejší než drahý univerzální.“
V angličtině opraveno.

### ddd_ai.md – `#testovani`

> Kent Beck, autor TDD a Extreme Programming

Beck TDD znovuobjevil a zpopularizoval, není jeho jediným autorem.

Návrh: „Kent Beck, který TDD zpopularizoval a stojí za Extreme Programming“.
V angličtině opraveno („who popularized TDD and created Extreme Programming“).

### ddd_ai.md – `#testovani`, citát Fowlera

> You've got to treat every slice as a PR from a rather dodgy collaborator…

Neověřeno. Přesné znění se nepodařilo ověřit.

Návrh: zkontrolovat proti podcastu nebo článku; pokud to nejde potvrdit, parafrázovat (Fowler radí brát každý kus vygenerované práce jako PR od velmi produktivního, ale nedůvěryhodného spolupracovníka).
V angličtině parafrázováno. Neověřeno.

### ddd_ai.md – `#komplexita-vs-crud`

> over-complicating things

V přepisu je „over complicating“ bez pomlčky. K atribuci chybí rok.

Návrh: shodovat se s přepisem a doplnit rok: „– DHH, Lex Fridman Podcast, 2025“.
V angličtině opraveno obojí.

### ddd_ai.md – `#testovani` a `#zdroje`

> DHH, The New Stack, 2025

Neověřeno. Citát o „competence draining“ je připsán The New Stack, seznam zdrojů ale uvádí jako zdroj přepis Lex Fridman. Stažený přepis tu větu neobsahuje (možná není doslovná, nebo je při střihu vynechána).

Návrh: ověřit proti audiu; případně změnit zdrojový řádek na „Zdroj citátu „crud monkeys“…; výrok „competence draining…“ přináší referát The New Stack“.
V angličtině neopraveno, ponecháno jako v češtině. Neověřeno.

### ddd_ai.md – `#llm-jako-komponenta` vs. `#zdroje`

> aplikace Domain Navigator

Tělo kapitoly říká, že název Domain Navigator se objevuje až v textu z ledna 2026, položka zdrojů k článku ze srpna 2025 ale píše „aplikace Domain Navigator“.

Návrh: „Evansův vlastní text: aplikace (později pojmenovaná Domain Navigator) a rozlišení…“
V angličtině opraveno.

### ddd_ai.md – `#zaver`

> Fowler a Beck jsou opatrně optimističtí a volají po nových nástrojích a metrikách.

Kapitola ukazuje po nových metrikách volat jen Fowlera. Beck argumentuje disciplínou přes TDD.

Návrh: „…opatrně optimističtí; Fowler volá po nových nástrojích a metrikách, Beck po disciplíně přes testy.“
V angličtině opraveno.

### ddd_ai.md – FAQ 1

> Proč AI nástroje generují lepší kód v projektech s Ubiquitous Language?

Otázka bere jako fakt něco, co odpověď sama označuje za nezměřené.

Návrh: „Proč by AI nástroje měly generovat lepší kód v projektech s Ubiquitous Language?“
V angličtině opraveno („Why would AI tools…“).

### ddd_ai.md – celá kapitola

> Bounded Contexts (nadpis a FAQ) vs. Bounded Contexty (text)

Čeština míchá dvě podoby množného čísla.

Návrh: používat jednu podobu důsledně.
V angličtině opraveno (všude „Bounded Contexts“).

### ddd_ai.md – úvod

> …má vlastní sekci.

Věta neříká, kterou sekci.

Návrh: „…má vlastní [sekci ai.05](#llm-jako-komponenta).“
V angličtině opraveno částečně: doplněno číslo „(ai.05)“, odkaz ne, aby se zachoval počet odkazů.

### migration_from_crud.md – `#acl-legacy`

> Postup je v kapitole [Architektonické testy](/testovani-ddd#architektonicke-testy)

Odkaz míří na sekci, text ji ale nazývá kapitolou.

Návrh: „Postup popisuje sekce [Architektonické testy](/testovani-ddd#architektonicke-testy) kapitoly Testování DDD.“

### migration_from_crud.md – `#rizika-a-doporuceni`, „Proč migrace selhávají“

> [Knowledge silos](/ddd-v-praxi-kde-to-boli#e3-silos)

Text odkazu neodpovídá nadpisu cíle „Knowledge silos a bus factor“.

Návrh: „[Knowledge silos a bus factor](/ddd-v-praxi-kde-to-boli#e3-silos)“.

### migration_from_crud.md – `#bezpecne-zmeny` (Parallel Change)

> popisuje ji čtyřfázová migrace dat v sekci [Strangler Fig Pattern](#strangler-fig)

Čtyřfázová migrace dat leží v sekci `#datova-migrace-strangler-heading`, ne v sekci Strangler Fig Pattern.

Návrh: odkaz zacílit na `#datova-migrace-strangler-heading` (změnit v obou jazycích současně).

### microservices_and_ddd.md – `#ops-pravidlo-heading` a `#kdy-modular-heading`

> (orchestrátor, centralizované logging, distributed tracing, …)

Neshoda rodu: „logging“ je mužského rodu a v jednotném čísle. V `#kdy-modular-heading` stejná chyba ve větě „žádné centralizované logging a tracing“.

Návrh: „centralizovaný logging“; v druhém místě „žádný centralizovaný logging ani tracing“.

### templates/ddd/glossary.html.twig – `term-big-ball-of-mud`, `term-anemicky-model`, `term-primitive-obsession`

> `<span class="term-en">(… – anti-vzor)</span>`

Span `term-en` drží „anti-vzor“. Parser vyhledávacího indexu ho čte jako anglický
název, takže se „anti-vzor“ indexuje jako anglický termín.

Návrh: ze spanů „anti-vzor“ vypustit (např. `<span class="term-en">(Anemic Domain Model)</span>`)
a to, že jde o anti-vzor, říct v definici.

### templates/ddd/glossary.html.twig – `term-klicova-domena`, `term-podporna-subdomena`, `term-genericka-subdomena`, `term-vsudypritomny-jazyk` a další

Heslo je anglicky a span `term-en` drží český název („(jádrová doména)“) – opak
toho, co název třídy říká.

Návrh: v komentáři parseru uvést, že span znamená „druhý jazyk“, nebo pořadí prohodit.

### templates/ddd/glossary.html.twig – `term-port`, `term-stub`, `term-mock`, `term-fake`, `term-event-store`, `term-causation-id`, `term-invariant`

Span jen opakuje heslo („Port (Port)“).

Návrh: tyto spany odstranit.

### templates/ddd/glossary.html.twig – JSON-LD

Chybí `"inLanguage": "cs"` a `mainEntityOfPage.@id` se skládá z `pathInfo`.

Návrh: doplnit `"inLanguage": "cs"` a použít `{{ url('glossary') }}`.

### templates/ddd/cheat_sheet.html.twig – `#must-read`

> Zdroje a další četba

Text odkazu nesedí s katalogovým názvem „Zdroje“ (`resources`).

Návrh: „na samostatné stránce <a>Zdroje</a>“, nebo ponechat, pokud H1 stránky
skutečně zní „Zdroje a další četba“.

### templates/ddd/resources.html.twig – B05

> Implementing DDD, CQRS and Hexagonal Architecture in Symfony

Název článku Jakuba Skowrona vypadá zkráceně; slug URL zní „Elevate your Symfony
projects: implementing DDD, CQRS and hexagonal architecture“.

Návrh: ověřit a použít plný název v obou jazycích. Neověřeno.

### templates/ddd/security_policy.html.twig – meta_description, deck, `#disclosure`

Střídá se „já“ a „my“: meta „jak s nimi nakládáme“, deck „jakým s hlášeními
nakládám“, `#disclosure` „který společně dohodneme“.

Návrh: meta „…a jak se s nimi nakládá.“, v `#disclosure` „…v rozumném časovém
horizontu, na kterém se strany dohodnou.“ (nebo všude „já“).

### templates/ddd/security_policy.html.twig – úvodní odstavec

> chyby v kódu šablon, problematickou závislost, či konfiguraci serveru

Zbytečná čárka před „či“; „konfiguraci serveru“ neříká, co je s ní špatně.

Návrh: „…chyby v kódu šablon, problematickou závislost nebo chybnou konfiguraci serveru.“

### templates/ddd/security_policy.html.twig – callout Kontakt

> hlaste prosím … prosím odložte

„Prosím“ ve dvou sousedních větách.

Návrh: „Veřejné zveřejnění (issue, blogpost) odložte do doby, než bude problém opraven.“

## Vyřešené

(zatím nic)
