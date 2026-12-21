# Fejlesztői specifikáció

**2.0 · Egy telephely · Magyar nyelv · Europe/Budapest**

A termékszabályok (`KOVETELMENYEK.md`) műszaki melléklete. Az alábbi séma, útvonalak és ellenőrző esetek fejlesztési döntések. A kódrészlet egy migráció részlete, nem futtatható teljes alkalmazás.

## 1. Szerkezet

Egy Laravel-alkalmazás szolgálja ki az Inertia.js és React oldalakat. A PHP-kód és a TypeScript-kliens közös kiadást kap. A kliens nem dönthet a hozzáférésről, a vizit hosszáról vagy a státuszról.

| Könyvtár az app/Domains alatt | Fő műveletek | Kötelező szabály |
|---|---|---|
| Staff | Munkatárs, helyettesítés, szerepkör | Az admin jogosultság nem teszi az illetőt automatikusan foglalható orvossá. |
| Catalog | Kategóriafa, szolgáltatások, jogosult orvosok | Az inaktív szülő alatti elemek a nyilvános keresésből is kiesnek. |
| Schedule | Heti minták, kivételek, szünetek, publikálás | A mentés és a közzététel külön művelet. A teljes változást össze kell vetni a foglalásokkal. |
| Availability | Szabad időpontok és legkorábbi találat | Ugyanaz a számítás kereséskor és az írási tranzakcióban. |
| Appointments | Foglalás, jóváhagyás, átfoglalás, lemondás | A foglalási csatorna szerveroldali adat. A gazdi nem tehet magának belső foglalást. |
| WaitingRoom | Jegykiadás, érkeztetés, behívás és lezárás | Az időpont nélkül kért jegy önálló, nem hoz létre foglalást. |
| Notifications | Visszaigazolás, hibajelzés, újrapróbálás | Az elavult levél küldés előtt kiesik. |
| Operations | Átvitel, naplózás, mentésfigyelés | A naplóban csak az eseményhez szükséges azonosítók szerepelnek. |

A React oldalak a resources/js/pages alatti Gazdi, Naptar, Admin, Sorszam és Kijelzo csoportokba kerülnek. A képernyőszövegek és a dátumok magyarok. Az érinthető elemek tervezett mérete legalább 48 × 48 képpont. A fókuszjelzés, a szöveges állapot és az olvasható kontraszt minden kijelzőn szükséges. A naptár húzás nélkül is kezelhető.

## 2. Adatmodell és kényszerek

Az alábbiak a fő mezők. Minden időpontpárnál a vég nagyobb a kezdetnél. Az időpontok időzónás adatbázismezők, a heti minták budapesti helyi órák. A hét első napja hétfő.

| Tábla | Mezők és kapcsolatok |
|---|---|
| users, staff | A fiók és a foglalható profil külön adat. staff.user_id egyedi, display_name, active, online_visible. Szerepkörök és jogok a Spatie tábláiban. |
| categories, services | categories.parent_id önhivatkozás. Név, sorrend, aktív állapot. services.category_id, duration_min > 0, visibility, approval_mode, description. |
| service_staff | Egyedi service_id + staff_id. Pozitív engedélyező lista, így egy új szolgáltatás alapból senkinél nem foglalható. |
| opening_hours, shift_rules | Nap, helyi kezdés és vég, érvényességi dátumok, heti minta. A műszaknak van staff_id mezője. |
| schedule_exceptions | Dátum vagy időintervallum, munkatárs vagy teljes rendelő, típus, felülírt nyitvatartás vagy műszak, távollét, zárás, szünet. |
| booking_windows, window_services | Közzétett vagy tervezett sáv, staff_id, kezdet, vég, mód, szolgáltatási korlátok. A sablonból generált napi sávok eredete és verziója megmarad. |
| appointments | id, public_id, staff_id, service_id, service_name, duration_min, starts_at, ends_at, status, source, credential_version, revision, created_by. Egyedi, véletlen public_id. |
| booking_details | appointment_id egyedi, owner_name, pet_name, returning, species, email, optional_note. Új állatnál kötelező a faj. A részletek önállóan törölhetők az elfogadott megőrzési rend szerint. |
| tickets | id, appointment_id opcionális, service_date, code, source, status, arrived_at, assigned_staff_id, revision. Egyedi (service_date, code). Alaphelyzetben egy aktív jegy lehet foglalásonként. |
| call_events | ticket_id, sequence, staff_id, destination, called_at, kind. Egy rendelői számlálósor zárolásával kiosztott, növekvő sorszám. A hívások egymás után visszajátszhatók. |
| devices | Jóváhagyott eszköz, profil, lejárat, visszavonás, utolsó kapcsolat. A kódkiadó és a kijelző két elkülönített jogosultság. |
| outbox, audit_events | Foglalás vagy jegy azonosítója, eseménytípus, verzió, idő, kézbesítési állapot, próbálkozások. A naplóban művelet és kezdeményező, érzékeny szöveg nélkül. |
| request_keys, import_map | Kérésenként egyedi kulcs a szereplőhöz és a művelethez kötve, törzslenyomat és mentett eredmény. Importnál egyedi forrás és külső azonosító. |

### Időbeli átfedés kizárása

PostgreSQL-migrációs részlet. A staff_id, starts_at, ends_at és status kötelező. Az állapotokat adatbázis-ellenőrzés is korlátozza az engedélyezett értékekre. A btree_gist kiterjesztést a telepítéskor egyszer kell biztosítani.

~~~sql
CREATE EXTENSION IF NOT EXISTS btree_gist;

ALTER TABLE appointments
  ADD CONSTRAINT positive_duration CHECK (ends_at > starts_at),
  ADD CONSTRAINT no_staff_overlap
  EXCLUDE USING gist (
    staff_id WITH =,
    tstzrange(starts_at, ends_at, '[)') WITH &&
  ) WHERE (status IN ('pending', 'confirmed', 'completed'));

CREATE UNIQUE INDEX one_live_ticket_per_booking
  ON tickets (appointment_id)
  WHERE appointment_id IS NOT NULL
    AND status IN ('reserved', 'waiting', 'called', 'serving');
~~~

A foglalás a behívás és ellátás alatt is confirmed marad. A naptár ezt a jegy állapotával egészíti ki. A completed megtartja az eredeti időt a történeti naptárban. A szünet és a műszak másik táblában van, ezért az adatbázis-korlát mellé közös zárolás is kell.

## 3. Időpontképzés és mentés

1. A kérésből válaszd ki az aktív szolgáltatást és az engedélyezett munkatársakat. A szolgáltatás nélkül indított orvoskeresés csak katalógust adhat vissza.
2. Válaszd ki a helyi naphoz tartozó heti mintát. Az induló javaslat az ISO-hétszám párossága. Az 53. és az 1. hét egymás után páratlan lehet. Ha a rendelő megszakítás nélkül vált, állíts be ismert hétfőtől számított kéthetes ciklust.
3. Alkalmazd a dátumos helyettesítést, majd a nyitvatartás és a műszak metszetét. Vond ki a zárásokat, a távolléteket és a szüneteket.
4. Nyilvános kérésnél csak az admin által közzétett általános sáv marad. A rendelőben személyzet által rögzített vizit az általános műszakba, speciális vizit kizárólag a megfelelő védett sávba kerülhet. A védett sávot mindig vágd ki az általánosból.
5. Vond ki az időt foglaló viziteket. Ne egyesíts eltérő szabályú szomszédos sávokat. A helyi nap kezdetéhez igazított tízperces rácson kínálj indulást, ha a teljes vizit elfér. A rács és a vizithossz független.
6. Érvényesítsd a foglalási horizontot és az előzetes határt. A táblázatban megjelenő nyitvatartás ettől független. A legkorábbi keresés kezdés, majd stabil munkatársi azonosító szerint rendez. Holtversenynél a gazdi választ.
7. Mentéskor DB-tranzakcióban rögzítsd a beküldési kulcsot, majd közös sorrendben zárold a rendelő szabályait olvasásra és az érintett munkatársi sorokat írásra. A globális szabályok szerkesztése kizárólagos rendelői zárral történik. A sávok módosítása ugyanazt a munkatársi zárat használja.
8. A zár után ellenőrizd újra az időpontot és a szolgáltatás verzióját. Átfoglaláskor csak a saját régi foglalást hagyd ki a keresésből. Hiba esetén maradjon meg az eredeti vizit. Siker esetén a foglalás, a napló és az esemény egy tranzakció.
9. Azonos beküldési kulcs és azonos törzs esetén az első eredményt add vissza. Eltérő törzsnél vagy foglalási ütközésnél mutass friss választási lehetőséget. A háttérfeladatok csak sikeres véglegesítés után induljanak.

## 4. Állapotváltások és levelek

| Kiindulás | Művelet | Eredmény |
|---|---|---|
| Új kérelem | Kézi döntés kell | pending, azonnali helyfoglalás. „Kérelmét megkaptuk. Az időpont még jóváhagyásra vár.” |
| Új foglalás vagy pending | Automatikus elfogadás vagy jogosult munkatárs elfogadja | confirmed, reserved jegy, egy visszaigazoló levél az azonosítóval és az érkezési hivatkozással. |
| pending | Elutasítás vagy a kezdési határ elérése döntés nélkül | rejected vagy expired, hely felszabadítása, tájékoztatás. A határ előtti figyelmeztetés az adminnak is jár. |
| pending vagy confirmed | Admin vagy saját munkatárs átfoglal | Új vizitidő és verzió, régi jegy érvénytelen, új szabály szerinti jóváhagyás. Már megérkezett gazdinál először a személyzet rendezi az aktív jegyet. |
| pending vagy confirmed | Lemondás | cancelled, link és jegy visszavonása, értesítés. Folyamatban lévő ellátásnál nincs lemondás. |
| confirmed + reserved | Érkezési POST vagy kézi érkeztetés | waiting, rögzített érkezési idő. Ismétléskor ugyanazt az időt és jegyet mutatjuk. |
| Nincs foglalás | Helyi sorszámkérés | waiting állapotú jegy foglalási rekord nélkül. A várakozás kezdete a kiadás pillanata. |
| waiting | Behívás | called, a behívó munkatárs és a célállomás mentése. A feltételes írás ellenőrzi a korábbi állapotot és a verziót. |
| called | Ismétlés, visszahívás később vagy ellátás kezdete | Új behívási esemény, visszaállítás waiting állapotba, vagy serving. Visszaállításkor megmarad az eredeti érkezési idő. |
| serving | Ellátás vége | done jegy és a kapcsolódó foglalás completed állapotban. |
| confirmed + reserved | Nem jelent meg | A személyzet a tervezett idő végén no_show állapotot állít be és visszavonja a jegyet. |
| waiting vagy called | Távozott, téves jegy | void jegy indoklással. Kapcsolt foglalásnál a személyzet rendezi a foglalás sorsát is. |

A levelek küldési kulcsa a foglalás, az esemény és a verzió együttese. A visszaigazolásban szerepel a rendelő neve, címe, időpontja, a vizit hossza, az orvos, a kód, a „Megérkeztem” gomb és a módosításhoz szükséges elérhetőség. A panasz szövege nem kerül a levélbe. SMTP-hibánál újrapróbálás és hibajelzés szükséges. Bizonytalan szolgáltatói válasz mellett a kézbesítés pontosan egyszeri megtörténte nem garantálható.

## 5. Útvonalak és hozzáférés

A táblázat tervezett Laravel-útvonalakat mutat. A nyilvános és a belső webcím listája külön kezelendő. A gazdioldal Inertia-válaszokat, a frissülő adatok szűkített JSON-válaszokat is kaphatnak.

| Hozzáférés | Művelet | Szerveroldali feltétel |
|---|---|---|
| Nyilvános | GET /foglalas, GET /szabad-idopontok | Csak közzétett naptár. Nincs foglalási, belső sáv- vagy távollétlista. |
| Nyilvános | POST /foglalasok | Szerveroldali számítás, CSRF, kéréskorlát, beküldési kulcs, magyar hibaüzenetek. |
| Érkezési link | GET /erkezes/{public_id} | Lejárat, aláírás és credential_version ellenőrzése. Állapotváltozás nélkül jelenít meg megerősítést. Az oldal nem tölt be külső követőkódot. |
| Érkezési link | POST /erkezes/{public_id} | Ugyanazon aláírt URL, CSRF, helyi időablak, státusz és verzió újbóli ellenőrzése. A rövid behívókód nem elég. |
| Személyzet | GET /nap, POST /nap/foglalasok | Saját munkatárs szerinti szűrés, adminnak teljes áttekintés. |
| Személyzet | POST /vizitek/{id}/{muvelet} | Zárt műveletlista és jogosultsági szabály minden állapotváltás előtt. |
| Személyzet | GET /varolista, POST /jegyek/{id}/behivas | Közös kódlista, saját foglalás részletei. Feltételes frissítés az előző verzió alapján. |
| Admin | /admin/munkatarsak, /admin/szolgaltatasok, /admin/muszakok, /admin/eszkozok | Létrehozás, módosítás, inaktiválás. A közzététel előtti ellenőrzés visszaadja az ütközéseket. |
| Sorszámkiadó | POST /sorszam | Jóváhagyott eszköz, aktív kiadás, szerveroldali korlát, ismételhető műveleti kulcs. Csak az új kód és megjelenítési ideje tér vissza. |
| Kijelző | GET /kijelzo/allapot | Eszközjog, kizárólag sorrend, kód, célállomás és megjelenítési lejárat. Nincs személyes adat vagy keresési lehetőség. |

### Élő frissítés

- A Reverb és az Echo helyi privát csatornákat használ. A személyzeti naptár, a közös sor és a kijelző elkülönül. A jelzés csak verziószámot hordoz. A kliens újraolvassa az engedélyezett nézetét.
- A kijelző először kizárja a lejárt, visszavont és sorba visszatett hívásokat. Jegyenként csak a legutóbbi hívást veszi, majd csökkenő eseménysorszám szerint az első négyet mutatja. Az első a kiemelt kód. A kijelző órája a következő lejáratkor újrarajzol.
- Átmeneti eseménycsatorna-hibánál öt másodpercenkénti lekérés javasolt. Ha a szerver sem válaszol, a tablet elrejti a kódokat. Kapcsolódás után a teljes nézetet visszatölti.
- A jegykiadás kulcsa ugyanaz marad az eredmény nyugtázásáig. A közös tablet törli az előző megjelenítést. Offline állapotban nem oszt helyben generált kódot.
- A nap végi nyitott sorokat a személyzet ellenőrzi. Az új rendelési nap külön kódkészletet kap. Az előző nap nyitva maradt tételeiről adminjelzés készül.

## 6. Fejlesztési feladatok és elkészülési feltételek

| Sorrend | Eredmény | Ellenőrzés |
|---|---|---|
| 01 | Helyi projekt, magyar feliratok, jogosultságok | A munkatárs másik naptárához közvetlen hivatkozással sem fér hozzá. A két tabletprofil nem cserélhető fel. |
| 02 | Katalógus és munkaidő | Páros és páratlan hét, 53. hét, zárás, helyettesítés és új szünet tesztje. A közzététel nem írhat felül foglalást. |
| 03 | Időpontmotor | Az `ATVETEL.md` 03-as szakaszának mintanapjára 8 rövid, 6 húszperces és 4 harmincperces kezdés. A 60 perces műtéti sávban pontosan egy belső kezdés van. |
| 04 | Mentés | Két külön PostgreSQL-kapcsolat két átfedő foglalással, valamint foglalás és szünet egy időben. Csak az egyik egymásnak ellentmondó változás maradhat meg. |
| 05 | Gazdi és levél | Három belépési út. A visszatérő gazdinál nincs kötelező faj. A levélnézegető automatikus GET kérése nem jelez érkezést. A régi verziójú link nem használható. |
| 06 | Váróterem | Párhuzamos érkezés, dupla koppintás, két külön behívás és ugyanazon jegy versengő behívása. Frissítés után is helyes sorrend és legfeljebb négy különböző kód. |
| 07 | Helyszíni próba | Internet nélkül, Reverb nélkül, illetve szerverkieséskor külön-külön ellenőrzött működés. Tesztmentésből visszaállítás, régi naptár egyeztetése, jóváhagyott átállás. |

A Pest tesztek valódi PostgreSQL-példányt használjanak az időintervallumokhoz. A Playwright tesztek egymástól elkülönített böngészőmunkamenetekből ellenőrizzék a gazdi, a munkatárs, az admin és a két tablet hozzáféréseit.

## Hivatkozások

[Laravel és React](https://laravel.com/docs/starter-kits) · [Laravel jogosultságok](https://laravel.com/docs/authorization) · [Aláírt URL-ek](https://laravel.com/docs/urls) · [Queue](https://laravel.com/docs/queues) · [Reverb](https://laravel.com/docs/reverb) · [PostgreSQL tartományok](https://www.postgresql.org/docs/current/rangetypes.html) · [OWASP hozzáférés-ellenőrzés](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)

