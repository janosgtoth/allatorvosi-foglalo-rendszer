# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Stack

Laravel + PHP, PostgreSQL, Eloquent, Inertia.js + React + TypeScript, Vite, Tailwind CSS, shadcn/ui. Fortify, Policies, Spatie Laravel Permission. Queue (adatbázis), Scheduler, Mail (Mailpit), Reverb + Echo. Caddy, PHP-FPM, Docker Compose. Pest és Playwright.

## Users

- **Gazdi:** kisállat gazdája, többnyire telefonon, otthonról vagy már a rendelőben. Fiók nélkül foglal időpontot, majd e-mailben kapott linkkel jelzi, hogy megérkezett. Lehet idősebb, siet vagy aggódik a beteg állata miatt.
- **Munkatárs (állatorvos, asszisztens):** a rendelői tableten vagy gépen dolgozik, vizitek között. A saját napi vizitjeit és szüneteit látja, elbírálja a kérelmeket, kézzel foglal, érkeztet, a közös várólistáról behív, majd lezárja a vizitet. Más orvos foglalási adatait nem láthatja.
- **Admin (rendelővezető):** minden munkatársi műveletet elvégezhet bármely naptárban. Kezeli a napi és heti összesítő nézetet, a fiókokat, a szolgáltatásmenüt, a beosztást, a szüneteket, a szabadságokat, az eszközöket, a levélhibákat és a naplót.
- **Sorszámkiadó (eszközprofil, nem ember):** érintőképernyős tablet a bejáratnál. Az időpont nélkül érkező gazdi egy gombnyomással négykarakteres kódot kap.
- **Behívókijelző (eszközprofil, nem ember):** csak olvasható tablet a váróteremben, amelyet távolról néznek. Az aktuális kódot, az opcionális célállomást és legfeljebb három korábbi behívást mutatja.

## Product Purpose

A rendszer egyetlen rendelő számára, egy helyi telepítésben kezeli az online és a helyben rögzített előjegyzéseket, valamint az időpont nélkül érkezőket. Egy közös naptár van, és minden foglalásról a rendelő szervere dönt. A váróteremben a gazdikat név nélkül, kóddal hívják be. A sorrendről a személyzet dönt.

A rendszer akkor sikeres, ha:
- a gazdi néhány érintéssel jó időpontot foglal, és pontosan tudja, mi a következő lépés;
- a személyzet egy pillantással átlátja a napját és a várakozókat;
- a közös tableteken soha nem jelenik meg személyes adat.

## Positioning

A rendszer a rendelő saját gépén fut, és a rendelőn belül internet nélkül is működik. Az online és a helyben foglalt időpontok ugyanabba a naptárba kerülnek. Mindkét érkezési út (e-mailes link és sorszámkiadó) ugyanazt a név nélküli, négykarakteres behívókódot adja. Nincs automatikus behívás és nincs hallgatólagos elfogadás: a személyzet dönt, a rendszer ebben segít.

## Operating Context

- **Telephely:** egy rendelő. A nyilvános adatok (név, cím, telefon) a `.env`-ből jönnek (`CLINIC_*`); a minta: 1234 Budapest, Minta utca 1., +36 1 234 5678. A nyitvatartás mintája hétfőtől péntekig 10–20, szombaton 10–12, vasárnap 18–20 óra. Online időpontot csak az admin által közzétett sáv ad.
- **Eszközök és méretek:**
  - gazdi: telefon, 390 × 844 képpont;
  - személyzet és váróterem: tablet, 768 × 1024 és 1024 × 768 képpont;
  - admin: tablet vagy asztali gép.
- **Közös tabletek:** a sorszámkiadó és a kijelző párosított eszköz. Személyzeti bejelentkezés nem maradhat rajtuk.
- **Váróterem:** az emberek távolról, állattal a kezükben, olykor stresszes helyzetben olvassák a kijelzőt. Mindkét sorszámkiadó-képernyőn ott a felirat: „Sürgős esetben azonnal szóljon a személyzetnek!”
- **Hibaállapotok:**
  - internetkimaradáskor a személyzet és a tabletek tovább dolgoznak, a levelek várakoznak;
  - ha a szerver nem érhető el, a tabletek elrejtik az elavult kódokat;
  - ha az élő kapcsolat (Reverb) megszakad, 5 másodpercenkénti lekérdezés pótolja.

## Capabilities and Constraints

- **A kötelező szabályok** a `docs/KOVETELMENYEK.md`-ben vannak, az átvételi példák a `docs/ATVETEL.md`-ben, a műszaki javaslatok a `docs/MUSZAKI-TERV.md`-ben.
- **Öt felület:**
  - gazdi: mobilos foglalás és érkezés;
  - munkatárs: napi nézet;
  - admin;
  - sorszámkiadó;
  - behívókijelző.
- **Hármas belépés a gazdi kezdőoldalán:** „Vizit típusa szerint”, „Munkatárs szerint”, „Legkorábbi időpont”. Az időpont-rácsot tízpercenként számoljuk. Új állatnál az állatfaj kötelező.
- **Foglaló gomb:** kézi jóváhagyásnál „Kérelem elküldése”, automatikusnál „Időpont foglalása”. Ha az időpont közben elfogy, a kitöltött adatok megmaradnak, és az időpontlista frissül.
- **Állapotfeliratok (magyarul):**
  - foglalás: Jóváhagyásra vár, Visszaigazolva, Elutasítva, Lejárt, Lemondva, Nem jelent meg, Ellátva;
  - jegy: Megérkezett / Várakozik, Behívva, Ellátás alatt, Ellátva, Érvénytelenítve.
- **Szóhasználat:** vizit, kérelem, foglalás, behívókód (négy jól megkülönböztethető karakter), jegy, sorszámkiadó, kijelző, célállomás (például „2. rendelő”), speciális sáv, függő kérelem, gazdi, munkatárs.
- **QR-kódos érkezés (felhasználói döntés, ADR-0001):** egy közös ajtómatrica. Előjegyzett gazdi a behívókóddal és a kisállat nevével jelez érkezést; időpont nélkül érkező rövid panasszal kódot kér a saját telefonján (korlátokkal, a személyzet érvényteleníthet). Az e-mailes „Megérkeztem” gomb megmarad.
- **Kijelző:** egy aktuális kód és legfeljebb három korábbi, mindegyik tíz percig látszik. Ha nincs behívás: „Kérjük, figyelje a kijelzőt!”
- **Nincs benne:** több telephely, teremfoglalás, számlázás, fizetés, SMS, natív alkalmazás, betegnyilvántartás, diagnosztika, gazdi által indított lemondás, ügyfélkereső.
- **Érkezés (felhasználói döntés, 2026-12-15):** a kezdés előtt 10 perctől a tervezett végig jelezhető. QR-érkezésnél a kisállat nevét tűréssel fogadjuk el: az ékezet, a kisbetű és a szóköz nem számít, és legfeljebb egy betű elírás elfogadható.
- **Rövid ügyintézés (felhasználói döntés, 2026-12-15):** előre felvett, kb. 5 perces vizittípusok (gyógyszervásárlás, székletminta leadása stb.).
- **Adatmegőrzés (felhasználói döntés, 2026-12-15):** egy éjszakai ütemezett feladat anonimizálja a nap behívott vagy lezárt vizitjeit. Törlődik a gazdi neve, a kisállat neve és az e-mail-cím; a panasz és az állatfaj megmarad. Ellátás közben a nevek még láthatók. A soha be nem hívott foglalásokra is vonatkozik (felhasználói döntés, 2026-12-15): a lemondott, elutasított és lejárt foglalás a lezárását követő éjszakán, a meg nem jelent a vizit napjának éjszakáján anonimizálódik.
- **Élesítés előtt megadandó (a fejlesztés addig kitalált demóadattal és helyőrzőkkel halad):**
  - a végleges orvosi beosztás és a közzétett sávok;
  - a feladó e-mail-címe;
  - a nyilvános webcím;
  - lesz-e célállomás a gyakorlatban (addig opcionális).

## Brand Commitments

- **Név:** a rendelő neve beállítás (`CLINIC_NAME`, `CLINIC_SHORT_NAME`); a minta „Minta Állatorvosi Rendelő”, röviden „Minta Rendelő”.
- **Logó:** szöveges: tintakörvonalas kereszt és a rendelő neve (`resources/js/components/foglalo/logo.tsx`). Képfájl nincs; saját logóhoz ezt az egy komponenst kell átírni.
- **Színek:** türkiz (`#12BAC0`), mélytürkiz (`#007E84`), sürgős piros (`#EA1E30`), tinta (`#1E2124`). Részletek: `DESIGN.md`.
- **Hangnem:** magázó, nyugodt, közvetlen, rövid mondatokkal, hivatalos kódolás nélkül (például „Kérjük, válasszon másikat!”). Minden felirat, dátum, állapot, hibaüzenet és e-mail magyar.

## Evidence on Hand

- **Dokumentumok:** `docs/KOVETELMENYEK.md`, `docs/MUSZAKI-TERV.md`, `docs/ATVETEL.md`.
- **Előnézet:** helyi környezetben a `/elonezet` minden képernyőt és állapotot megmutat kitalált demóadattal (Bodri, Cirmi, Mogyoró; K7M4, P5R2).
- **Ami nincs:** valódi rendelő adata. A demóadat mindig kitalált és ilyennek jelölt. Valódi e-mail-címre semmi nem megy ki.

## Product Principles

1. **Egy naptár, egy igazság.** A szerver dönt. A felület soha nem ígér olyan időpontot, amelyet nem tud megadni.
2. **Név nélkül a közös térben.** A sorszámkiadón és a kijelzőn nincs név, állatnév, panasz vagy pontos foglalási idő.
3. **A személyzet dönt, a rendszer támogat.** Nincs automatikus behívás és nincs hallgatólagos elfogadás. Minden állapotváltás jól látható és visszakövethető.
4. **Nyugodt út stresszes helyzetben.** A gazdi mindig tudja, hol tart, mi a következő lépés, és melyik számot hívhatja.
5. **Inkább rejts el, mint hogy elavultat mutass.** Kapcsolathibánál a felület jelzi az állapotot, és nem mutat régi adatot.

## Accessibility & Inclusion

- **Követelmény:** WCAG 2.2 AA.
- **Érintés:** az érinthető elemek legalább 48 × 48 képpontosak.
- **Jelzések:** látható fókuszjelzés, szöveges állapotjelzés (nem csak szín), olvasható kontraszt minden kijelzőn.
- **Naptár:** húzás nélkül is kezelhető.
- **Olvashatóság:** a kijelző kódjai távolról is olvashatók. A kódkészlet kerüli az összetéveszthető karaktereket.
- **Ellenőrzött méretek:** 390 × 844, 768 × 1024 és 1024 × 768 képpont.

**Várakozási becslés (2026-12-15):** a gazdi a saját telefonján, a kódja mellett látja, hányan várnak előtte, és egy idősávot („kb. 10–20 perc”). A becslés a mai tényleges ellátási átlagból számol; a sorrendről a személyzet dönt, ezt a felület ki is mondja. A sorszámkiadón, a kijelzőn és a személyzeti listán nem jelenik meg.
