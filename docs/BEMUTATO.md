# Bemutató: foglaló és várótermi behívó

Ez a leírás a rendelő munkatársainak készült, a kipróbáláshoz. Minden adat kitalált: a gazdik, a kisállatok, az orvosok és a beosztás is. A valódi szolgáltatáslista, nyitvatartás és orvosnevek csak a rendelő jóváhagyása után kerülnek be. A bemutatóból valódi e-mail nem megy ki: minden levél a bemutató saját postafiókjába érkezik, ott el lehet olvasni.

## Belépés

A bemutató címét külön kapják meg, a megnyitásához nem kell jelszó. A postafiók (`/mailpit/`) felhasználónevet és jelszót kér, ezt is külön kapják meg. A böngésző az első megnyitáskor kéri, utána megjegyzi.

A munkatársi oldalakhoz ezen felül saját belépés kell. Ezt is külön kapják meg:
- **Admin:** admin@example.test;
- **dr. Minta Anna:** minta.anna@example.test;
- **dr. Próba Péter:** proba.peter@example.test.

## Telefonon vagy gépen

Tablet nem kell. Minden felület telefonon vagy számítógépen, a böngészőben is megnyitható. Érdemes több ablakban vagy több eszközön dolgozni: például a gépen egy fülön a kijelző, egy másikon az orvos napi nézete, a telefonon pedig a gazdi.

Egy böngészőben egyszerre csak egy munkatárs lehet belépve. Ha egy gépen több szerepet próbálnak (például admin és orvos), a második szerephez nyissanak privát (inkognitó) ablakot vagy egy másik böngészőt.

## A felületek

A cím mindenhol a bemutató címe, utána az alábbi rész.

| Felület | Cím | Ki használja |
| --- | --- | --- |
| Gazdi: időpontfoglalás | `/` | a gazdi, telefonon |
| Gazdi: érkezés a rendelőben (a QR-matrica ide visz) | `/erkezes` | a gazdi, telefonon |
| Munkatársi napi nézet és várólista | `/login`, utána `/nap` | orvos és admin |
| Admin | `/admin/osszesites` | admin |
| Sorszámkiadó (a váróteremben álló tablet) | `/sorszam` | a gazdi, a rendelőben |
| Behívókijelző (a váróterem képernyője) | `/kijelzo` | mindenki, a váróteremben |
| Postafiók: a gazdiknak küldött levelek | `/mailpit/` | a bemutatóhoz |

## A bemutató beosztása

A beosztás kitalált. Hétköznap 16 és 20 óra között mindkét orvosnál lehet online foglalni.

- **Automatikusan visszaigazolt** szolgáltatás (például Oltás, Karomvágás): legalább egy órával későbbre foglalható. A gazdi azonnal levelet kap a behívókóddal.
- **Kézi elfogadású** szolgáltatás (például Betegvizsgálat): a kérelmet legkésőbb az előző munkanapon kell elküldeni. Levél csak az orvos döntése után megy.
- **Az érkezés** a kezdés előtt 10 perctől jelezhető, a gazdi telefonjáról. A munkatárs a vizit napján bármikor érkeztethet.
- **A lemondás:** a levélben kapott „Időpont lemondása” vagy „Kérelem visszavonása” linkkel a gazdi a kezdésig maga mondhat le. Az orvos napi nézetéből a vizit újratöltés nélkül eltűnik.
- **A nyitvatartás** a gazdi kezdőoldalán látszik: a heti rend, alatta a közelgő eltérések (zárás, eltérő nyitvatartás). A bemutatóban a következő hetekben van egy kétnapos zárás.

## A forgatókönyv

### 1. A gazdi foglal

A telefonon nyissák meg a bemutató címét. Válasszanak keresési utat, például a „Munkatárs szerint” lehetőséget. Ezután válasszák ki dr. Minta Annát, majd a Betegvizsgálatot és egy szabad időpontot. Töltsék ki az adatlapot egy kitalált névvel és egy kitalált e-mail-címmel (például `proba@example.test`), majd küldjék el a kérelmet. A gazdi ekkor a „Kérelmét megkaptuk” oldalt látja.

A „Legkorábbi időpont” út a szolgáltatásokat időtartam szerinti sávokban mutatja („5 perces”, „10 perces” … „1 órás”). A sávok a nyilvános szolgáltatások hosszából jönnek, és minden szolgáltatás mellett ott a legkorábbi szabad kezdése (például „Legkorábban: december 17., csütörtök, 16:00”). Ez a tájékoztató időpont legfeljebb egy percig lehet régi. A választás után a munkatársankénti első kezdések már élőben számolódnak.

### 2. Elfogadás

Egy másik ablakban lépjenek be dr. Minta Annaként (`/login`). A napi nézetben lapozzanak a foglalás napjára. A kérelem sorában válasszák az „Elbírálás”, majd az „Elfogadás” lehetőséget.

Gyorsabb út: a felső sáv „… jóváhagyásra vár” feliratára kattintva megnyílik a **Jóváhagyásra vár** lista. Csak a függő kérelmek látszanak benne, a mai naptól napokra bontva, a gazdi adataival. Az „Elfogadás” és az „Elutasítás” helyben működik, az elbírált kérelem eltűnik a listából. Az admin a saját Össznézetéből minden orvos kérelmét látja.

### 3. A levél

Nyissák meg a postafiókot (`/mailpit/`). A gazdi „Visszaigazolt időpont” levelet kapott. Benne van a behívókód és az érkezést jelző link.

### 4. Érkezés a rendelőben (QR)

A váróterem ajtaján lévő QR-matrica a `/erkezes` oldalra visz.
- Akinek **van időpontja**, a „Van időpontom” lehetőséggel a behívókódját és a kisállat nevét adja meg. A levélben kapott linkkel ugyanez egy érintés. Mindkettő a kezdés előtt 10 perctől működik. Ezért erre a lépésre érdemes egy egy órán belüli, automatikusan visszaigazolt foglalást (például Oltás) használni.
- Akinek **nincs időpontja**, a „Nincs időpontom” lehetőséggel a panasza rövid leírása után azonnal kap egy behívókódot a telefonjára. A telefon azt is mutatja, hány gazdi vár előtte.

A sorszámkiadó (`/sorszam`) ugyanezt adja érintésre, a váróteremben.

### 5. Behívás

Az orvos napi nézetében a jobb oldali „Várólista” mutatja a megérkezett gazdikat. Válasszák ki a kódot, majd kattintsanak a „… behívása” gombra.

- Ha egy előjegyzett gazdi a tervezett kezdéshez képest több mint 15 perce vár, a várakozási ideje pirosra vált. Korán érkezőnél a tervezett kezdéstől számít, későn érkezőnél az érkezésétől.
- A munkatárs által rögzített (belső) foglalásnál a kód alatt „Szólítsa név szerint” doboz áll a gazdi és a kisállat nevével. E-mail-cím nélkül a gazdi nem kapott behívókódot, ezért a kijelző kódját nem ismeri. A kijelzőn név soha nem jelenik meg.

Az admin is behívhat a közös várólistáról, akkor is, ha maga nem rendel. Belépés után ő is a napi nézetbe érkezik. Az admin oldalakra a felső sáv „Admin” gombjával jut, onnan a „Napi nézet” fül hozza vissza.

Ha nincs párosított kijelző, vagy a kijelző 2 percnél régebben jelentkezett, a „Várólista” címe alatt sárga figyelmeztetés jelenik meg, például: „Nincs párosított kijelző.” Ilyenkor a gazdit szóban is szólítsák. A behívás ettől még működik.

### 6. Kijelző

A kijelzőn (`/kijelzo`) a behívott kód azonnal, újratöltés nélkül megjelenik, és 10 percig látszik.

### 7. Foglalás a munkatárs naptárában

A napi nézet tetején a „Lista” és a „Naptár” fül között lehet váltani. A választást a böngésző megjegyzi.
- **Naptárban kattintással:** a szabad időre kattintva megnyílik a „Kézi foglalás” ablak, a kattintott kezdéssel. A vizit hossza a választott szolgáltatásé. A lemondott időpont eltűnik a naptárból és a listából is, a helye újra foglalható. A listanézetben a „Lemondottak mutatása” jelölőnégyzettel lehet visszahozni a lemondott, elutasított és lejárt vizitek sorait; alapból nincs bepipálva. A mai nap naptára az elmúlt időt sem mutatja: a rács a mostani félórától indul (10:39-kor 10:30-tól). Korábbról csak a még folyó vizit látszik, például ha a gazdi csúszás miatt még a váróban vagy a rendelőben van. Ha a rendelési idő már véget ért, ezt egy üzenet jelzi. A mai nap naptárában csak a hátralévő és a folyamatban lévő vizit látszik. Folyamatban van az is, amelyiknek a gazdija csúszás miatt még a váróban vagy a rendelőben van. A lezajlottak számát egy sor jelzi, és a listanézet mindet mutatja. A többi nap naptára nem változik.
- **Naptárban húzással:** az egérgombot lenyomva tartva és lefelé húzva hosszabb időpont jelölhető ki, 5 perces lépésekben. Felengedéskor az ablak a kijelölt időtartammal nyílik meg.
- **Kezdés és vég:** a „Kézi foglalás” ablakban (a naptárból és a lista „Foglalás” gombjáról nyitva is) a kezdés és a vég két legördülő listából választható, 5 perces lépésben, csak a szabad időn belül; mellette a szabad idő határa látszik. A vég alapértéke a húzás vége, különben a szolgáltatás hossza. A kezdés áthelyezése megtartja a hosszt. A szolgáltatások mellett itt nincs időtartam, mert a hosszt a két mező adja; az „Időpont keresése” ablakban marad. Belső foglalásnál a „Járt már nálunk?” kérdés nem kötelező; megválaszolatlanul a vizit részleteiben „Nincs megadva” áll.
- **Érintőképernyőn** csak a koppintás működik, a húzás nem. Hosszabb időpontot ott a „Vége” átállításával lehet foglalni.
- Ha a kijelölés foglalt időre, szünetre vagy a rendelési időn kívülre esik, az ablak nem nyílik meg, és egy rövid üzenet mondja meg az okát.
- Az admin a naptárban minden rendelő orvos oszlopát egymás mellett látja.

**Legkorábbi szabad időpont:** az „Időpont keresése” gombbal a nap kiválasztása nélkül is lehet foglalni. Az ablakban válasszanak kategóriát, majd szolgáltatást. Megjelenik az öt legkorábbi szabad kezdés a következő 60 napból. Egyet kiválasztva kitöltődik a nap és az időpont. Az orvos a saját naptárában keres, az admin előbb orvost választ. Ha az orvosnak van alapértelmezett vizittípusa, az ablak azzal nyílik, és a találatok azonnal megjelennek.

### 8. Lemondás a levélből

A postafiókban nyissák meg a gazdi visszaigazoló levelét, és kattintsanak az „Időpont lemondása” linkre. A link megnyitása még nem mond le semmit: a megnyíló oldalon látszik az időpont, és a „Lemondom” gombbal lehet jóváhagyni. Elfogadásra váró kérelemnél a gomb „Visszavonom”. Lemondás után:
- az időpont felszabadul, és újra foglalható;
- a gazdi lemondó levelet kap;
- az orvos napi nézetéből a vizit újratöltés nélkül eltűnik (a „Lemondottak mutatása” jelölőnégyzettel látható).

A kezdés után a link már nem mond le, az oldal ilyenkor a rendelő telefonszámát mutatja.

### 9. Az admin mint orvos

Az Admin › Fiókok oldalon az admin fiókjánál a „Rendel is” jelölő saját naptárat ad az adminnak. Bejelölve az admin orvosként jelenik meg: a gazdi foglalhat hozzá, és a napi nézetben a saját naptárát látja. Kivenni csak akkor lehet, ha nincs jövőbeli, élő foglalása.

Ugyanitt orvosonként **alapértelmezett vizittípus** választható. Kézi foglaláskor ez van kiválasztva, ha az adott időben foglalható; különben a Szolgáltatások oldal sorrendjének első típusa. A foglalóablak a vizittípusokat a Szolgáltatások oldal sorrendjében mutatja.

**Rendelők:** az Admin › Beosztás oldal „Rendelők” szakaszában vehetők fel a rendelők (a bemutatóban „1. rendelő” és „2. rendelő”). Az Admin › Fiókok oldalon orvosonként alapértelmezett rendelő választható. Heti váltáshoz a műszak is kaphat rendelőt: páros és páratlan hétre külön műszak, más rendelővel. Behíváskor a „Célállomás” ezzel van kitöltve: először a mostani műszak rendelője, különben az orvos alapértelmezettje. Ha az orvos aznap máshol rendel, a várólistán a listából átállítja. Az átállított érték a műszak végéig megmarad.

### 10. Nyitvatartás és ünnepnap

Az Admin › Beosztás oldalon az „Új bejegyzés” gombbal, a „Zárás (ünnepnap)” típussal egy vagy több napra az egész rendelő bezárható. Ilyenkor senki nem dolgozik: nincs online időpont, és a sorszámkiadó „Zárva” állapotot mutat. Ha az ünnepnapra már van foglalás, a mentés előtt a rendszer felsorolja, és azokat előbb rendezni kell. A zárás a gazdi kezdőoldalán, a nyitvatartás alatti „Eltérések a következő hetekben” listában jelenik meg.

### A két tablet párosítása

A sorszámkiadó és a kijelző csak párosítás után működik, ugyanúgy, mint élesben.
1. Az admin az Admin › Eszközök oldalon a „Párosítás indítása” gombbal kódot kér. A kód 10 percig érvényes.
2. A tabletként használt böngészőben nyissák meg a `/sorszam` vagy a `/kijelzo` oldalt, és írják be a kódot. Ez legyen egy külön böngésző vagy privát ablak, ne az, amelyben egy munkatárs be van lépve.

Egy profilhoz egyszerre egy eszköz tartozhat. Az új párosítás előtt a régit az Eszközök oldalon vissza kell vonni.

## Éjszakai visszaállítás

A bemutató minden éjjel 3 órakor visszaáll a kiinduló állapotra. Törlődik minden foglalás, behívókód, levél, valamint a beosztás és a szolgáltatáslista módosítása. Visszakerülnek a kitalált foglalások.

Megmaradnak a belépések a jelszavakkal és a párosított tabletek. Így másnap reggel ugyanazzal a belépéssel lehet folytatni, a tableteket nem kell újra párosítani.
