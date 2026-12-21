# Kötelező termékszabályok

## 1. Rendelői háttér és hatókör

A rendszer egyetlen állatorvosi rendelőt szolgál ki. A rendelő nyilvános adatai (név, cím, telefonszám) beállíthatók; a példákban a kitalált Minta Állatorvosi Rendelő szerepel (1234 Budapest, Minta utca 1., +36 1 234 5678). Ha a rendelőnek korábban másik foglalóoldala volt, az nem adatforrás: időpontot, tartalmat és képet nem veszünk át róla. A felület önálló és magyar.

Egy telephely, budapesti idő, egy vizithez egy állat és egy munkatárs. Teremszámként szöveges célállomás adható meg. Nincs teremfoglalás, számlázás, fizetés, SMS, natív alkalmazás, betegnyilvántartó, diagnosztika vagy több rendelőt kezelő üzem. A gazdi nem azonosítható pusztán név alapján. A visszatérőket a dolgozó azonosítja.

## 2. Öt felület, három emberi szerepkör

| Felület | Szükséges képernyők és jogok |
|---|---|
| Gazdi | Magyar mobilos foglalás, időpontok, adatlap, összesítés, eredmény és e-mailes érkezés. Regisztráció nélkül, otthonról és helyben. |
| Munkatárs | Bejelentkezés után a saját napi vizitek és szünetek, dátumváltás, részletek, kérelmek elbírálása, saját naptárba kézi foglalás, módosítás, lemondás, érkeztetés, közös várólista, behívás és lezárás. Más orvos foglalási adatai nem olvashatók. |
| Admin | Az összes munkatársi művelet bármely naptárban. Napi és heti össznézet orvos- és állapotszűrőkkel, fiókok, szolgáltatások, beosztás, szünetek, szabadságok, eszközök, levélhibák és napló kezelése. |
| Sorszámkiadó | A bejáratnál külön érintőképernyős tablet. Csak helyi, új jegy kiadására jogosított eszköz. Nem általános ügyfélkereső. |
| Behívókijelző | Másik, csak olvasó tablet. Nagy aktuális kód, opcionális célállomás, legfeljebb három korábbi különböző behívás. Nincs név, állatnév, panasz, pontos foglalási idő vagy kezelőgomb. |

A két eszköz külön párosítható, visszavonható és az újraindítás után is a saját nézetében indul. Az admin egyszer használható, rövid ideig érvényes párosítást kezdeményez. A személyzeti bejelentkezés nem maradhat a közös tableteken. A szerver a szerepkört és az adott rekordot minden műveletnél ellenőrzi. Az internetes bejáraton a munkatársi, admin-, párosítási, sorszámkiadó és kijelzőútvonalak nem érhetők el.

## 3. Beosztás és szolgáltatásmenü

- Az admin kategóriát, almenüt és foglalható szolgáltatást hozhat létre, átnevezhet, sorba rendezhet és archiválhat. A kategóriának nem lehet önmaga vagy saját leszármazottja a szülője. Régi foglalásokhoz maradjon meg az akkori név és hossz.
- Induló nyilvános minták: „Rövid beavatkozások” 10 perc, „Betegvizsgálat” 20 perc, „Hosszabb beavatkozások” 30 perc. A rövid vizithez megadható oltás vagy karomvágás. A demóban külön teszteset a 30 perces kontroll és a kizárólag belső 60 perces műtét.
- Minden szolgáltatásnak legyen pozitív perces hossza, láthatósága, kézi vagy automatikus jóváhagyási módja és jogosult munkatársi listája. Ezeket a szerver olvassa. A nyilvánosan megjelenített szolgáltatás nem tesz nyilvánossá egy speciális sávot.
- A nyitvatartás mintája hétfőtől péntekig 10–20, szombaton 10–12, vasárnap 18–20 óra. Az admin ettől eltérhet. Páros és páratlan heti műszakot és dátum szerinti kivételt is tudjon megadni. Alapértelmezésben ISO-hét, demóban hétköznap 16–20 óra az admin által publikált minta. A valódi orvosi beosztás alapból üres. Az admin publikálja a konkrét orvosi sávokat.
- Kezeld külön a nyitvatartást, a munkatárs műszakját, az általános online sávot, a belső speciális sávot és a szünetet. Az admin egyszeri és ismétlődő blokkokat is felvehet. A szabadság, zárás és szünet elsőbbséget élvez. Speciális sáv csak személyzetnek nyitott és csak az oda rendelt kategória vagy típus foglalható. A kategória a leszármazott szolgáltatásokra is vonatkozik. A kétértelmű átfedő speciális sávokat utasítsd el.
- A műszak vagy szolgáltatás változása nem törölhet észrevétlenül már elfogadott vagy függő vizitet. Az ütköző tételek listája legyen látható, a módosítás csak rendezés után engedélyezett.

## 4. Foglalás a gazdi szemszögéből

1. A kezdőoldalon három gomb legyen. „Vizit típusa szerint” esetén kategória és szolgáltatás után választható konkrét munkatárs vagy bárki. „Munkatárs szerint” esetén csak a kiválasztott személy által végezhető nyilvános típusok jelennek meg. „Legkorábbi időpont” esetén előbb a típust kell kiválasztani, majd az összes alkalmas munkatárs első lehetséges kezdését kell összevetni. Holtversenynél a gazdi dönt.
2. A kiválasztott napra mutasd a kezdést, befejezést, a munkatársat és a vizit hosszát. Ha nincs hely, kínáld fel a következő szabad napot. Soha ne jeleníts meg üres műtéti sávot általános időpontként. A teljes időtartamnak bele kell férnie egy megfelelő sávba.
3. „Járt már nálunk?” Igen esetén a gazdi neve, kisállat neve és e-mail-cím kötelező. Nem esetén az állatfaj is kötelező. Kezdő lista kutya, macska, nyúl, kisrágcsáló, egyéb. Rövid panasz opcionális. Korábbi adatokra nem lehet rákeresni.
4. Összesítés és egyértelmű gomb. „Kérelem elküldése” kézi döntéshez vagy „Időpont foglalása” automatikushoz. A kiválasztás nem foglal helyet, a sikeres beküldés már igen. Időközben elveszett időpontnál a mezők maradjanak meg, az időpontlista frissüljön. A gomb ismételt megnyomása nem eredményezhet új foglalást.
5. A személyzet telefonon és helyben is rögzíthet foglalást a saját jogosultságai szerint. A személyzet által rögzített, már egyeztetett belső vizit visszaigazolt. A gazdi módosítást és lemondást a rendelőn keresztül kérhet. A visszaigazolásban legyen telefonszám. Nincs önkiszolgáló lemondási felület az első kiadásban.

## 5. Érkezés, várólista és behívás

- A kézi kérelemről külön átvételi e-mail megy. Ez még nem tartalmaz használható érkezési hivatkozást. Végleges jóváhagyáskor egyszer készül behívókód és visszavonható „Megérkeztem” hivatkozás. Az automatikus foglalás csak végleges levelet indít.
- A hivatkozás megnyitása nem módosít adatot. A megnyíló oldalon a gazdi a „Megérkeztem” gombbal jóváhagyja a jelzést. Ez önbejelentés, nincs GPS. Lejárat, lemondás vagy átfoglalás után a régi link hatástalan. Telefon vagy internet nélkül a munkatárs segít.
- Az időpont nélkül érkező a külön tableten megnyomja a „Nincs időpontom, kódot kérek” gombot. Azonnal létrejön egy várakozó jegy név és e-mail nélkül. A gazdi feljegyezheti vagy lefényképezheti a kódot. A „Feljegyeztem” gomb vagy 30 másodperc törli a képernyőt. Nem kell nyomtató. Az előjegyzett gazdit a tablet az e-mailhez vagy a személyzethez irányítja.
- A sorszámkiadó két képernyőjén egyaránt álljon „Sürgős esetben azonnal szóljon a személyzetnek!” A személyzet szüneteltetheti a kódkiadást. Záráskor ne adhasson ki a tablet új jegyet.
- A közös várólistán látható a kód, az érkezési mód, a várakozási idő és előjegyzésnél a tervezett kezdés. Az előjegyzett jegy csak érkezés után kerül a listára. Másik orvos személyes adatait a lista nem fedi fel. A személyzet dönt a sorrendről, nincs automatikus hívás. A helyszíni jegy nem módosítja a foglalható naptárat.
- Négy véletlen, jól megkülönböztethető karakter, egyedi a teljes helyi rendelési napon mindkét csatornán. Újrahíváskor ugyanaz a kód kerül előre. Két orvos ugyanazt a várakozót nem veheti át egyszerre. A hívások sorrendjét a szerver osztja ki.
- A kijelzőn egy aktuális és legfeljebb három korábbi különböző kód legyen. Minden hívás tíz perc után eltűnik. Ha nincs érvényes hívás, „Kérjük, figyelje a kijelzőt!” jelenik meg. Kapcsolathibánál a kódokat el kell rejteni.

## 6. Módosítható próbaértékek

Ezek javaslatok. A rendelő állíthassa őket, és a rendszer ne tekintse őket meglévő rendelői szabályzatnak.

| Beállítás | Induló érték |
|---|---|
| Rács és keresési horizont | 10 perc, 30 helyi naptári nap |
| Legkésőbbi automatikus foglalás | A kezdés előtt 60 perccel |
| Legkésőbbi kézi kérelem | A megelőző előjegyzési munkanapon, a vizit kezdési órájáig. A minta hétfőtől péntekig tart, egyedi zárás kimarad. |
| Függő kérelem | Két nyitvatartási óra után adminjelzés. Döntés hiányában a vizit kezdetekor lejár, értesítéssel. |
| Érkezés | A kezdés előtt 30 perctől a vizit tervezett végéig. Ezen kívül a személyzet segít. |
| Kijelző és sorszámkiadó | Három előzmény, tízperces megjelenítés, 30 másodperces visszaállás. |

A rendszer helyi szerver és helyi hálózat mellett internet nélkül is szolgálja ki a személyzetet és a két tabletet. Az e-mail várakozik, a külső foglalás és a kívülről megnyitott link átmenetileg nem működik. Szerverleálláskor nincs helyi, böngészőben tárolt párhuzamos naptár.

