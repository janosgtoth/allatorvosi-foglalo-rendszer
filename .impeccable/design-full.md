---
name: Minta Állatorvosi Rendelő
description: Foglaló és várótermi behívó egyetlen rendelőnek, a magyar sorszámos jegycsonk világában.
colors:
  turquoise: "#12bac0"
  teal: "#007e84"
  teal-ink: "#006a6f"
  ink: "#1e2124"
  paper: "#f3f6f5"
  ground: "#dde6e5"
  line: "#c9d3d2"
  mute: "#5b6466"
  urgent: "#ea1e30"
  urgent-ink: "#c8102e"
  amber-ink: "#8a5a00"
  sheet: "#ffffff"
typography:
  code-display:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "min(36cqh, 32cqw)"
    fontWeight: 800
    lineHeight: 1
  code-stub:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "2.25rem"
    fontWeight: 800
    lineHeight: 1
  headline:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.375rem"
    fontWeight: 800
    lineHeight: 1.25
  title:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 800
    lineHeight: 1.4
  body:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "15px"
    fontWeight: 600
    lineHeight: 1.4
  pill:
    fontFamily: "Atkinson Hyperlegible Next, ui-sans-serif, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 600
    lineHeight: 1
  time:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "15px"
    fontWeight: 500
    lineHeight: 1.4
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  full: "9999px"
spacing:
  hair: "6px"
  control-gap: "12px"
  gutter: "20px"
  section: "20px"
  page-y: "24px"
  gutter-wide: "32px"
components:
  button-primary:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
    typography: "{typography.label}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "48px"
  button-primary-hover:
    backgroundColor: "{colors.teal-ink}"
  button-ink:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.sheet}"
    rounded: "{rounded.lg}"
    padding: "16px 32px"
    height: "80px"
  button-outline:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "48px"
  button-outline-hover:
    backgroundColor: "{colors.ground}"
  button-destructive:
    backgroundColor: "{colors.urgent-ink}"
    textColor: "{colors.sheet}"
    rounded: "{rounded.lg}"
    padding: "0 20px"
    height: "48px"
  button-on-bar:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
    rounded: "{rounded.lg}"
    padding: "0 14px"
    height: "48px"
  input:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "4px 12px"
    height: "48px"
  ticket-stub:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    typography: "{typography.code-stub}"
    rounded: "{rounded.lg}"
    padding: "14px 20px"
  pill:
    textColor: "{colors.ink}"
    typography: "{typography.pill}"
    rounded: "{rounded.full}"
    padding: "4px 10px"
    height: "28px"
  pill-pending:
    textColor: "{colors.amber-ink}"
  pill-confirmed:
    textColor: "{colors.teal-ink}"
  pill-waiting:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.sheet}"
  pill-called:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
  choice-link:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.ink}"
    typography: "{typography.headline}"
    rounded: "{rounded.lg}"
    padding: "16px 20px"
    height: "96px"
  choice-link-hover:
    backgroundColor: "{colors.paper}"
  tab-selected:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.sheet}"
    typography: "{typography.label}"
    padding: "0 20px"
    height: "48px"
  staff-bar:
    backgroundColor: "{colors.teal}"
    textColor: "{colors.sheet}"
    typography: "{typography.title}"
    padding: "8px 20px"
    height: "64px"
  public-header:
    backgroundColor: "{colors.turquoise}"
    textColor: "{colors.ink}"
    padding: "12px 20px"
    height: "64px"
  bar-chip:
    backgroundColor: "{colors.sheet}"
    textColor: "{colors.teal}"
    rounded: "{rounded.full}"
    padding: "0 16px"
    height: "48px"
  urgent-notice:
    backgroundColor: "{colors.urgent}"
    textColor: "{colors.sheet}"
    padding: "16px 24px"
---

# Design System: Minta Állatorvosi Rendelő

## Overview

**Creative North Star: "A behívójegy"**

A rendszer egyetlen tárgy köré épül: a magyar rendelői és postai sorszám hőpapír jegycsonkja köré. A behívókód ugyanabban a csonkban jelenik meg a gazdi visszaigazolásán, a munkatárs várólistáján, a sorszámkiadón és a várótermi kijelzőn, így a gazdi és a munkatárs ugyanazt a tárgyat látja. A márka türkize nem díszítés, hanem mező: a gazdi fejléce, a kijelző és a sorszámkiadó teljes alapja, rajta mindig tinta szöveggel. A személyzet a mélytürkiz sávban dolgozik, a nap sorai fehér lapon, hajszálvonalakkal tagolva futnak.

A világ hangja nyugodt, olvasható és tárgyszerű: nagy érintési célok, fix cellás számok, egyetlen betűcsalád két változatban. A rendszer elutasítja a kategória alapértelmezését: fehér SaaS-kártyákat, oldalsáv-menüt, árnyékkal emelt dobozokat, lekerekített pasztell gombokat. A mélységet keret és tónus adja, nem árnyék.

**Key Characteristics:**
- Egy jel: a jegycsonk (2 px tintakeret, oldalt félköríves bevágás, szaggatott tépővonal).
- Türkiz mező tinta szöveggel; mélytürkiz sáv fehér szöveggel.
- Atkinson Hyperlegible Next a szöveghez, Atkinson Hyperlegible Mono a kódokhoz és időkhöz.
- Lapos felületek: keret, hajszálvonal és tónus tagol, árnyék nincs.
- Minden vezérlő legalább 48 px magas; a fókusz 3 px-es tintakeret.
- Csak világos mód: nappal használt tabletek, világos rendelő.

## Colors

Hűvös, türkiz–tinta paletta egyetlen meleg vészjellel: a türkiz a márka, a tinta a tartalom, a piros kizárólag a sürgősségé.

### Primary
- **Márkatürkiz** (#12bac0): elkötelezett mező a gazdi fejlécén, a kijelzőn és a sorszámkiadón, valamint a kijelölés háttere. Rajta csak tinta szöveg áll (6,79:1).
- **Mélytürkiz** (#007e84): a személyzeti sáv, az elsődleges gomb és a „Behívva” címke kitöltése, mindig fehér szöveggel (4,86:1). Az űrlapelemek `accent-color`-ja és a kurzor színe.
- **Mélytürkiz szöveg** (#006a6f): mélytürkiz szöveg és link világos alapon, valamint az elsődleges gomb hover-kitöltése; a #007e84 hőpapíron és alapon nem éri el az AA-t.

### Secondary
- **Sürgős piros** (#ea1e30): csak a sorszámkiadó sürgős sávja, jelölés, keret, ikon, és legalább 18,66 px-es félkövér fehér szöveg mögött.
- **Sürgős tinta** (#c8102e): hibaüzenet szövege és a romboló gomb kitöltése (fehér szöveggel 5,88:1).
- **Borostyán tinta** (#8a5a00): kizárólag a „Jóváhagyásra vár” állapot szövege és körvonala.

### Neutral
- **Tinta** (#1e2124): minden szöveg, a jegycsonk és a tintagomb, a fókuszkeret, a szakaszvonal és a kiválasztott fül.
- **Hőpapír** (#f3f6f5): a jegycsonk és a csendes panelek, a gördítősáv sávja.
- **Szürkészöld alap** (#dde6e5): másodlagos felület, hover-háttér a fehér lapon.
- **Hajszálvonal** (#c9d3d2): díszítő sorelválasztó; vezérlőkeretnek nem elég.
- **Halvány** (#5b6466): másodlagos szöveg, táblázatfejléc, súgó, és a vezérlők 1 px-es kerete (legalább 3:1 a lapon).
- **Lap** (#ffffff): a munkafelület, a kártyák, a mezők és a választóblokkok alapja.

A levelek egyezik a palettával (türkiz fejléc, szürkészöld alap, fehér lap); a levelezőkliensek sötét módjához a levélkeret saját sötét felülírásokat hordoz, ezek nem alkalmazás-tokenek.

### Named Rules
**The Ink On Turquoise Rule.** A márkatürkiz mezőn kizárólag tinta szöveg és tinta vezérlő áll; fehér szöveg türkizen soha.

**The Red Means Urgent Rule.** A piros csak sürgősséget, hibát vagy romboló műveletet jelent; más hangsúlyra nem használható.

**The Text Carries Meaning Rule.** Az állapotot mindig a magyar felirat hordozza; a szín csak megerősít.

## Typography

**Body Font:** Atkinson Hyperlegible Next (400, 600, 800; helyi fontsource, latin és latin-ext), tartalék `ui-sans-serif, system-ui, sans-serif`. Az olvashatóságra tervezett groteszk, amely kis méretben és távolról is megkülönbözteti a hasonló betűket.

**Label-Mono Font:** Atkinson Hyperlegible Mono (500, 800), tartalék `ui-monospace, monospace`. A behívókód 800-as vastagsággal, karakterenként egyforma, 1,12 ch széles cellában; az időpontok és azonosítók 500-as vastagsággal.

Az egész lapon `font-variant-numeric: tabular-nums` él, így a számok oszlopban is egymás alá kerülnek.

### Hierarchy
- **Code Display** (Mono 800, min(36cqh, 32cqw), 1): a kijelző aktuális behívókódja; a sorszámkiadó csonkjában clamp(3.5rem, 15vmin, 9rem).
- **Code Stub** (Mono 800, 2.25rem, 1): a jegycsonk kódja; méretek: 1.5rem (várólista), 2.25rem (lista), 3.625rem (gazdi visszaigazolás).
- **Headline** (800, 1.375rem, 1.25): a gazdi nagy belépőgombjainak címe.
- **Title** (800, 1.25rem): szakaszcímek (2 px tintavonal alatt); a személyzeti sáv címe 700-as vastagsággal.
- **Body** (400, 1rem, 1.5): folyó szöveg; a leírások legfeljebb 72ch szélesek.
- **Label** (600, 15px): mezőcímkék, fülek, táblázatsorok, választások.
- **Pill** (600, 13px, 1): állapotcímkék.
- **Time** (Mono 500, 15px): időoszlop, időpontok, azonosítók.

### Named Rules
**The Fixed Cell Rule.** Minden behívókód a `CallCode` fix celláiban jelenik meg, Mono 800-zal; a kód hossza és ritmusa minden felületen azonos.

**The One Family Rule.** Egy betűcsalád, két változat: Next a szöveghez, Mono a kódhoz és időhöz. Harmadik betűtípus nincs.

## Layout

A munkatársi nap 1024 × 768-as tabletre készül: fent 64 px-es mélytürkiz sáv, alatta `lg` (1024 px) felett kétoszlopos rács, balra a nap sorai (`minmax(0, 1fr)`), jobbra 300 px-es várólista; keskenyebben a várólista a sorok fölé kerül. A gazdi felület 390 × 844-re készül: türkiz fejléc, alatta legfeljebb 36rem (`max-w-xl`) széles oszlop 20 px-es oldalmargóval és 24 px-es függőleges margóval. A sorszámkiadó és a kijelző teljes képernyős, görgetés nélküli türkiz mező; a kijelző tipográfiája konténeregységekhez (`cqh`, `cqw`) méretezett.

A ritmus 4 px-es alapra épül: 6 px a címke és a mező között, 12 px a vezérlők között, 20 px az oldalmargó és a szakaszok belső térköze, adminon `lg` felett 32 px. Az admin listák hajszálvonalas soros táblázatok, nem kártyarácsok.

## Elevation & Depth

Lapos rendszer: felület-árnyék nincs. A rétegeket a tónus (türkiz mező, fehér lap, hőpapír panel, szürkészöld hover) és a keret (2 px tinta a hangsúlyos tárgyakon, 1 px halvány a vezérlőkön, hajszálvonal a sorok között) választja el. A kiválasztott rádióblokk második keretét belső, eltolás nélküli 1 px-es tintavonal adja (`inset 0 0 0 1px`), ez keret, nem emelés.

### Named Rules
**The Border Not Shadow Rule.** Ami kiemelkedik, kerettel emelkedik ki: a jegycsonk, a belépőgomb, a fülsor és a körvonalas gomb 2 px tintakeretet kap, árnyékot soha.

## Shapes

Visszafogottan lekerekített, nyomtatott forma. Az alapsugár 8 px (gombok, csonkok, belépőblokkok, fülsor), a mezők 6 px-esek, a kis jelölők 4 px-esek; teljesen kerek csak az állapotcímke és a sávon ülő chip. Beágyazott formánál a belső sugár a kereten belül csökken (fül: 5 px a 8 px-es, 2 px-es keretben), a külső fókuszgyűrű pedig nő (10 px a várólista-csonk körül).

A jegycsonk két oldalán félköríves bevágás van (sugara méret szerint 6–18 px), amelyet maszk vág ki, így a bevágáson az alatta lévő felület látszik türkiz, papír és fehér alapon is. A tépővonal 2 px-es szaggatott tintavonal; a kijelző előzményeit 3 px-es szaggatott vonal választja el.

## Components

### Jegycsonk (Signature Component)
A rendszer jele, minden felületen ugyanaz a tárgy. Hőpapír alap, 2 px tintakeret, 8 px sarok, két oldalt bevágás, opcionálisan szaggatott tépővonal és jobbra info-oldal. Négy méret: `sm` (várólista), `md` (listák, összesítő), `lg` (gazdi visszaigazolás), `xl` (sorszámkiadó). A kód fölötti felirat (pl. „Behívókód”) a csonkra nyomtatott mezőnév: 600-as, nagybetűs, 0.08em ritkítású. A csonk nem fókuszálható; kattintható csonkot gombba kell tenni, mert a maszk a külső fókuszkeretet levágná. Megjelenéskor (gazdi visszaigazolás, kijelző) felülről „beszakad” (`tear-in`, 200 ms); csökkentett mozgásnál azonnal áll.

### Gombok
Határozott, 48 px-es érintési célok 8 px-es sarokkal, 600-as betűvel.
- **Elsődleges:** mélytürkiz kitöltés, fehér szöveg; hover: mélytürkiz szöveg tónusa.
- **Tinta:** tinta kitöltés, fehér szöveg; a türkiz mezők fő művelete (`xl`: legalább 80 px magas, 1.5rem).
- **Körvonalas:** fehér lap, 2 px tintakeret; hover: szürkészöld.
- **Romboló:** sürgős tinta kitöltés, fehér szöveg.
- **Sávon:** a mélytürkiz sávon átlátszó, 2 px-es 70%-os fehér kerettel; hover: teljes fehér keret és 10%-os fehér tónus.
- **Állapotok:** fókusz 3 px-es tintakeret 2 px eltolással; tiltva 50% átlátszóság. Méretek: 48 px (alap és `sm`), 56 px (`lg`), legalább 80 px (`xl`).

### Állapotcímke (Pill / StatusBadge)
Körvonalas, teljesen kerek címke 1.5 px-es kerettel, 13 px-es 600-as szöveggel, legalább 28 px magasan. A keret a szöveg színét veszi át: borostyán (vár jóváhagyásra), mélytürkiz szöveg (megerősítve, ellátás alatt), halvány (elutasítva, lejárt, lemondva, nem jelent meg), tinta (lezárva). Kitöltött csak a várakozó (tinta) és a behívott (mélytürkiz) jegy.

### Várakozási idő
Egyetlen háromlépcsős skála: rövid várakozás halvány szöveg, közepes tinta félkövér órával, hosszú tinta kitöltésű címke fehér félkövér szöveggel. Kivétel: ha az előjegyzett gazdi a tervezett kezdéshez képest több mint 15 perce vár, a felirat sürgős tinta (piros) félkövér órával. Ez sürgősség, a Red Means Urgent szabály szerint; a felolvasónak szövegben is elhangzik.

### Mezők
Címke (15 px, 600) fölött, súgó (14 px, halvány) és magyar hibaüzenet (14 px, 600, sürgős tinta, ikonnal) alatta, 6 px-es térközzel. A beviteli mező fehér, 48 px magas, 6 px-es sarok, 1 px-es halvány keret; hibánál sürgős tinta keret. A rádiócsoport minden választása legalább 48 px magas, 8 px-es, halvány keretes sor; kijelölve tintakeret plusz belső tintavonal. A kódbevivő mezők (párosítás, QR-kód) 80 px magasak, 2 px tintakeretesek, Mono 800-zal.

### Navigáció
- **Személyzeti sáv:** 64 px-es mélytürkiz sáv; benne a fehér betűs kompakt logó, a lap h1-e, a dátumváltó sávon-gombjai és jobbra a fehér chip (mélytürkiz szöveg, kerek, linkként 48 px). 1280 px alatt a logóból csak a kereszt látszik (a név sr-only), a h1 1.125rem-re vált, így a sáv 1024 px-en egy sorban marad; 768 px-en a chip és a léptető második sorba törhet.
- **Gazdi fejléc:** 64 px-es türkiz sáv a tinta betűs kompakt logóval (kereszt és a rendelő rövid neve); a vissza-gomb 48 px-es, a margóba lóg.
- **Fülsor:** 2 px tintakeretes, fehér, 8 px-es keret; a kiválasztott fül tinta kitöltésű fehér szöveggel, a többi hoverre szürkészöld. Nyilakkal és Home/End-del váltható.
- **Szakasz:** 2 px-es tinta felső vonal, 20 px térköz, 1.25rem-es 800-as cím, jobbra a műveletek.

### Belépőblokk (ChoiceLink)
A gazdi lépéseinek teljes szélességű, teljesen érinthető választása: fehér lap, 2 px tintakeret, 8 px sarok, 800-as cím, halvány részlet, jobbra chevron. `lg` változat legalább 96 px magas (kezdőoldal), `md` legalább 64 px. Hover: hőpapír; lenyomva: szürkészöld; a chevron hoverre 2 px-et lép.

### Táblázat
Rendezhető fejlécű, hajszálvonalas soros táblázat: fejléc 14 px-es 600-as halvány szöveg 2 px-es tintavonal felett, sorok 1 px-es hajszálvonallal, 12 px-es függőleges térközzel. A rendezőgomb 48 px magas.

### Sürgős sáv
A sorszámkiadó alján: sürgős piros mező, fehér 800-as, legalább 20 px-es szöveg figyelmeztető ikonnal. A szöveg nem kicsinyíthető, mert kisebb méretben a piros alapon nem AA.

### Kijelző
Teljes türkiz mező, „Most hívjuk” cím (800, nagybetűs, 0.12em ritkítás), alatta a jegycsonk óriási kóddal és a célállomás, lent 3 px-es szaggatott vonal alatt a korábbi behívások.

## Do's and Don'ts

### Do:
- **Do** a behívókódot mindig a jegycsonkban és a `CallCode` fix celláiban mutasd, Mono 800-zal.
- **Do** a márkatürkiz (#12bac0) mezőn csak tinta (#1e2124) szöveget használj.
- **Do** minden vezérlőt legalább 48 px magasra méretezz, és a fókuszt 3 px-es tintakerettel, 2 px eltolással jelezd.
- **Do** a mélytürkizt szövegként világos alapon #006a6f-fel írd, ne #007e84-gyel.
- **Do** a hangsúlyos tárgyakat 2 px-es tintakerettel emeld ki, a sorokat hajszálvonallal (#c9d3d2) válaszd el.
- **Do** az állapotot magyar felirattal írd ki; a szín csak megerősíti.
- **Do** minden mozgásnak legyen csökkentett mozgású, azonnali változata.

### Don't:
- **Don't** használj árnyékot felületek emelésére; a rendszer lapos.
- **Don't** használd a pirosat (#ea1e30, #c8102e) sürgősségen, hibán és romboló műveleten kívül.
- **Don't** tegyél fehér szöveget a márkatürkiz mezőre.
- **Don't** használd a hajszálvonalat (#c9d3d2) vezérlő keretének; az 1 px-es vezérlőkeret halvány (#5b6466).
- **Don't** építs fehér SaaS-kártyarácsot, oldalsáv-menüt vagy lekerekített pasztell gombokat.
- **Don't** tegyél nagybetűs, ritkított feliratot a csonk mezőnevén és a kijelző címén kívül; cím fölé felülcímet ne.
- **Don't** vezess be harmadik betűtípust vagy sötét módot.
