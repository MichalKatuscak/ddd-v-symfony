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

## Vyřešené

(zatím nic)
