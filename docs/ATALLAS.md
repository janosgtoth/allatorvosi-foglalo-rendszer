# Átállás a régi foglalóról az új rendszerre

Ez a leírás a rendelő személyzetének és az üzemeltetőnek szól. Lépésről lépésre megmutatja, hogyan kerül át a foglalás a régi online foglalóból az új rendszerbe, és hogyan lehet visszalépni, ha az új rendszer az első napokban nem működik.

**Az éles átállás még nem történt meg.** Ez a dokumentum terv. A fejlesztés során a régi foglalóhoz senki nem nyúlt: adatot nem olvastunk róla, és próbafoglalást sem indítottunk rajta. A régi foglaló kezelése a rendelő feladata, a rendszer nem kapcsolódik hozzá.

A parancsokat a projektmappában, a szerveren kell kiadni (lásd `README.md`). A menüpontok az új rendszer belső bejáratán érhetők el, például `Admin › Össznézet`.

## Fogalmak és szerepek

- **T0:** az az időpont, amikortól a régi foglaló már nem fogad új online foglalást. A T0 napját a rendelővezető választja ki. Javasolt egy zárás utáni időpont, amelyet csendesebb nap követ, például szombat 12:00 után.
- **Fagyasztás:** a T0 és az új rendszer megnyitása közötti idő. Ekkor egyik rendszerben sincs online foglalás.
- **Megnyitás:** az új rendszer nyilvános bejáratának megnyitása, javasoltan a T0 utáni első nyitáskor (T+1).

| Szerep | Ki lehet | Feladata |
|---|---|---|
| Rendelővezető | a rendelő vezetője | kijelöli a T0-t, és dönt a megnyitásról és a visszalépésről |
| Admin | az új rendszer admin fiókja | beosztás, katalógus, fiókok, eszközök, felvitel, ellenőrzőlista |
| Munkatárs | orvos vagy admin | papíros foglalások a fagyasztás alatt, a felvitel egy része |
| Üzemeltető | aki a szervert kezeli | queue, mentés, nyilvános elérés, parancsok |

Egy ember több szerepet is betölthet. A felelősök nevét az indulás előtt írják be a „mehet” lista mellé.

## 1. Előfeltételek („mehet” lista)

A lista minden sora teljesüljön, mielőtt a régi foglalót lezárják (T0). Ha egy sor nem teljesül, a T0-t el kell halasztani.

| # | Tétel | Ki | Ellenőrzés | Ha nem teljesül |
|---|---|---|---|---|
| 1 | Az új rendszer a helyi szerveren fut (`README.md`, „Első indítás nulláról”). Újraindítás után is elindul. | Üzemeltető | `docker compose ps`: minden szolgáltatás fut. A belső bejárat a rendelő gépéről megnyílik. | Telepítés a `README.md` szerint. A T0-t el kell halasztani. |
| 2 | Mentés fut, és volt sikeres próba-visszaállítás. | Üzemeltető | `docs/UZEMELTETES.md`, „Mentés és visszaállítás” szakasz. | Mentés nélkül nincs átállás. |
| 3 | Van admin fiók (`php artisan foglalo:admin`) és minden munkatársi fiók (`Admin › Fiókok`). A munkatársak beállították a jelszavukat, és be tudnak lépni. | Admin | Minden munkatárs egyszer belép a rendelő gépén, és megnyitja a saját napi nézetét (`/nap`). | Új meghívó az `Admin › Fiókok` oldalon. A meghívó a `queue`-n megy, ezért ennek futnia kell. |
| 4 | A valódi katalógus fel van véve (`Admin › Szolgáltatások`), és minden vizittípusnál meg van adva a jogosult munkatárs. | Admin | A napi nézet „Kézi foglalás” ablakában minden szükséges vizittípus választható. | Pótolni kell. Jogosult munkatárs nélkül a vizittípus nem foglalható. |
| 5 | A valódi beosztás fel van véve (`Admin › Beosztás`): nyitvatartás, heti műszakok, hétváltás, szabadságok, zárások, online és belső sávok. A **közzététel még nem történt meg**. | Admin | A „Heti minta” és a bejegyzések egyeznek a rendelő tényleges beosztásával. A sávok tervezetként látszanak. | Pótolni kell. Lásd még: 4. szakasz, „Belső sávos vizitek”. |
| 6 | A két tablet párosítva van (`Admin › Eszközök`, „Párosítás indítása”). | Admin | A sorszámkiadó és a kijelző újraindítás után is a saját nézetében indul (`README.md`, „Tabletek párosítása”). | Új párosítás. A LAN-kiajánlás leírása: `README.md`, „A gép kiajánlása a rendelő hálózatára”. |
| 7 | A QR-ajtómatrica a végleges nyilvános címmel készült. | Admin, Üzemeltető | Az `Admin › Eszközök` › „Ajtómatrica nyomtatása” oldalon a kiírt cél a végleges nyilvános cím `/erkezes` végződéssel. A cím az `.env` `APP_URL` értékéből jön. | Előbb az `APP_URL`-t kell javítani (lásd „Nyitott tételek”), utána újra kell nyomtatni. |
| 8 | A feladó címe és a valódi SMTP be van állítva. Addig valódi levél nem megy ki, minden levél a Mailpitbe kerül. | Üzemeltető | Egy kitalált `@example.test` címre küldött próbalevél útja (élesítés előtti tétel). | Nyitott tétel. Megnyitás előtt kötelező. |
| 9 | A nyilvános elérés be van állítva (domain, HTTPS, a nyilvános bejárat), de még zárva van. | Üzemeltető | Lásd 2. szakasz. | Nyitott tétel. Megnyitás előtt kötelező. |
| 10 | Az éles gép `.env`-je nem a fejlesztői: `APP_ENV=production`, `APP_DEBUG=false`, végleges `APP_URL`, `VITE_HOT_FILE=/var/www/html/storage/framework/nincs-hot` és utána `npm run build`. Ha alagút vagy proxy áll a Caddy előtt, a címe a `CADDY_TRUSTED_PROXIES`-ben és a `TRUSTED_PROXIES`-ben is szerepel. A nyilvános domainre HSTS van beállítva azon a rétegen, amely a TLS-t lezárja. | Üzemeltető | `docker compose exec app php artisan about`: Environment `production`, Debug Mode `OFF`, URL a végleges cím. A `curl -s http://127.0.0.1:8080/login` kimenetében `/build/assets/` van, `5173` nincs. A nyilvános cím válaszában ott a `Strict-Transport-Security` fejléc. Részletek: `docs/UZEMELTETES.md`, „A két védelmi réteg” és „Tabletek a belső hálózaton”. `APP_ENV=production` mellett a `migrate:fresh` megerősítést kér, `--force` nélkül nem töröl. | Javítani kell a `.env`-et. Fejlesztői beállítással a hibaoldal belső részleteket mutat, és újraindítás után a gazdik üres lapot kaphatnak. |
| 11 | Ha a `.env` `FACEBOOK_PAGE_URL` sora ki van töltve: a rendelő adatkezelési tájékoztatója tartalmazza a Meta (Facebook) beágyazást. A főoldal Facebook-blokkja a felhasználó döntése alapján kattintás és hozzájárulás nélkül tölt be, így a Meta minden látogatótól adatot kap (IP-cím, böngészőadatok), és sütit helyezhet el. Ezt a kockázatot a felhasználó vállalta (`docs/UZEMELTETES.md`, „Facebook-oldal a főoldalon”). | Rendelővezető | A tájékoztató megnevezi a Metát mint harmadik felet, a beágyazás célját és a továbbított adatokat. | A tájékoztatót ki kell egészíteni, vagy a `FACEBOOK_PAGE_URL`-t üresen kell hagyni. |

### Élesítés előtti nyitott tételek

Ezekről a rendelőnek kell döntenie. A „mehet” lista 5., 7., 8. és 9. sora ezektől függ:

- a valódi beosztás, a feladó címe és a webcím;
- az éles nyitvatartás és beosztás, az ünnepnapok és az induló katalógus pontos listája (ATVETEL 02, K5, K10 és K13);
- a nyilvános elérés módja (domain, HTTPS, porttovábbítás vagy alagút). Az élesítés külön feladat, ehhez a projektben nincs kész éles konfiguráció;
- a mentés külső másolata (ATVETEL 06, K1): `docs/UZEMELTETES.md`, „Mentés és visszaállítás”.

## 2. Nyilvános és helyi útvonalak

A részletes lista: `docs/UZEMELTETES.md`, „Nyilvános és belső útvonalak”. Röviden:

- **Nyilvános bejárat** (internet, a gazdik telefonja): csak a gazdi oldalai. Ide tartozik a kezdőoldal (`/`), a foglalás (`/foglalas*`, `/foglalasok`), az érkezés (`/erkezes*`) és a jelszó beállítása a meghívólevélből (`/reset-password*`). Minden más 404.
- **Belső bejárat** (csak a rendelő hálózata): a személyzet (`/login`, `/nap`, `/vizitek/*`), az admin (`/admin/*`), a két tablet (`/sorszam*`, `/kijelzo*`) és az élő jelzés (`/app/*`).
- A szűrés két rétegű: a Caddy nyilvános blokkja és a Laravel `EnsureInternalNetwork` szűrője. Egy rosszul beállított proxy ezért sem nyitja meg a belső oldalakat.

**Ellenőrzés a megnyitás előtt** (Üzemeltető, a 9. sor után, a rendelő hálózatán kívülről, például mobilnetről):

- a nyilvános cím `/login` és `/admin/osszesites` útvonala 404;
- a `/sorszam` és a `/kijelzo` útvonal 404;
- a `/` útvonalon a gazdi kezdőoldala nyílik meg.

Ha egy belső útvonal kívülről megnyílik, a nyilvános bejáratot nem szabad megnyitni. Ilyenkor a Caddy konfigurációját, a `CADDY_TRUSTED_PROXIES` és a `TRUSTED_PROXIES` beállítást kell ellenőrizni (`docs/UZEMELTETES.md`).

## 3. A régi foglalási csatorna lezárása (T0)

| Lépés | Ki | Mikor | Ellenőrzés | Ha nem sikerül |
|---|---|---|---|---|
| A rendelő a saját régi foglalójában leállítja az új online foglalást T0-tól. | Rendelővezető vagy az, aki a régi foglalót kezeli | T0 | Egy munkatárs a régi foglaló nyilvános oldalán látja, hogy új foglalás nem indítható. Próbafoglalást ne indítson. | Amíg a régi foglaló fogad foglalást, a lista nem végleges. Az új foglalásokat a 4. szakasz szerint utólag is fel kell vinni. |
| A telefonos és a helyszíni foglalás a fagyasztás alatt papíron megy: dátum, kezdés, munkatárs, vizittípus, gazdi neve, kisállat neve, faj, és ha van, e-mail-cím. | Munkatárs | T0-tól a megnyitásig | A papírlista a rendelőben, mindenki által ismert helyen van. | – |
| A régi foglaló kezelése továbbra is a rendelőé. Az új rendszer nem olvas belőle, és nem ír bele. | – | – | – | – |

## 4. A régi naptár kézi egyeztetése

Tömeges import nincs (ATVETEL 06, K4). A régi naptár jövőbeli foglalásait a személyzet egyenként viszi fel az új rendszer napi nézetében, kézi foglalással.

### Előkészítés (Admin, T0 után)

1. Kérje le a régi rendszerből a T0 utáni összes jövőbeli foglalást, a rendelő saját exportjával vagy nyomtatásával.
2. Egészítse ki a listát a fagyasztás alatti papíros foglalásokkal.
3. Számolja meg a foglalásokat naponként és munkatársanként, és írja a lista mellé. Az ellenőrzőlista ehhez a számhoz hasonlít (5. szakasz).
4. Az üzemeltető állítsa le a levélküldést a felvitel idejére (lásd „Levelezés letiltása a felvitel alatt”).

### Felvitel (Admin vagy munkatárs, a megnyitás előtt)

Az admin bármely munkatárs naptárába foglalhat, a munkatárs csak a sajátjába.

1. Nyissa meg a napi nézetet: `/nap`. Admin a munkatársválasztóval vagy `?munkatars=` paraméterrel vált munkatársat. A dátumot a napváltóval állítsa be.
2. A foglalás kezdési idejét tartalmazó „Szabad” sorban kattintson a **Foglalás** gombra. Belső sávba szánt vizitnél a „Belső sáv” sor **Foglalás** gombját használja.
3. A „Kézi foglalás” ablakban:
   - válassza ki a vizittípust és a kezdést; csak a szerver által kínált szabad kezdés választható;
   - „Járt már nálunk?”: a régi lista szerint;
   - adja meg a gazdi és a kisállat nevét, új állatnál az állatfajt is;
   - **az „E-mail-cím (nem kötelező)” mezőt hagyja üresen**;
   - a „Panasz (nem kötelező)” mezőbe a régi lista megjegyzése kerülhet.
4. „Időpont foglalása”. Siker esetén a „Foglalás rögzítve.” üzenet jelenik meg, és a vizit visszaigazolt állapotban, behívókóddal jön létre.
5. A régi listán jelölje meg a felvitt sort.

A személyzeti foglalásra nem vonatkozik a gazdi 30 napos horizontja. Közzétett online sáv sem kell hozzá: a nyilvános vizittípus a munkatárs műszakján belül bárhová foglalható, ha az idő szabad.

**Belső sávos vizitek (például műtét).** A csak belsőleg foglalható vizittípus kizárólag közzétett belső sávba kerülhet. A `Admin › Beosztás` „Közzététel” gombja minden tervezet sávot egyszerre tesz közzé, az online sávokat is. Ha a régi naptárban van ilyen vizit, két lehetőség van:

- a közzététel a felvitel előtt történik. Ez a gazdiknak még semmit nem nyit meg, mert a nyilvános bejárat zárva van. A belső bejáraton a gazdi oldalai is elérhetők, így a rendelő hálózatáról ekkor már lehet online foglalni;
- a belső sávos vizitek felvitele a megnyitás napjára marad, a közzététel után.

### Levelezés letiltása a felvitel alatt

Felvitel közben egyetlen levél sem mehet ki a gazdiknak. Két védelem van:

**1. Üres e-mail-cím (fő védelem).** A kézi foglalásnál az e-mail-cím nem kötelező. E-mail-cím nélküli vizitről a rendszer nem ír kimenő levelet (`mail_outbox` sort), így levél sem megy ki. A bizonyíték két meglévő teszt:

- `tests/Feature/Domains/Notifications/MailOutboxTest.php` › „e-mail nélküli kézi foglalásnál nincs sor és nincs levél”: nincs `mail_outbox` sor, és nincs kimenő levél;
- `tests/Feature/Staff/ManualBookingTest.php` › „e-mail nélkül visszaigazolt, reserved jegyű személyzeti vizitet rögzít, levél nélkül”: a napi nézet valódi végpontján (`POST /nap/foglalasok`) sincs kimenő levél.

**2. Leállított levélküldés (második védelem).** Ha mégis bekerülne egy cím, a levél ne menjen ki:

1. Üzemeltető, a felvitel előtt: `docker compose stop queue`. A levelek ilyenkor nem vesznek el, csak várnak. A munkatársi meghívók is várnak.
2. Üzemeltető, a felvitel végén: a függő levelek ellenőrzése.

   ```sh
   docker compose exec db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "select status, count(*) from mail_outbox group by status"'
   ```

   A `pending` sor nem szerepelhet a kimenetben. Az `Admin › Levélhibák` oldal is jelzi a legrégebbi függő levél korát.
3. Ha nincs `pending` levél: `docker compose start queue`.
4. **Ha van `pending` levél, ne indítsa el a `queue`-t.** Indításkor ezek a levelek kimennének. A sorból való eltávolításukra **nincs kész eszköz** (lásd „Nyitott tételek”):
   - az `Admin › Levélhibák` csak a véglegesen sikertelen (`failed`) leveleket kezeli, a függőket nem;
   - a beépített `php artisan queue:clear` nem javasolt. Az összes várakozó feladatot törli, a munkatársi meghívókat is, a `mail_outbox` sora pedig `pending` állapotban ragad;
   - a vizit lemondása vagy átfoglalása nem megoldás, mert arról is levél menne ki ugyanarra a címre.

   Ilyenkor az üzemeltető a fejlesztővel együtt dönt. A megnyitás erre az időre elhalasztódik.

## 5. Az eltérések rendezése

| Eltérés | Mit lát a rendszerben | Teendő | Ki |
|---|---|---|---|
| Ütköző időpont: ugyanannál a munkatársnál két vizit fedi egymást | A foglalt idő nem jelenik meg szabad kezdésként. Ha közben más foglalta le, a rendszer elutasítja („Ezt az időpontot közben lefoglalták…”). Az adatbázis átfedésvédelme (`no_staff_overlap`) két átfedő vizitet nem enged. | A gazdival telefonon kell egyeztetni, a telefonszám a régi rendszerből vagy a papírlistáról származik. Az új időpontot kézi foglalással kell felvinni. | Munkatárs |
| A munkatárs műszakján kívüli vizit | A napon nincs „Szabad” sor arra az időre. | Ha a munkatárs valóban dolgozik akkor: egyedi műszak az `Admin › Beosztás` „Új bejegyzés” alatt, majd felvitel. Különben egyeztetés a gazdival. | Admin |
| A mostani katalógusban nem szereplő vizittípus | Nincs ilyen típus a „Kézi foglalás” listájában. | A legközelebbi, azonos hosszú típust kell választani, és a régi nevet a „Panasz” mezőbe írni. Ha nincs ilyen, az `Admin › Szolgáltatások` oldalon új (akár csak belső) típust kell felvenni jogosult munkatárssal. | Admin |
| Hiányzó gazdinév vagy kisállatnév | A mező kötelező, üresen nem menthető. | A gazdit fel kell hívni. Ha nem érhető el: a régi listán szereplő azonosító (például a gazdi vezetékneve), és a vizit a fennmaradó eltérések listájára kerül. | Munkatárs |
| Hiányzó állatfaj | Új állatnál kötelező. | Visszatérő gazdinál „Járt már nálunk?”: Igen, akkor a faj nem kötelező. Különben „egyéb”, és a vizit a fennmaradó eltérések listájára kerül. | Munkatárs |
| Kettőzött foglalás (ugyanaz a vizit kétszer a régi listán, vagy kétszer felvive) | Ugyanannál a munkatársnál az átfedés nem menthető. Két különböző munkatársnál mindkettő létrejöhet. | Az egyiket meg kell tartani, a másikat a vizit sorában a „Lemondás” paranccsal kell törölni. E-mail-cím nélküli vizitről levél nem megy. | Admin |

### Ellenőrzőlista (Admin, a felvitel végén, a megnyitás előtt)

1. Napi összevetés minden érintett napra és munkatársra:
   - a régi lista darabszáma (4. szakasz, előkészítés 3. lépés);
   - az új rendszer darabszáma: a napi nézet fejléce munkatársanként kiírja a nap aktív vizitjeinek számát („… · N vizit”). Admin a `?munkatars=` és a napváltó segítségével lép végig.
2. Szemrevételezés az `Admin › Össznézet` oldalon (`/admin/osszesites`): napi és heti nézet, munkatárs- és állapotszűrő. Az Össznézet darabszámot nem ír ki, ezért a számlálás a napi nézet fejlécéből történik. A heti nézet a foglalt és a szabad perceket mutatja.
3. A fennmaradó eltérések listája papíron vagy közös dokumentumban: dátum, munkatárs, eltérés, felelős, határidő.
4. A második védelem lezárása: a függő levelek ellenőrzése és a `queue` indítása (4. szakasz).

Ha a darabszámok nem egyeznek, és a különbség a megnyitásig nem tisztázható, a rendelővezető dönt: halasztás, vagy megnyitás a fennmaradó eltérések listájával.

## 6. Az új rendszer megnyitása (T+1)

| Lépés | Ki | Ellenőrzés | Ha nem sikerül |
|---|---|---|---|
| Az ellenőrzőlista kész, a `queue` fut, nincs függő régi levél. | Admin, Üzemeltető | 5. szakasz | A megnyitás elhalasztódik. |
| Az online sávok közzététele: `Admin › Beosztás` › „Közzététel”. | Admin | A gazdi kezdőoldalán a belső bejáraton (`http://<a gép címe>:8080/`) az első időpontok megjelennek. | A sávokat és a vizittípusok láthatóságát kell ellenőrizni (`Admin › Szolgáltatások`). |
| A nyilvános bejárat megnyitása (domain, HTTPS). | Üzemeltető | A 2. szakasz ellenőrzése a rendelő hálózatán kívülről. | A nyilvános bejáratot vissza kell zárni, és a hibát javítani. |
| A QR-matrica kihelyezése az ajtóra. | Munkatárs | Mobilnetes telefonnal beolvasva a „Van időpontom” / „Nincs időpontom” oldal nyílik meg. | A matricát le kell venni, az `APP_URL`-t javítani, és újra kell nyomtatni. |
| A tabletek ellenőrzése: a sorszámkiadó kódot ad, a kijelző a behívott kódot mutatja. | Munkatárs | Egy próbakód kiadása, behívása, majd érvénytelenítése a napi nézet várólistáján. | Új párosítás (`Admin › Eszközök`), illetve `README.md`, „Tabletek párosítása”. |
| A gazdik értesítése az új foglalóról a honlapon vagy telefonon. | Rendelővezető | – | A módot a rendelő választja ki. A rendszer ehhez nem küld levelet. |

### Az első napok fokozott figyelése (T+1 – T+3, naponta legalább kétszer)

- `Admin › Levélhibák` (`/admin/levelhibak`): a sikertelen levelek, és a legrégebbi függő levél kora. Ha ez órák óta nő, valószínűleg áll a `queue`.
- Napló:
  - `docker compose logs --since 12h app queue scheduler`;
  - a `storage/logs` mappa.

  Az `Admin › Napló` menüpont még csak előnézet, nem valódi adat (lásd „Nyitott tételek”).
- A mentés állapota: `docs/UZEMELTETES.md`, „Mentés és visszaállítás”.
- `Admin › Össznézet`, „Csak függő kérelmek”: a kézi jóváhagyású kérelmek elbírálása.
- A kiesés kezelése: `docs/UZEMELTETES.md`, „Kiesési eljárás”. Ide tartozik a reggeli nyomtatott össznézet is.

## 7. Az eszközhozzáférés visszavonása

A részletek: `docs/UZEMELTETES.md`, „Párosítás és a hozzáférés visszavonása”.

- **Tablet elvesztése, cseréje vagy gyanús használata:** `Admin › Eszközök`, az eszköz sorában „Hozzáférés visszavonása”. A tablet a következő kérésnél a nem párosított képernyőre vált, a régi sütivel sem kap adatot. Új tablet csak új párosítással használható.
- **Távozó vagy már nem dolgozó munkatárs:** `Admin › Fiókok`, a fiók inaktiválása. Fióktörlés nincs.
- **Visszalépés esetén** (8. szakasz) a tabletek párosítva maradhatnak. Ha a régi rendszerben más célra használják őket, a hozzáférést vissza kell vonni, és újbóli megnyitáskor újra kell párosítani.
- Az `APP_KEY` cseréje minden tabletet érvénytelenít, és minden kiküldött érkezési linket is.

## 8. Visszaállási forgatókönyv

Ha az új rendszer az első napokban nem működik megbízhatóan, vissza lehet állni a régi foglalóra.

**Döntési feltételek.** A rendelővezető dönt, az admin és az üzemeltető tájékoztatása alapján, legkésőbb T+3 végéig. Visszalépés javasolt, ha:

- a szerver vagy a belső hálózat ismétlődően kiesik, és a „Kiesési eljárás” szerinti helyreállítás nem sikerül egy rendelési napon belül;
- foglalás vagy adat veszett el, vagy a naptár hibás időpontokat kínál;
- a levelek tartósan nem mennek ki, és a hiba egy napon belül nem javítható;
- belső útvonal érhető el kívülről (azonnali lépés: a nyilvános bejárat bezárása, akkor is, ha a visszalépésről még nincs döntés).

**Lépések:**

| # | Lépés | Ki | Ellenőrzés |
|---|---|---|---|
| 1 | A nyilvános bejárat bezárása (a 9. sorban beállított nyilvános elérés megszüntetése). A belső bejárat és az adatok megmaradnak. Az új rendszer kiküldött „Megérkeztem” linkjei ettől kezdve kívülről nem működnek. | Üzemeltető | A nyilvános cím nem érhető el. A belső napi nézet működik. |
| 2 | A régi foglaló újranyitása az online foglalásra. | Rendelővezető | Egy munkatárs látja, hogy a régi foglaló nyilvános oldalán ismét lehet foglalni. Próbafoglalást ne indítson. |
| 3 | Az új rendszerben a megnyitás óta létrejött foglalások kigyűjtése. Forrás: az `Admin › Össznézet` napi és heti nézete, és a napi nézet munkatársanként; a vizit részletei a gazdi nevével, a kisállattal és az e-mail-címmel. A rendszer telefonszámot nem tárol. | Admin | A kigyűjtött lista darabszáma egyezik a napi nézet „… · N vizit” számaival. |
| 4 | A kigyűjtött foglalások kézi felvitele a régi foglalóba. | Munkatárs | A régi naptárban minden tétel szerepel. |
| 5 | A gazdik értesítése. Telefonszám az új rendszerben nincs, ezért a régi rendszerből vagy a gazdi e-mail-címére, a rendelő saját levelezőjéből. Az új rendszerben a vizitet ne mondja le: a lemondásról a rendszer levelet küldene. | Munkatárs | A lista minden sorához fel van jegyezve az értesítés. |
| 6 | Az adatok megőrzése: | Üzemeltető | – |
|   | – az utolsó mentés megvan, és a külső másolatra is átkerült („Mentés és visszaállítás”); | | |
|   | – az adatbázis nem törlődik. Megengedett: `docker compose stop`. **Tilos:** `docker compose down -v` (`README.md`). | | |
| 7 | Újrapróbálás: a hiba javítása után új T0, és ez a dokumentum az elejétől. Az ellenőrzőlistánál az új rendszerben maradt korábbi foglalások kettőzött foglalásként jelentkezhetnek (5. szakasz). | Rendelővezető, Üzemeltető | A „mehet” lista újra teljesül. |

Megjegyzés: az éjszakai anonimizálás (`docs/UZEMELTETES.md`, „Adatmegőrzés”) továbbra is fut. A lemondott és a lezajlott vizitek neve és e-mail-címe a következő éjszaka törlődik. A kigyűjtést (3. lépés) ezért a visszalépés napján kell elvégezni.

## 9. Idővonal

| Nap | Lépés | Ki |
|---|---|---|
| T-7 | A „mehet” lista átnézése. A hiányzó tételek (beosztás, katalógus, fiókok, nyilvános elérés, SMTP) kiosztása felelősökkel. A T0 kijelölése. | Rendelővezető, Admin, Üzemeltető |
| T-5 | A munkatársak belépnek, a beosztást és a katalógust ellenőrzik. A sávok tervezetben maradnak. | Admin, munkatársak |
| T-3 | Friss próba-visszaállítás („Mentés és visszaállítás”). A nyilvános elérés kész, de zárva van (2. szakasz, ellenőrzés). | Üzemeltető |
| T-1 | A tabletek párosítása és ellenőrzése. A QR-matrica kinyomtatása, még nem kerül ki. A gazdik értesítésének előkészítése. A „mehet” lista végleges ellenőrzése. | Admin, Munkatárs |
| T0 | A régi online foglalás leállítása. A papíros foglalás indul. A régi lista lekérése. A `queue` leáll. A felvitel megkezdése. | Rendelővezető, Admin, Üzemeltető |
| T0 – T+1 nyitás előtt | A felvitel befejezése, a papíros foglalások felvitele, az ellenőrzőlista, a függő levelek ellenőrzése, a `queue` indítása. | Admin, Munkatárs, Üzemeltető |
| T+1 | Megnyitás: közzététel, a nyilvános bejárat, a QR-matrica, a tabletek, a gazdik értesítése. Napközben fokozott figyelés. | Admin, Üzemeltető, Munkatárs |
| T+2 | Fokozott figyelés. A fennmaradó eltérések rendezése. | Admin, Munkatárs |
| T+3 | Fokozott figyelés. Nap végén a rendelővezető dönt: marad az új rendszer, vagy visszalépés (8. szakasz). | Rendelővezető |

## Nyitott tételek

Ezekre a leírás nem ad működő megoldást. Megnyitás előtt rendezni kell őket.

1. **A függő levelek eltávolítására nincs eszköz.** Ha a felvitel alatt mégis e-mail-cím kerül egy vizitbe, a leállított `queue` mellett függő `mail_outbox` sor és várakozó feladat jön létre. Ezt sem képernyő, sem parancs nem tudja célzottan elvetni (4. szakasz). Döntés kell róla: egy ilyen eszköz elkészítése, vagy elfogadjuk, hogy csak az üres e-mail-cím a védelem.
2. **`Admin › Napló`** még csak előnézet. A napló addig a `docker compose logs` és a `storage/logs`.
3. **Az Össznézet nem ír ki darabszámot.** Az ellenőrzőlista ezért a napi nézet fejlécének „… · N vizit” számát használja. A napi nézet ezt csak akkor írja ki, ha a munkatársnak aznap van műszakja.
4. **A közzététel minden tervezet sávot egyszerre tesz közzé.** Belső sávos régi vizitnél a közzététel a felvitel előtt történik (4. szakasz).
5. **A nyilvános elérés, a feladó címe és a valódi SMTP, a webcím (`APP_URL`), a valódi beosztás:** élesítés előtti tételek.
6. **A mentés és a kiesés:** a menetük a `docs/UZEMELTETES.md` „Mentés és visszaállítás” és „Kiesési eljárás” szakaszában van. Nyitott belőlük: a mentés külső másolata (K1), a riasztás és a helyszíni kiesési próba.
