# Átvételi forgatókönyvek és megvalósítási sorrend

Minden szakaszban írj és futtass automatizált teszteket. A felsorolt példák az elvárt eredményt adják meg. A tesztóra a Europe/Budapest időzónát használja. Az összes név kitalált, az e-mailek helyi Mailpit postafiókba mennek. Külső szolgáltatót ne hívj.

## 01 · Alapok és azonosítás

- [ ] Tiszta példányban a README alapján indítható a rendszer. Az újraindítás nem törli a naptárat. Dokumentált az első admin létrehozása, nincs beégetett hitelesítő adat.
- [ ] A gazdi regisztráció nélkül eléri a kezdőoldalt. A munkatárs csak a saját részleteit látja. Másik orvos rekordját közvetlen kéréssel sem olvashatja vagy módosíthatja. Az admin mindkettőt kezeli.
- [ ] A két eszköz párosítása külön történik. Lejárt vagy már felhasznált párosítókódot utasíts el. Visszavonás után az eszköz a korábbi munkamenettel sem kap új adatot.

## 02 · Katalógus és beosztás

- [ ] Hozz létre egy menüágat három szinttel. A végpont foglalható. Körkörös szülőválasztás hibás. A letiltott ág nem jelenik meg és közvetlen kéréssel sem foglalható.
- [ ] Két munkatárs közül csak az egyik végezheti az adott vizitet. Az előbb kezdő, de alkalmatlan munkatárs nem nyeri meg a legkorábbi keresést.
- [ ] A tesztminta szerinti hétköznapon 10 órakor a rendelő nyitva, az orvos dolgozik, a publikált sáv csak 16 órától él. A 10 órás kezdés a gazdinak nem jelenik meg. A hétvégi nyitvatartás sem jelent automatikus publikálást.
- [ ] 2026. december 28. ISO 53. hét, 2027. január 4. ISO 1. hét. ISO-módban mindkettő páratlan. Egyedi műszak esetén az adott dátum szabálya győz. Szünet és zárás minden esetben kiesik.
- [ ] Meglévő vizitre felvitt szünetnél jelenjen meg az ütközés. A foglalás és a beosztás maradjon változatlan.

## 03 · Időpontmotor

Rögzített tesztóra 2027. január 11., hétfő 10:00. A vizsgált nap január 13., szerda. Egy alkalmas munkatárs dolgozik. Az online keresés kizárólag a 16:00–19:00 sávban vizsgálható. A szünet 16:40–17:00. A csak műtétekre szolgáló belső sáv 17:00–18:00. A függő kérelem 18:00–18:20 között foglalja a helyet. A következő halmazokkal pontos egyezést várunk.

| Csatorna | Vizit | Kezdések |
|---|---|---|
| Gazdi | 10 perc | 16:00, 16:10, 16:20, 16:30, 18:20, 18:30, 18:40, 18:50 |
| Gazdi | 20 perc | 16:00, 16:10, 16:20, 18:20, 18:30, 18:40 |
| Gazdi | 30 perc | 16:00, 16:10, 18:20, 18:30 |
| Gazdi | 60 perces belső műtét | Nincs találat |
| Jogosult munkatárs | 60 perces műtét a speciális sávban | 17:00 |

- [ ] A 16:10-es 30 perces vizit megengedett, a 16:20-as nem. Közvetlen beküldésnél ugyanaz a szabály.
- [ ] A 18:00-s függő kérelem elutasításakor a naptár azonnal újraszámol. A korábbi kérelem elfogadása elutasítás után nem lehetséges.
- [ ] Másik alkalmas munkatárs 15:50-es közzétett sávja esetén a globális első találat 15:50. Holtversenynél mindkét lehetőség választható.
- [ ] Ugyanarra a munkatársra 16:00–16:30 és 16:20–16:40 két külön kapcsolatról egyszerre érkezik. Pontosan egy sikeres mentés legyen. Ugyanezt vizsgáld foglalás és szünet, illetve két külön orvos esetén. Külön orvosoknál mindkét foglalás sikerülhet.
- [ ] Sikertelen átfoglaláskor a régi idő, jegy és hivatkozás megmarad. Sikeres átfoglaláskor a régi hivatkozás nem érvényes.

## 04 · Gazdi, személyzet, levelek

- [ ] Playwrighttal próbáld végig mindhárom keresési utat. Új állatnál nem hagyható ki a faj. Visszatérőnél nincs ilyen követelmény. A lap újratöltése és a böngésző vissza gombja nem eredményezhet újabb foglalást.
- [ ] Automatikus módban egy visszaigazolás megy. Kézi módban először csak átvételi értesítés, elfogadás után egy végleges levél. A kód és a link csak a végleges levélben szerepel. Elutasítás után nincs aktív kód.
- [ ] Véglegesítés előtt megszakadó tranzakcióból egyetlen levél sem megy ki. A queue leállítása közben elfogadott, majd visszavont vizitről a helyreállás után ne induljon elavult visszaigazolás.
- [ ] A 16:00–16:30-as vizit linkje 15:29-kor még nem érkeztet. A 15:30-as GET sem módosít adatot. A POST után egy érkezés van, két POST után is egy. Külön próbában első jelzés 16:31-kor sikertelen.
- [ ] A napi munkatársi felület tartalmazza a kérelmek elbírálását, érkezést, behívást, ismétlést, ellátás kezdetét és lezárását. Adminból a másik orvos távollétében is elbírálható a kérelem.

## 05 · Váróterem négy független böngészőben

- [ ] Gazdi, személyzet, sorszámkiadó és kijelző elkülönített munkamenetben fusson. A belépés nélküli gazdi az érkezési gombbal bekerül a személyzet listájába. Behívás előtt a kód nem szerepel a kijelzőn.
- [ ] Az időpont nélkül érkező dupla koppintása egy jegyet hoz létre, a foglalások száma változatlan. Az eltűnő eredményképernyő a következő gazdinak nem mutatja az előző kódot.
- [ ] Két dolgozó ugyanazt a kódot hívja. Egy jogosult lesz a hívás gazdája. Két különböző jegyre indított hívásnál mindkét kód megmarad, egységes szerveroldali sorrendben.
- [ ] Egymás után A, B, C, D, E tesztjegyeket hívnak. Az aktuális E, az előzmény D, C, B. C ismétlése után az aktuális C, az előzmény E, D, B. A tízperces határ leteltével a kódok új hívás nélkül is eltűnnek.
- [ ] A várótermi válaszokban és eseményekben nincs gazdinév, e-mail, állatnév vagy panasz. A sorszámkiadó nem tud jegylistát olvasni, a kijelző nem adhat ki jegyet. Visszavont eszköz újracsatlakozása elutasítandó.

## 06 · Telepítés és próbaüzem

- [ ] Futtasd a PHP-teszteket, TypeScript-ellenőrzést, produkciós frontend-összeállítást és Playwright-teszteket. Ellenőrizd a gazdi nézetét 390 × 844, a személyzeti és várótermi felületeket 768 × 1024 és 1024 × 768 képponton is.
- [ ] Internet nélkül a helyi naptár és a váróterem működik. Leállított Reverb mellett frissül a kijelző. Elérhetetlen szervernél eltűnnek az elavult adatok. Újracsatlakozáskor a tényleges állapot tér vissza. A hibákat kizárólag az elkülönített tesztkörnyezetben szimuláld.
- [ ] Tesztadatok mentése és visszaállítása külön adatbázisba. Ellenőrizd a darabszámokat és az átfedésvédelmet. Mérd és dokumentáld az eredményt. A 15 perces adatvesztési és kétórás helyreállítási cél csak igazolt próba után tekinthető teljesítettnek.
- [ ] Az átállási leírásban szerepeljen a régi naptár kézi egyeztetése, az importáláskor letiltott levelezés, a régi foglalási csatorna lezárása, az eltérések rendezése, az új rendszer megnyitása és a visszaállási forgatókönyv. Az éles átállást ne hajtsd végre.

## A befejezés feltétele

Az összes funkcióhoz legyen képesség szerinti hozzáférés-ellenőrzés és bizonyítható felhasználói út. Minden teszthez legyen rögzítve a végrehajtott ellenőrzés vagy a konkrét akadály. Külső függőséget igénylő helyszíni próba maradhat nyitott, de nem jelölhető sikeresnek.

