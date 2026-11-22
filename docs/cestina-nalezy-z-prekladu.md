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

## Vyřešené

(zatím nic)
