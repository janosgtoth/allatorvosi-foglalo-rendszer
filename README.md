# Állatorvosi foglaló- és behívórendszer

[![tests](https://github.com/janosgtoth/allatorvosi-foglalo-rendszer/actions/workflows/tests.yml/badge.svg)](https://github.com/janosgtoth/allatorvosi-foglalo-rendszer/actions/workflows/tests.yml)

Ingyenesen használható időpontfoglaló és várótermi behívórendszer egy állatorvosi rendelőnek. A gazdi a telefonjáról, regisztráció nélkül foglal; a rendelőben név nélkül, négykarakteres kóddal hívják be. A rendszer a rendelő saját gépén fut, és a rendelőn belül internet nélkül is működik.

> **In English:** a free, self-hosted appointment booking and waiting-room call system for a single veterinary clinic. Pet owners book online without an account; in the clinic they are called in by an anonymous four-character code shown on a waiting-room display. Laravel 13, Inertia, React, PostgreSQL, Docker Compose. The user interface and the documentation are in Hungarian. Free to use, including by businesses; it may not be sold ([license](#licenc)).

| Gazdi: foglalás | Gazdi: várakozás a kóddal | Munkatárs: napi nézet és várólista |
| --- | --- | --- |
| ![A gazdi kezdőoldala telefonon](docs/kepek/gazdi-kezdolap.png) | ![A gazdi kódja és a várakozási becslés](docs/kepek/gazdi-varakozas.png) | ![A munkatárs napi nézete a várólistával](docs/kepek/napi-nezet.png) |

| Várótermi kijelző | Sorszámkiadó tablet | Admin: beosztás |
| --- | --- | --- |
| ![A kijelző a behívott kóddal](docs/kepek/kijelzo.png) | ![A sorszámkiadó kezdőképernyője](docs/kepek/sorszamkiado.png) | ![Az admin beosztásszerkesztője](docs/kepek/admin-beosztas.png) |

A képeken minden adat kitalált.

## Tartalom

- [Mit tud](#mit-tud)
- [Hogyan épül fel](#hogyan-épül-fel)
- [Gyors indítás](#gyors-indítás)
- [Saját rendelő beállítása](#saját-rendelő-beállítása)
- [Dokumentáció](#dokumentáció)
- [Állapot és korlátok](#állapot-és-korlátok)
- [Licenc](#licenc)
- [Közreműködés](#közreműködés)
- [Részletes útmutató a helyi környezethez](#részletes-útmutató-a-helyi-környezethez)

## Mit tud

Öt felület, egy közös naptár. Minden foglalásról a szerver dönt.

**Gazdi (telefonon, fiók nélkül)**

- Foglalás három úton: vizit típusa szerint, munkatárs szerint, vagy a legkorábbi szabad időpontra.
- Kézi jóváhagyású vizitnél kérelmet küld, automatikusnál azonnal visszaigazolt időpontot kap. E-mailben kap visszaigazolást, és a levélből le is mondhatja.
- Érkezés jelzése a levélben kapott „Megérkeztem” linkkel, vagy az ajtóra ragasztott QR-kóddal (behívókód és a kisállat neve).
- Időpont nélkül a saját telefonján vagy a bejárati tableten kér behívókódot. A telefonján látja, hányan várnak előtte, és nagyjából mennyi idő múlva hívják.

**Munkatárs (állatorvos, asszisztens)**

- Napi nézet listában vagy naptárban: saját vizitek, szünetek, szabad idő.
- Kérelmek elbírálása, kézi foglalás (telefonos vagy helyszíni), átfoglalás, lemondás, „nem jelent meg”.
- Közös várólista: érkeztetés, behívás választható célállomással („2. rendelő”), ismétlés, ellátás kezdete és vége. A sorrendről a személyzet dönt, automatikus hívás nincs.
- Más orvos foglalásának személyes adatait nem látja.

**Admin (rendelővezető)**

- Napi és heti össznézet minden orvosra.
- Szolgáltatások fa szerkezetben: hossz, láthatóság, kézi vagy automatikus jóváhagyás, jogosult munkatársak.
- Beosztás: nyitvatartás, páros és páratlan heti műszakok, szünet, szabadság, zárás, online és belső (csak személyzetnek foglalható) sávok, közzététel ütközésvizsgálattal.
- Fiókok meghívóval, tabletek párosítása és visszavonása, a nyomtatható QR-ajtómatrica, sikertelen levelek újraküldése.

**Sorszámkiadó tablet (a bejáratnál)**

- Egy gomb: „Nincs időpontom, kódot kérek”. Név és e-mail nélkül ad kódot, nyomtató nem kell.
- Nyitvatartáson kívül magától zárva van, a személyzet szüneteltetheti.

**Várótermi kijelző**

- Az aktuális kód nagyban, alatta legfeljebb három korábbi hívás. Egy hívás tíz percig látszik.
- Soha nincs rajta név, állatnév, panasz vagy időpont.

**A háttérben**

- Az időpont-ütközést az adatbázis is kizárja (PostgreSQL kizáró megszorítás), nem csak az alkalmazás.
- Élő frissítés WebSocketen (Laravel Reverb). Ha megszakad, a felületek öt másodpercenként lekérdeznek; ha a szerver nem érhető el, elrejtik az elavult adatot.
- A levelek sorban várnak, így internetkiesés után mennek ki. Az elavult levél küldés előtt kiesik.
- Éjszakai anonimizálás: a lezárt vizitekből törlődik a gazdi neve, a kisállat neve és az e-mail-cím.
- A munkatársi, admin- és tabletes útvonalak csak a rendelő belső hálózatáról érhetők el; az internet felől csak a gazdi oldalai.
- 15 percenkénti adatbázismentés és dokumentált, kipróbált visszaállítás.
- WCAG 2.2 AA szerint tervezve: legalább 48 × 48 képpontos érintési célok, látható fókusz, szöveges állapotjelzés.

## Hogyan épül fel

| Réteg | Technológia |
| --- | --- |
| Backend | Laravel 13 (PHP 8.5), Eloquent, Fortify, Spatie Laravel Permission, Queue (adatbázis), Scheduler, Reverb |
| Frontend | Inertia.js 3, React 19, TypeScript, Tailwind CSS 4, shadcn/ui, Vite |
| Adatbázis | PostgreSQL 18, magyar ábécérenddel |
| Kiszolgálás | Caddy, PHP-FPM, Docker Compose; a tesztleveleket Mailpit fogja fel |
| Tesztek | Pest (valódi PostgreSQL-en), Vitest, Playwright |

Egyetlen Laravel-alkalmazás. Az üzleti logika az `app/Domains` alatt van, témánként:

| Modul | Feladata |
| --- | --- |
| `Catalog` | szolgáltatásfa, jogosult munkatársak |
| `Schedule` | nyitvatartás, műszakok, szünetek, sávok, közzététel |
| `Availability` | szabad időpontok számítása; ugyanaz a számítás fut kereséskor és mentéskor |
| `Appointments` | foglalás, jóváhagyás, átfoglalás, lemondás, anonimizálás |
| `WaitingRoom` | jegyek, érkezés, behívás, kijelző, várakozási becslés |
| `Notifications` | levelek kimenő sora, újrapróbálás |
| `Staff`, `Operations` | munkatársak és szerepkörök; párosított eszközök |

A képernyők a `resources/js/pages` alatt vannak felületenként: `Gazdi`, `Naptar`, `Admin`, `Sorszam`, `Kijelzo`.

## Gyors indítás

Csak [Docker Desktop](https://www.docker.com/products/docker-desktop/) (vagy Docker Engine a Compose bővítménnyel) kell. PHP és Node nem kell a gépre, minden parancs konténerben fut.

```sh
git clone https://github.com/janosgtoth/allatorvosi-foglalo-rendszer.git
cd allatorvosi-foglalo-rendszer
cp .env.example .env          # írj be egy saját DB_PASSWORD értéket
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps vite npm install
docker compose up -d
docker compose exec app php artisan migrate
docker compose exec app php artisan foglalo:admin     # az első admin fiók
```

Ezután:

- munkatársi belépés: http://127.0.0.1:8080/login
- a gazdi foglalója: http://127.0.0.1:8081/
- a levelek (Mailpit): http://127.0.0.1:8025
- minden képernyő kitalált demóadattal, belépés nélkül: http://127.0.0.1:8080/elonezet

A rendszer üresen indul. Kitalált orvosokat, beosztást és foglalásokat a `docker compose exec app php artisan db:seed --class=DemoSeeder` tölt be. A lépések részletesen: [Első indítás nulláról](#első-indítás-nulláról).

## Saját rendelő beállítása

A rendelő neve, címe és telefonszáma a `.env`-ből jön, kódhoz nem kell nyúlni:

```ini
APP_NAME="Kutyabarát Rendelő"
CLINIC_NAME="Kutyabarát Állatorvosi Rendelő"
CLINIC_SHORT_NAME="Kutyabarát Rendelő"
CLINIC_ADDRESS="1111 Budapest, Példa utca 2."
CLINIC_PHONE="+36 1 111 1111"
```

- **Logó:** szöveges, egy kereszt és a rendelő neve. Saját logóhoz a `resources/js/components/foglalo/logo.tsx` komponenst írd át, a levelek fejlécéhez a `resources/views/mail/layout.blade.php`-t.
- **Színek és betűk:** a `resources/css/app.css` tokenjei; a rendszer leírása a [DESIGN.md](DESIGN.md)-ben van.
- **Foglalási szabályok** (rács, előrefoglalási idő, érkezési ablak, a kijelző időzítése): a `.env.example` megjegyzésekkel felsorolja őket.
- **Szolgáltatások, beosztás, munkatársak:** az admin felületen.
- **Feladó e-mail-cím és SMTP:** `MAIL_*` a `.env`-ben. Alapból minden levél a helyi Mailpitbe megy, valódi címre semmi.

## Dokumentáció

| Dokumentum | Miről szól |
| --- | --- |
| [docs/BEMUTATO.md](docs/BEMUTATO.md) | Végigvezetés a felületeken a rendelő munkatársainak, lépésről lépésre. |
| [docs/UZEMELTETES.md](docs/UZEMELTETES.md) | Üzemeltetés: a nyilvános és a belső bejárat, tabletek a hálózaton, mentés és visszaállítás, kiesési eljárás, adatmegőrzés. |
| [docs/ATALLAS.md](docs/ATALLAS.md) | Átállás egy régi foglalórendszerről: ellenőrzőlista, a régi naptár kézi átvitele, visszaállási forgatókönyv. |
| [docs/KOVETELMENYEK.md](docs/KOVETELMENYEK.md) | A termékszabályok: mit tud a rendszer, és mit szándékosan nem. |
| [docs/MUSZAKI-TERV.md](docs/MUSZAKI-TERV.md) | Adatmodell, időpontképzés, állapotváltások, útvonalak. |
| [docs/ATVETEL.md](docs/ATVETEL.md) | Átvételi forgatókönyvek; a tesztek ezeket igazolják. |
| [docs/adr/](docs/adr/) | Rögzített döntések, amelyek eltérnek a termékszabályoktól. |
| [PRODUCT.md](PRODUCT.md), [DESIGN.md](DESIGN.md) | A termék és a vizuális rendszer leírása. |

## Állapot és korlátok

A rendszer helyben és egy bemutatópéldányon futott, automatizált tesztekkel (több mint ezer Pest-teszt, Vitest, Playwright). **Valódi rendelőben, éles üzemben még nem használták.** Élesítés előtt a rendelő dolga:

- nyilvános elérés: saját domain és HTTPS (ehhez nincs kész konfiguráció a projektben);
- valódi SMTP és feladó cím;
- a mentések külső másolata és riasztás;
- adatkezelési tájékoztató (a rendszer személyes adatot kezel: név, e-mail-cím, kisállat neve, panasz);
- helyszíni próba a saját tabletekkel és hálózattal.

A teendők sorrendben: [docs/ATALLAS.md](docs/ATALLAS.md) és [docs/UZEMELTETES.md](docs/UZEMELTETES.md).

Ami szándékosan nincs benne: több telephely, teremfoglalás, számlázás, fizetés, SMS, natív alkalmazás, betegnyilvántartás, ügyfélkereső. A felület csak magyarul érhető el. Az admin „Napló” oldala egyelőre csak előnézet.

## Licenc

[MIT licenc a Commons Clause kikötéssel](LICENSE). Közérthetően:

- **Szabad** használni, akár cégként, akár több rendelőben, díj nélkül.
- **Szabad** módosítani, a saját igényeidre szabni és továbbadni, ha a licenc szövege vele marad.
- **Nem szabad eladni:** sem magát a szoftvert, sem olyan fizetős terméket vagy szolgáltatást (például fizetős hosztolást vagy támogatást), amelynek az értéke lényegében ebből a szoftverből származik.

A Commons Clause miatt ez nem OSI-értelemben vett nyílt forráskódú licenc, hanem „forrás-elérhető”. Vita esetén a [LICENSE](LICENSE) angol szövege az irányadó. A szoftverre nincs garancia.

A projekt a [Laravel React Starter Kit](https://github.com/laravel/react-starter-kit)-ből indult (MIT).

## Közreműködés

Hibajelentést és javítást szívesen fogadunk a GitHub Issues és a pull requestek között. Mielőtt beküldesz egy változtatást:

- futtasd az [Ellenőrzések](#ellenőrzések) parancsait; a CI ugyanezeket futtatja;
- viselkedésváltozáshoz írj tesztet;
- a megjelenő szövegek magyarok, a kódbeli azonosítók angolok;
- valódi személyes adat ne kerüljön a repóba: a tesztadat kitalált, `@example.test` címekkel.

Biztonsági hibát ne nyilvános issue-ban jelents, hanem a GitHub „Report a vulnerability” funkciójával (Security fül).

---

# Részletes útmutató a helyi környezethez

A gépen csak Docker kell, PHP és Node nem. Minden parancs konténerben fut. A parancsokat a projektmappában add ki (macOS és Linux: terminál; Windows: PowerShell vagy Git Bash).

## Helyi URL-ek

Alapból minden port csak a saját gépről érhető el (`127.0.0.1`).

| Mi | URL |
| --- | --- |
| Belső bejárat: munkatárs, admin, tabletek | http://127.0.0.1:8080 |
| Nyilvános bejárat: csak a gazdi oldalai | http://127.0.0.1:8081 |
| Gazdi: foglalás (három keresési út) | http://127.0.0.1:8081/ |
| Gazdi: érkezés QR nélkül („Van időpontom”: behívókód + kisállatnév) | http://127.0.0.1:8081/erkezes/idoponttal |
| Tesztpostafiók (Mailpit) | http://127.0.0.1:8025 |
| Vite fejlesztői szerver (HMR) | http://127.0.0.1:5173; közvetlenül nem kell megnyitni |

A nyilvános bejárat azt mutatja, amit az internet felől látni lehet. Minden munkatársi, admin-, tablet- és előnézeti útvonal ott 404-et ad. A részletek: [docs/UZEMELTETES.md](docs/UZEMELTETES.md).

## Első indítás nulláról

```sh
cp .env.example .env
```

Írj a `.env` `DB_PASSWORD=` sorába egy saját jelszót. Ezt csak helyben használod, ne legyen más jelszavad.

Az élő jelzésekhez (Reverb) írj a `.env` `REVERB_APP_ID=`, `REVERB_APP_KEY=` és `REVERB_APP_SECRET=` sorába egy-egy saját véletlen értéket. Egy érték előállítása (a `docker compose build` után, háromszor futtatva):

```sh
docker compose run --rm --no-deps app php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"
```

A `VITE_REVERB_APP_KEY` magától a `REVERB_APP_KEY` értékét veszi át. Kulcs nélkül az alkalmazás működik, csak az élő frissítés marad el (a kijelző és a várólista lekérdezéssel frissül). Kulcscsere után: `docker compose restart app reverb vite`.

A rendelő Facebook-oldala a `.env` `FACEBOOK_PAGE_URL=` sorába kerül, például `https://www.facebook.com/oldalnev`. Ekkor a gazdi főoldalának alján megjelenik az oldal idővonala, és kattintás nélkül betölt: a Meta minden látogatótól adatot kap. Üresen, vagy ha a cím nem `https://www.facebook.com/...` vagy `https://facebook.com/...`, a blokk nem jelenik meg. Részletek és az adatkezelési teendő: [docs/UZEMELTETES.md](docs/UZEMELTETES.md), „Facebook-oldal a főoldalon”.

```sh
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps vite npm install
docker compose up -d
docker compose exec app php artisan migrate
```

- Az első `up` létrehozza a `foglalo` (fejlesztői) és a `foglalo_test` (teszt) adatbázist, mindkettőben a `btree_gist` kiterjesztéssel.
- A Vite az első indításkor 1–2 percig fordít. Ha a lap üres, várj, majd frissíts.
- Demóadat és alapjelszó nincs. A rendszer üresen indul, az első admint te hozod létre.

### Első admin

```sh
docker compose exec app php artisan foglalo:admin
```

- A parancs bekéri a nevet, az e-mail-címet és kétszer a jelszót (rejtve, legalább 12 karakter).
- Megkérdezi azt is, hogy az admin foglalható orvos legyen-e. Igen esetén a gazdik nála is foglalhatnak.
- Üres katalógusba felveszi az induló vizittípusokat (oltás, karomvágás, betegvizsgálat, hosszabb beavatkozás, valamint 5 perces gyógyszervásárlás és székletminta leadása). Ugyanezt teszi a `php artisan db:seed` is. Ezek addig nem foglalhatók, amíg az admin jogosult munkatársat nem rendel hozzájuk.
- Beosztás nem töltődik be: a nyitvatartás, a műszakok és a sávok üresek, ezért kezdetben nincs online időpont, és a sorszámkiadó zárva van.
- Nem interaktív futásnál a jelszó csak a `FOGLALO_ADMIN_PASSWORD` környezeti változóból jöhet, parancssori kapcsolóból nem:

```sh
docker compose exec -e FOGLALO_ADMIN_PASSWORD app php artisan foglalo:admin --name="…" --email="…"
```

Belépés: http://127.0.0.1:8080/login. Belépés után a napi nézet nyílik (`/nap`).

Az admin első lépései a foglalhatóságig:

1. Admin › Szolgáltatások (http://127.0.0.1:8080/admin/szolgaltatasok): jogosult munkatársak a vizittípusokhoz.
2. Admin › Beosztás (http://127.0.0.1:8080/admin/beosztas), „Heti minta”: a nyitvatartás (a „Nyitvatartás” sor celláiból), majd a munkatársak műszakjai, szükség esetén a hétváltás módja. Ezek mentéskor érvényesek.
3. Ugyanott, „Új bejegyzés”: online sávok (és ha kell, belső speciális sávok). Ezek tervezetként mentődnek.
4. „Közzététel”: a gazdi csak a közzétett online sávba foglalhat.

### Demóadat (nem kötelező)

```sh
docker compose exec app php artisan db:seed --class=DemoSeeder
```

- Kitalált adatokat tölt be:
  - dr. Minta Anna és dr. Próba Péter, `@example.test` címekkel;
  - katalógus;
  - beosztás: nyitvatartás (H–P 10–20, Szo 10–12, V 18–20), páros és páratlan heti műszakok, szünet, online és belső sáv, valamint egy-egy szabadság, zárás, egyedi műszak, eltérő nyitvatartás és egy közzé nem tett sáv. Ez kitalált, nem a rendelő valódi beosztása;
  - négy foglalás a következő hétköznapra.
- Többször futtatva sem duplikál. Élesben nem fut le.
- A demófiókok jelszava véletlen és ismeretlen. Belépéshez a bejelentkezésnél kérj új jelszót az „Elfelejtette a jelszavát?” linkkel. A levél a Mailpitbe érkezik.

### Munkatárs felvétele

Admin › Fiókok (http://127.0.0.1:8080/admin/fiokok): név, e-mail, szerepkör és opcionálisan foglalható profil. A foglalható profilnál itt adható meg az alapértelmezett rendelő és az alapértelmezett vizittípus is (a kézi foglalás ezt választja ki előre). A rendelőket az Admin › Beosztás oldal „Rendelők” szakaszában lehet felvenni. Heti váltáshoz a műszak is kaphat rendelőt. Az új munkatárs meghívólevelet kap, abban állítja be a jelszavát. Nyilvános regisztráció nincs.

## Az öt felület

| Felület | Hol | Állapot |
| --- | --- | --- |
| Gazdi | http://127.0.0.1:8081/ (vagy :8080/) | Foglalás valós adattal, három keresési úttal (vizittípus, munkatárs, legkorábbi időpont). Érkezés a visszaigazoló levél linkjével, az ajtómatrica QR-kódjával (http://127.0.0.1:8081/erkezes) vagy kóddal és kisállatnévvel (`/erkezes/idoponttal`). Csak a közzétett online sávokba lehet foglalni. |
| Munkatársi napi nézet | http://127.0.0.1:8080/nap | Valós adattal, bejelentkezés után. A munkatárs csak a saját vizitjeit látja, az admin bárkiét (`?munkatars=`). Elbírálás, érkeztetés, lemondás, átfoglalás, „Nem jelent meg”, kézi foglalás, valamint a várólista: behívás, ismétlés, ellátás. |
| Admin | http://127.0.0.1:8080/admin/osszesites | Az Össznézet, a Szolgáltatások, a Beosztás, az Eszközök, a Levélhibák és a Fiókok él. A Napló egyelőre előnézet. |
| Sorszámkiadó | http://127.0.0.1:8080/sorszam | Párosítás után. |
| Kijelző | http://127.0.0.1:8080/kijelzo | Párosítás után; a behívott kódok 10 percig látszanak. |

Minden képernyő és állapot demóadattal is végignézhető: http://127.0.0.1:8080/elonezet. Ez csak a belső bejáraton érhető el.

## Tabletek párosítása

1. Nyisd meg az Admin › Eszközök oldalt (http://127.0.0.1:8080/admin/eszkozok). A Sorszámkiadó vagy a Kijelző sorában kattints a **Párosítás indítása** gombra. Profilonként egy élő eszköz lehet. A 8 karakteres párosítókód csak egyszer látszik, és 10 percig érvényes.
2. A tableten nyisd meg a `http://<a gép címe>:8080/sorszam` vagy a `http://<a gép címe>:8080/kijelzo` címet. A nem párosított képernyőn írd be a kódot.
3. A tablet ezután saját eszközsütit kap. Újraindítás után is a saját nézetében indul. Munkatársi bejelentkezést nem kap.
4. Visszavonás: Admin › Eszközök, az eszköz sorában. A visszavont tablet a következő kérésénél a nem párosított képernyőre vált (a kijelző 5 másodpercenként kérdez).

### A váróterem kipróbálása

A fejlesztői adatbázisba nem töltünk próbaadatot. A kézi próba az E2E-példányon fut (lásd „E2E-próba”): a `foglalo:e2e-prepare WaitingRoom` kiírja az admin és a két munkatárs belépési adatait, a két tablet párosítókódját és egy mai vizit érkezési linkjét. Minden szereplőnek külön böngészőprofil vagy privát ablak kell.

1. **Tabletek.** A sorszámkiadó a http://127.0.0.1:8090/sorszam, a kijelző a http://127.0.0.1:8090/kijelzo címen, a kiírt párosítókóddal.
2. **Érkezés.** Az `arrivalUrl` megnyitása után kattints a „Megérkeztem” gombra. A kód megjelenik a munkatársak várólistáján (http://127.0.0.1:8090/nap), a kijelzőn viszont csak behívás után.
3. **Kódkérés.**
   - Sorszámkiadó: „Nincs időpontom, kódot kérek”. A kód a „Feljegyeztem” gombra vagy 30 másodperc után eltűnik.
   - Telefon: http://127.0.0.1:8091/erkezes, majd „Nincs időpontom”. A telefon a kód alatt azt is mutatja, hány gazdi vár előtte, és nagyjából mennyi idő múlva hívják.
4. **Behívás.** A napi nézet várólistáján válaszd ki a kódot, majd „… behívása”. A célállomás nem kötelező. Az alapértéke a beosztás szerinti rendelő, ennek hiányában az orvos alapértelmezett rendelője. A listából átírható, és az átírt érték a műszak végéig megmarad. A jegy a „Saját” részbe kerül. Innen indítható az ismétlés, a visszatétel a sorba, az ellátás kezdete és vége, valamint az érvénytelenítés. Ha a jegyet közben más hívta be, magyar hibaüzenet jelenik meg.
5. **Kijelző.** A legutóbbi hívás nagyban látszik, alatta legfeljebb három korábbi. Egy hívás 10 percig marad kint (`CALL_VISIBLE_MINUTES`; az E2E-példányon 1 perc).
6. **Kódkiadás szüneteltetése.** Az Admin › Eszközök oldalon vagy a várólista alján kapcsolható. Nyitvatartáson kívül a sorszámkiadó magától „Zárva” állapotba vált.

**Élő frissítés (Reverb).** A várólista és a kijelző Reverb-jelzésre azonnal frissül. A kulcsok beállítása: „Első indítás nulláról”. A Reverb nélkül is működik minden: a kijelző 5 másodpercenként lekérdez, a várólista a jelzés kiesésekor ugyanilyen gyakran. Ha a szerver nem érhető el, a kijelző az „Újracsatlakozás…” feliratot mutatja, a napi nézet pedig „A nap és a várólista most rejtve” üzenetet. Elavult kódot egyik sem mutat.

### A gép kiajánlása a rendelő hálózatára

Alapból a tablet nem éri el a gépet, mert minden port a `127.0.0.1`-re van kötve. A rendelő belső hálózatához a `compose.lan.yaml` felülírás kell. A `192.168.10.5` helyére a gép címét írd a rendelő hálózatán.

PowerShell:

```powershell
$env:LAN_BIND_IP = "192.168.10.5"
docker compose -f compose.yaml -f compose.lan.yaml up -d web
```

Git Bash:

```sh
LAN_BIND_IP=192.168.10.5 docker compose -f compose.yaml -f compose.lan.yaml up -d web
```

Vissza a csak helyi kötéshez:

```sh
docker compose up -d web
```

Ez csak a belső bejáratot (8080) nyitja meg a helyi hálózatra. Azt, hogy kik számítanak belsőnek, az `.env` `INTERNAL_NETWORKS` sora adja meg. A részletek: [docs/UZEMELTETES.md](docs/UZEMELTETES.md).

## Tesztpostafiók

Minden levél a Mailpitbe megy, valódi címre semmi nem jut ki: http://127.0.0.1:8025. Ide érkezik a meghívó, a jelszólevél és a gazdiknak szóló összes levél. A levélsablonok előnézete: http://127.0.0.1:8080/elonezet.

A leveleket a `queue` szolgáltatás küldi, az ütemezett feladatokat a `scheduler` futtatja; a `docker compose up -d` ezeket is elindítja (részletek: [docs/UZEMELTETES.md](docs/UZEMELTETES.md), „Levelek és háttérfeladatok”).

| Szolgáltatás | Parancs | Mit csinál |
| --- | --- | --- |
| `queue` | `php artisan queue:work` | Elküldi a foglalási leveleket és a meghívókat. Ha áll, a levelek nem vesznek el, csak várnak. |
| `scheduler` | `php artisan schedule:work` | Percenként a lejárt függő kérelmek lezárása (`foglalo:expire-pending`), 00:10-kor a váróterem nap végi lezárása (`foglalo:varoterem-napzaras`), 03:30-kor az éjszakai anonimizálás (`foglalo:anonymize`). |

Állapot és napló: `docker compose ps queue scheduler`, `docker compose logs -f queue scheduler`. Az ütemezett parancsok kézzel is futtathatók (például ha a `scheduler` nem futott), mind ismételhető: `docker compose exec app php artisan foglalo:varoterem-napzaras`.

A sikertelen foglalási levelek az Admin › Levélhibák oldalon látszanak (http://127.0.0.1:8080/admin/levelhibak), ott újraküldhetők, a cím javítható.

## Mindennapi használat

```sh
docker compose up -d          # indítás, vagy újraindítás változás után
docker compose restart app    # egy szolgáltatás újraindítása
docker compose up -d reverb   # az élő jelzések szervere (WebSocket), ha nem fut
docker compose restart reverb # a Reverb újraindítása, pl. .env-változás után; a böngészők maguktól visszakapcsolódnak
docker compose stop           # leállítás, minden adat megmarad
docker compose down           # a konténerek törlése; a volume-ok (adatbázis) megmaradnak
docker compose logs -f app    # naplók
```

Újraindítás a gép bekapcsolása után: indítsd el a Docker Desktopot, majd add ki a `docker compose up -d` parancsot. A foglalások, fiókok és párosítások a `pgdata` volume-ban vannak, megmaradnak.

Az `up -d` a Vite fejlesztői szervert is elindítja, amely a `public/hot` fájlon át a `127.0.0.1:5173`-ra irányítja a böngészőt. A tablet és a gazdi telefonja ezt nem éri el, üres lapot kap. **Élesben és tabletes próbánál** ezért a `.env`-be `VITE_HOT_FILE=/var/www/html/storage/framework/nincs-hot` kerül (nem létező fájl), és kell egy `docker compose exec vite npm run build`, minden kódfrissítés után újra. Fejlesztéskor a sor üres marad. Részletek: [docs/UZEMELTETES.md](docs/UZEMELTETES.md), „Tabletek a belső hálózaton”.

**Ne futtasd a `docker compose down -v` parancsot.** Ez törli az adatbázis, a `vendor` és a `node_modules` volume-ját.

A projektnév a `compose.yaml`-ban rögzített (`name: foglalo`). Ha a mappa másolatából egy második példányt indítasz, előtte állíts be saját nevet, például `COMPOSE_PROJECT_NAME=foglalo-proba`. Különben a másolat parancsai is a meglévő `foglalo` adatbázist érik el. A másolat mappájában egy `compose.override.yaml` adjon saját portokat és saját image-nevet. A portlistához `!override` kell, különben a compose hozzáfűzi az eredetihez, és a 8080 ütközik. Saját image-név nélkül a `docker compose build` felülírja a közös `foglalo-app:dev` és `foglalo-node:dev` címkét:

```yaml
services:
    app: { image: foglalo-proba-app:dev }
    reverb: { image: foglalo-proba-app:dev }
    queue: { image: foglalo-proba-app:dev }
    scheduler: { image: foglalo-proba-app:dev }
    vite: { image: foglalo-proba-node:dev, ports: !override ['127.0.0.1:15173:5173'] }
    web: { ports: !override ['127.0.0.1:18080:80', '127.0.0.1:18081:8081'] }
    mailpit: { ports: !override ['127.0.0.1:18025:8025'] }
```

A másolat oldalai a JS-t és a CSS-t a `public/hot` szerint a `127.0.0.1:5173`-ról töltik, vagyis az első példány Vite-jéről. A `curl`-ös és a szerveroldali próbát ez nem érinti.

## Mentés és próba-visszaállítás

A részletek, köztük a külső másolat és a titkok kezelése: [docs/UZEMELTETES.md](docs/UZEMELTETES.md), „Mentés és visszaállítás”.

A mentést a `backup` szolgáltatás végzi, 15 percenként (`pg_dump`, a `./backups/` mappába, a legújabb 96 darab marad). Csak a saját profiljával indul, a sima `docker compose up -d` nem indítja el. Fejlesztésben nem fut. Élesben a `.env`-be `BACKUP_DATABASE=foglalo` kerül, majd:

```sh
docker compose --profile backup up -d backup     # indítás
docker compose --profile backup ps backup        # állapot: healthy, ha az utolsó mentés 30 percnél frissebb
docker compose --profile backup logs -f backup   # napló: fájlnév, méret, időtartam
docker compose --profile backup stop backup      # leállítás
```

A `.env` titkait (`APP_KEY`, `DB_PASSWORD`, `REVERB_*`) a mentés nem tartalmazza: ezeket külön, biztonságos helyre kell tenni.

**Próba-visszaállítás** (havonta és minden frissítés után). A legfrissebb mentés egy eldobható, memóriában futó PostgreSQL-szerverre kerül (`db-restore-probe`, profil: `restore-probe`), a `foglalo`-t nem érinti. A szkript ellenőrzi a sémát, a magyar rendezést, a táblák darabszámát és az átfedésvédelmet. Git Bashben a parancsok elé `MSYS_NO_PATHCONV=1` kell.

```sh
docker compose --profile restore-probe up -d --no-deps --wait db-restore-probe
docker compose --profile restore-probe exec -T db-restore-probe sh /scripts/verify-restore.sh
docker compose run --rm --no-deps -e DB_HOST=db-restore-probe -e DB_DATABASE=foglalo_restore_probe app php artisan db:show
docker compose run --rm --no-deps -e DB_HOST=db-restore-probe -e DB_DATABASE=foglalo_restore_probe app php artisan migrate:status
docker compose --profile restore-probe rm -sf db-restore-probe
```

A `db:show` kimenetében a Host `db-restore-probe`, a Database `foglalo_restore_probe` legyen. Az éles visszaállítás lépései, a teljes géppótlás becslése és a mért eredmény: [docs/UZEMELTETES.md](docs/UZEMELTETES.md), „Visszaállítás”.

## Ellenőrzések

```sh
docker compose exec app php artisan test --compact     # Pest, csak a foglalo_test adatbázison
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec vite npx tsc --noEmit             # TypeScript
docker compose exec vite npx vitest run               # frontend-egységtesztek
docker compose exec vite npm run build                # éles frontend-build
```

A tesztek a `phpunit.xml` beállítása miatt a `foglalo_test` adatbázist használják. Ha mégis más adatbázisra mutatnának, a `tests/TestCase.php` minden teszt előtt leállítja a futást.

A `vendor/` és a `node_modules/` named volume-ban van, mert a Windows bind mount lassú, ezért a hoston üresek. A `composer.lock` és a `package-lock.json` a projektben marad.

## E2E-próba (Playwright)

A böngészős próba külön E2E-példányon fut (`compose.e2e.yaml`): ugyanaz a kód, de a `foglalo_test` adatbázison, saját Reverb-szerverrel és saját bejáratokkal. A fejlesztői `foglalo` adatbázist nem éri el.

| Mi | URL |
| --- | --- |
| Belső E2E-bejárat | http://127.0.0.1:8090 |
| Nyilvános E2E-bejárat (ugyanaz a szabály, mint a 8081-esé) | http://127.0.0.1:8091 |

A Playwright kivételesen a hoston fut, Chromiummal; ehhez Node kell a gépen. Első alkalommal, a projektmappában:

```sh
npm ci                            # csak a Playwrighthoz; a konténer node_modules-a külön volume, ezt nem érinti
npx playwright install chromium
```

Indítás és futtatás (előtte a fejlesztői stack fut, köztük a `db`, a `mailpit` és a `vite`). A `--no-deps` miatt a fejlesztői konténerekhez nem nyúl:

```sh
docker compose -f compose.yaml -f compose.e2e.yaml up -d --no-deps app-e2e reverb-e2e web-e2e
npx playwright test
```

**Build mód.** Alapból (dev mód) az E2E-példány is a futó Vite dev szerverről (`127.0.0.1:5173`) tölti a JS-t és a CSS-t, mert a közös `public/hot` erre mutat. A produkciós buildet és az „internet nélkül” működést csak build módban lehet élethűen kipróbálni. Ilyenkor az `app-e2e` egy nem létező jelzőfájlt figyel (`VITE_HOT_FILE`), és a `public/build`-et szolgálja ki. A fejlesztői `app` továbbra is a dev szerverről tölt.

- **Mikor kell:** a teljes Playwright-sorhoz, az átvételhez és a kiesési próbákhoz.
- **Előtte:** friss build a build-zárral. Minden TS- vagy CSS-módosítás után újra kell buildelni.
- **Váltás:** az `app-e2e` újralétrehozásával. Közben ne fusson Playwright, és minden későbbi `up -d app-e2e` előtt a változónak ott kell lennie, különben a konténer visszavált dev módba. A `stop` és a `start` nem érinti.

PowerShell:

```powershell
docker compose exec -T vite flock /tmp/foglalo-build.lock npm run build
$env:E2E_VITE_HOT_FILE = "/var/www/html/storage/framework/nincs-hot"
docker compose -f compose.yaml -f compose.e2e.yaml up -d --no-deps app-e2e
```

Git Bash (az `MSYS_NO_PATHCONV=1` nélkül a `/tmp/...` és a `/var/...` Windows-útvonallá alakulna):

```sh
MSYS_NO_PATHCONV=1 docker compose exec -T vite flock /tmp/foglalo-build.lock npm run build
MSYS_NO_PATHCONV=1 E2E_VITE_HOT_FILE=/var/www/html/storage/framework/nincs-hot docker compose -f compose.yaml -f compose.e2e.yaml up -d --no-deps app-e2e
```

Ellenőrzés: `curl -s http://127.0.0.1:8090/login` kimenetében `/build/assets/...` hivatkozások vannak, `5173` nincs. A Playwright a módot magától felismeri ugyanerről az oldalról. Build módban a tesztzár mellett a build-zárat is tartja, így futás közben nem cserélődik ki a build. A két füstpróba a külső kérések őrét is használja (`tests/e2e/support/external-guard.ts`): minden nem helyi kérést megszakít, build módban a `:5173`-ra menőt is, és a próba végén üres listát vár.

Vissza dev módba: a változó nélkül hozd létre újra az `app-e2e`-t (PowerShellben előtte `Remove-Item Env:E2E_VITE_HOT_FILE`):

```sh
docker compose -f compose.yaml -f compose.e2e.yaml up -d --no-deps app-e2e
```

- **Tesztzár.** A Playwright a futás teljes ideje alatt tartja a Pest-tel közös zárat (`/tmp/foglalo-test.lock` az `app` konténerben, `tests/e2e/support/global-setup.ts`), különben egy közben induló Pest-futás letörölné az adatait. Ha éppen Pest fut, megvárja. Megszakításkor a zár magától felszabadul.
- **Próbaadat.** Minden próba elején a `foglalo:e2e-prepare <forgatókönyv>` újraépíti a `foglalo_test`-et, és betölti a kitalált adatokat (`database/seeders/E2e/`). A parancs más adatbázison nem fut. Kézi böngészős próbához is használható; a kimenete JSON a futásonként véletlen jelszavakkal és a tabletek párosítókódjával. Egy későbbi Pest-futás ezt az adatot törli. A forgatókönyvek a mai naphoz igazodnak: az `Atvetel04` (a gazdi- és levélpróbák, a `meretek` és a `lemondas`) este kb. 21:30 és éjfél között, a `WaitingRoom` 23:55 és éjfél között nem futtatható. A teljes sort ezen kívül futtasd.

  ```sh
  docker compose -f compose.yaml -f compose.e2e.yaml exec app-e2e php artisan foglalo:e2e-prepare WaitingRoom
  ```

- **Levelek.** Az E2E-példány levelei azonnal a Mailpitbe mennek (http://127.0.0.1:8025), a linkjeik a nyilvános E2E-bejáratra mutatnak (http://127.0.0.1:8091). A próbák a `tests/e2e/support/mailpit.ts` segédjével csak címzett szerint olvassák őket, és soha nem törölnek; az `Atvetel04` forgatókönyv címeiben futásonként egyedi `runId` van.
- **Előnézet.** Az `/elonezet` oldalak az E2E-példányon is elérhetők (`APP_ENV=e2e`), így a böngészős próba a fejlesztői adatbázis nélkül nézheti őket.
- **Kijelző.** Egy hívás itt 1 percig látszik (`CALL_VISIBLE_MINUTES`), hogy a lejárat óraállítás nélkül is kipróbálható legyen. A pontos határokat a Pest igazolja.
- **A váróterem próbája** (`tests/e2e/waiting-room.spec.ts`, ATVETEL 05). Külön böngészőkörnyezetben fut a gazdi, a QR-kódos gazdi, a két munkatárs, a két tablet és az admin. Lépései:
  - érkezés;
  - dupla koppintás a sorszámkiadón;
  - egyidejű behívás;
  - az A–E sorozat és a lejárat;
  - kapcsolatvesztés;
  - eszközhatárok és visszavonás.

  A lejárat miatt kb. 3 percig tart. A kijelzőről készült képek a `.impeccable/review/atvetel-05/` mappába kerülnek. Csak ez a próba: `npx playwright test tests/e2e/waiting-room.spec.ts`.
- **Az ATVETEL 04 próbái** (`tests/e2e/atvetel04/`, `Atvetel04` forgatókönyv): a gazdi három keresési útja, a levelek és az érkezés mobilnézetben a nyilvános bejáraton; a napi nézet és az admin 1024 × 768-on a belsőn (`staff.spec.ts`). Csak ezek: `npx playwright test tests/e2e/atvetel04`. Kb. 4 perc.
- **A kiesési próbák** (`tests/e2e/kiesesek.spec.ts`, ATVETEL 06): internet nélkül, leállított Reverbbel és elérhetetlen szerverrel. **Ezek valóban leállítanak E2E-konténert** (`reverb-e2e`, `web-e2e`, `app-e2e`), és az internet nélküli próbához az `app-e2e`-t és a `reverb-e2e`-t újra létrehozzák a `compose.e2e-offline.yaml` felülírással, amely elvágja a külső névfeloldást. A segéd (`tests/e2e/support/stack.ts`) csak E2E-konténert fogad el, a fejlesztői konténerekhez nem nyúl. A tesztzár alatt fut, és a végén mindent visszaállít, a build módot is. Build módban futtasd. Csak ez: `npx playwright test tests/e2e/kiesesek.spec.ts`. Ha a futás megszakad, indítsd vissza kézzel, ugyanazzal a build móddal (a fenti „Build mód” `up -d` parancsa, de `app-e2e reverb-e2e web-e2e`-vel), és ellenőrizd: `docker compose -f compose.yaml -f compose.e2e.yaml ps`. A kiesések kezelése élesben: `docs/UZEMELTETES.md`, „Kiesési eljárás”.
- **Kimenet.** Minden futás saját mappába ír (`test-results/<időbélyeg>/`: trace és hibakép, csak hibánál), így egy közben induló másik futás nem törli. A régi mappák kézzel törölhetők. Saját mappa: `--output=<mappa>`.
- **Sütik.** A böngésző a `127.0.0.1` sütijeit portfüggetlenül kezeli. A munkamenet-süti külön nevű, de a tablet eszközsütije közös. Kézi próbához ezért használj külön böngészőprofilt vagy privát ablakot.
- **Leállítás:** `docker compose -f compose.yaml -f compose.e2e.yaml stop app-e2e reverb-e2e web-e2e`. A sima `docker compose up -d` ezekre „orphan” figyelmeztetést írhat. Ez nem hiba; a `--remove-orphans` kapcsoló törölné őket.

## Demó Railway-en

Bemutatópéldány a klinikának: mind az öt felület egy domainen, jelszó nélkül, kitalált adattal. Közös felhasználónév és jelszó csak a Mailpit előtt van, mert ott a jelszó-visszaállító levelek is olvashatók; nyitott Mailpittel bárki átvehetné a demó fiókjait. A munkatársi oldalakat a saját belépés, a tableteket a párosítás védi, a keresők elől `X-Robots-Tag: noindex` rejti. Valódi e-mail nem megy ki, a levelek a demó saját Mailpitjébe kerülnek. A klinikának szóló leírás: [docs/BEMUTATO.md](docs/BEMUTATO.md). Az éles rendszer később külön, tiszta telepítés lesz, nem ennek az átalakítása.

Miben tér el a demó az éles beállítástól? Csak a demó változóiban (`.env.demo.example`), az éles alapértékek nem változnak:
- `APP_ENV=demo`: ezzel fut a telepítő és a visszaállítás, és csak ekkor ütemeződik a 03:00-s visszaállítás;
- `INTERNAL_NETWORKS=0.0.0.0/0,::/0`: minden kérés belső (a munkatársi oldalakat a belépés, a tableteket a párosítás védi);
- `RATE_LIMIT_PUBLIC_BOOKING_DAILY=200`: a munkatársak egy irodai IP-ről próbálnak;
- a saját Caddyfile (`docker/demo/Caddyfile`): egy bejárat, a Mailpit a `/mailpit/` alatt, jelszóval.

**Fájlok:**

| Fájl | Mire |
| --- | --- |
| `docker/demo/Dockerfile` | Produkciós kép: kód, `vendor` (`--no-dev`), `public/build`. A `DEMO_SERVICE` build-argumentum választ: `app` (PHP-FPM) vagy `web` (Caddy). |
| `docker/demo/Caddyfile` | `/app/*` → Reverb, `/mailpit*` → Mailpit (jelszóval), minden más → PHP-FPM; `X-Robots-Tag: noindex`. A port a `PORT` változóból jön. |
| `compose.demo.yaml` | A helyi elfogadó példány (`foglalo-demo`), a Railway-jel azonos képekkel és változókkal. |
| `.env.demo.example` | A változók listája. Helyben `.env.demo` néven (gitignore-olt) töltsd ki, Railway-en ugyanezek a nevek. |
| `tests/demo/forgatokonyv.spec.ts` | A bemutató forgatókönyve Playwrighttal, a Mailpit jelszavával (`playwright.demo.config.ts`). |

**Parancsok:**
- `php artisan foglalo:demo-install`: csak demó módban és csak üres adatbázison fut. Migrál, betölti a `DemoSeeder` adatait, és véletlen jelszót ad 1 adminnak (`admin@example.test`) meg a két kitalált orvosnak (`minta.anna@example.test`, `proba.peter@example.test`). A jelszavakat **egyszer** írja ki. Ha már van fiók, nem fut le.
- `php artisan foglalo:demo-reset`: éjjel 03:00-kor (Europe/Budapest) magától fut, kézzel is indítható. Megmaradnak a fiókok a jelszavakkal, a munkatársi profilok és a párosított eszközök. Alapállapotra áll a foglalás, a jegy, a levél (a Mailpit is), a beosztás és a szolgáltatáslista. Demó mód nélkül nem fut.

### Helyi elfogadó példány (`foglalo-demo`)

Saját projektnév, saját volume (`foglalo-demo_pgdata`), csak a `127.0.0.1:8180`. A fejlesztői `foglalo` projekthez nem nyúl. Minden parancs `-f compose.demo.yaml --env-file .env.demo` kapcsolóval fut. Az `--env-file` nélkül a compose hibával leáll, és nem olvassa a fejlesztői `.env`-et. Git Bashben a `run` és az `exec` elé `MSYS_NO_PATHCONV=1` kell.

1. `.env.demo`: másold a `.env.demo.example`-t, és töltsd ki az üres sorokat. Ezek az `APP_KEY`, a `DB_PASSWORD`, a három `REVERB_*`, a `DEMO_AUTH_USER` és a `DEMO_AUTH_HASH`. A képzés módja a fájl megjegyzéseiben áll. A hash:
   ```sh
   docker run --rm caddy:2.11-alpine caddy hash-password --plaintext '<a Mailpit jelszava>'
   ```
   A hash egyszeres idézőjelbe kerül: `DEMO_AUTH_HASH='$2a$14$…'`. A jelszót és a telepítő kimenetét tartsd a `.env.demo`-ban vagy más helyi, nem verziókezelt helyen.
2. Indítás és telepítés:
   ```sh
   docker compose -f compose.demo.yaml --env-file .env.demo build app web
   docker compose -f compose.demo.yaml --env-file .env.demo up -d
   docker compose -f compose.demo.yaml --env-file .env.demo exec app php artisan foglalo:demo-install
   ```
   A `queue` és a `reverb` a telepítés előtt újraindulhat („relation … does not exist”), ez a migráció után magától megszűnik.
3. Címek:
   - http://127.0.0.1:8180: minden felület (a `/` a gazdi foglalója, a `/login` a munkatársaké);
   - http://127.0.0.1:8180/mailpit/: a levelek.
   
   Jelszót csak a Mailpit kér. Külön Mailpit-port nincs.
4. A forgatókönyv gépi próbája a hoston (a jelszavak környezeti változóban, nem fájlban):
   ```sh
   DEMO_AUTH_USER=demo DEMO_AUTH_PASSWORD=… DEMO_ADMIN_PASSWORD=… DEMO_DOCTOR_PASSWORD=… \
     npx playwright test --config playwright.demo.config.ts
   ```
   A `DEMO_URL` alapból http://127.0.0.1:8180. A próba kitalált foglalást ír, és **újrapárosítja a két tabletet**: utána a rendelő tabletjeit újra kell párosítani.
5. Kézi visszaállítás: `docker compose -f compose.demo.yaml --env-file .env.demo exec app php artisan foglalo:demo-reset`.
6. Kódváltozás után: a 2. pont `build` és `up -d` parancsa, majd `exec app php artisan migrate --force`.
7. Leállítás: `docker compose -f compose.demo.yaml --env-file .env.demo stop`. Az adat megmarad.
8. Törlés, **név szerint, soha `down -v`**:
   ```sh
   docker compose -f compose.demo.yaml --env-file .env.demo rm -sf
   docker volume rm foglalo-demo_pgdata
   docker network rm foglalo-demo_default
   docker image rm foglalo-demo-app:latest foglalo-demo-web:latest
   ```

### Railway

A Railway nem olvas Compose-fájlt: minden szolgáltatást külön kell felvenni. A neveknek pontosan egyezniük kell, mert a belső címek `<név>.railway.internal` alakúak. Az alábbiak a Railway dokumentációján és a helyi próbán alapulnak. Ami Railway-en még nem futott, az a lenti „Első telepítéskor ellenőrizd” listában szerepel.

1. **Projekt.** Új projekt, régió: EU West. Forrás: a privát GitHub-repó (`foglalo`) `main` ága. Push után minden szolgáltatás magától újraépül.
   GitHub nélkül (így készült az első demó, 2026-12-16): a kódszolgáltatások forrása CLI-feltöltés. A `railway up` csak a `.gitignore`-t nézi, a `.dockerignore`-t nem: a teljes mappa 350 MB fölött van (`node_modules`, teszteredmények), és 413-mal elutasítja. Ezért a `.dockerignore` szerint szűrt forrás megy fel (kb. 5 MB, dokumentáció és titok nélkül):
   ```sh
   printf 'FROM scratch\nCOPY . /\n' | docker build -q -f - -o type=local,dest=<ideiglenes mappa> .
   railway up <ideiglenes mappa> --path-as-root --service app --detach   # ugyanígy: web, reverb, queue, scheduler
   ```
   Ilyenkor a szolgáltatásnál a Dockerfile útja a beállításokban áll (Settings › Build › Dockerfile Path: `docker/demo/Dockerfile`), és kódváltozás után a feltöltést meg kell ismételni. A régiót szolgáltatásonként kell EU Westre állítani, a `db` volume-ját pedig utána felvenni, mert a volume a létrehozáskori régióban marad.
2. **Szolgáltatások.**

   | Név | Forrás | Build (szolgáltatásváltozó) | Indítóparancs | Volume |
   | --- | --- | --- | --- | --- |
   | `app` | GitHub-repó | `RAILWAY_DOCKERFILE_PATH=docker/demo/Dockerfile`, `DEMO_SERVICE=app` | a kép alapértéke (php-fpm); pre-deploy: `php artisan migrate --force` | – |
   | `queue` | GitHub-repó | mint az `app` | `php artisan queue:work --sleep=3` | – |
   | `scheduler` | GitHub-repó | mint az `app` | `php artisan schedule:work` | – |
   | `reverb` | GitHub-repó | mint az `app` | `php artisan reverb:start --host=[::] --port=8080` | – |
   | `web` | GitHub-repó | `RAILWAY_DOCKERFILE_PATH=docker/demo/Dockerfile`, `DEMO_SERVICE=web` | a kép alapértéke (Caddy) | – |
   | `db` | Docker-kép: `postgres:18-alpine` | – | – | csatolási pont: `/var/lib/postgresql` |
   | `mailpit` | Docker-kép: `axllent/mailpit:v1.35` | – | – | – (a levelek a visszaállításig kellenek) |

   Publikus domaint csak a `web` kap. A többi szolgáltatás csak a belső hálózaton érhető el.
3. **Változók.** Csak a nevek és a forma, értékek nélkül; a mintát a `.env.demo.example` adja. A titkokat helyben generáld, ugyanúgy, mint a `.env.demo`-ét.
   - **Közös változók** (Shared Variables, az `app`, `queue`, `scheduler`, `reverb` és `web` kapja): a `.env.demo.example` összes sora, Railway-értékekkel:
     - `APP_URL=https://<generált név>.up.railway.app`;
     - `DB_HOST=db.railway.internal`;
     - `MAIL_HOST=mailpit.railway.internal`;
     - `MAILPIT_API_URL=http://mailpit.railway.internal:8025/mailpit`;
     - `REVERB_HOST=reverb.railway.internal`;
     - `SESSION_SECURE_COOKIE=true`;
     - a proxyváltozók eleinte üresen (8. lépés).
   - **Build:** mind az öt kódszolgáltatás kapja meg a `VITE_REVERB_APP_KEY=${{shared.REVERB_APP_KEY}}` változót. A böngésző JS-e ebből készül, és az `app` és a `web` buildjének egyeznie kell. Helyben ellenőrizve: két külön build `public/build`-je bájtra azonos.
   - **`web`:**
     - `PORT=8080`;
     - `PHP_FPM_UPSTREAM=app.railway.internal:9000`;
     - `REVERB_UPSTREAM=reverb.railway.internal:8080`;
     - `MAILPIT_UPSTREAM=mailpit.railway.internal:8025`.
   - **`db`:**
     - `POSTGRES_DB=foglalo_demo`;
     - `POSTGRES_USER=foglalo_demo`;
     - `POSTGRES_PASSWORD=${{shared.DB_PASSWORD}}`;
     - `POSTGRES_INITDB_ARGS=--locale-provider=icu --icu-locale=hu-HU`.
   - **`mailpit`:** `MP_WEBROOT=/mailpit/`.
4. **Domain.** A `web` › Settings › Networking › Generate Domain, célport: 8080. Az így kapott címet írd az `APP_URL`-be.
5. **Mailpit-jelszó.** A hash helyben készül (lásd fent, `caddy hash-password`). A `DEMO_AUTH_HASH` Railway-en idézőjel nélkül, a `$2a$14$…` értékkel kerül be. A jelszót a klinikának külön csatornán add át, ne a leírásban.
6. **Telepítés.** Amikor minden szolgáltatás fut:
   ```sh
   railway ssh --service app
   php artisan foglalo:demo-install
   ```
   A kiírt három jelszót mentsd el. Ha a `queue` vagy a `reverb` a telepítés előtt leállt („Crashed”), indítsd újra a Railway felületén (Restart).
7. **Ellenőrzés.**
   - Jelszó nélkül a `/login` 200, a `/mailpit/` 401: `curl -s -o /dev/null -w '%{http_code}\n' https://<domain>/mailpit/`.
   - A böngészőben az öt felület működik, a Mailpit a jelszóval nyílik.
   - A forgatókönyv: `DEMO_URL=https://<domain> … npx playwright test --config playwright.demo.config.ts` (lásd fent, a változókkal).
8. **Valódi kliens-IP (kötelező).** Beállítás nélkül minden látogató a Railway peremproxyjának címe, így a napi foglalási plafon az egész internetre együtt számít.
   1. Küldj néhány kérést (lásd 7.). A `web` naplójában minden kérés egy JSON-sor. Nézd meg a `request.remote_ip` mezőt (a peremproxy címe) és a `request.headers` alatt az `X-Forwarded-For` és az `X-Real-Ip` fejlécet.
   2. Ha a `remote_ip` több kérésnél is ugyanabba a szűk tartományba esik, ez a tartomány kerül ugyanazzal az értékkel a `CADDY_TRUSTED_PROXIES`-be (szóközzel elválasztva) és a `TRUSTED_PROXIES`-be (vesszővel elválasztva). **`0.0.0.0/0` tilos**, mert akkor a kliens által küldött hamis fejléc számítana.
   3. Újratelepítés (Redeploy) után ellenőrizd:
      - a `request.client_ip` a saját nyilvános címed;
      - `curl -H 'X-Forwarded-For: 203.0.113.9' …` mellett is a saját címed látszik;
      - wifiről és mobilnetről két külön cím látszik;
      - a Laravel oldalán ugyanez: a munkamenetek IP-je (`select ip_address, last_activity from sessions order by last_activity desc limit 5;` a `db`-n).
   4. Ha a Railway nem küld `X-Forwarded-For` fejlécet (csak `X-Real-Ip`-t), a Laravel nem látja a kliens címét. Ezt jelezd, mert ilyenkor kódváltozás kell.
   5. **Mért érték (2026-12-16, `ams1` perem):** a `remote_ip` a `100.64.0.0/10` belső tartományból jön. Az `X-Forwarded-For` alakja `<kliens>, <peremcsomópont>`, a peremcsomópont a `152.233.12.0/23` tartományból (CDN77/Datacamp, RIPE). A Railway a kliens által küldött `X-Forwarded-For`-t és `X-Real-Ip`-t eldobja, és maga írja be. Beállítva: `CADDY_TRUSTED_PROXIES=100.64.0.0/10 152.233.12.0/23`, `TRUSTED_PROXIES=100.64.0.0/10,152.233.12.0/23`. Utána a hamis fejléc mellett is a saját cím látszik a Caddynál és a `sessions` táblában. Beállítás nélkül a Laravel `http://` címmel írja ki a JS-t és a CSS-t, és a böngésző vegyes tartalomként letiltja. Ha a perem másik tartományból érkezik (más régió, Railway-változás), a `client_ip` a peremcsomópont címe lesz: ilyenkor a naplóból újra kell mérni.
9. **Leállítás és törlés.** Szüneteltetés: szolgáltatásonként „Remove deployment” (a volume megmarad). Végleges törlés: Project Settings › Delete Project. Ez a `db` volume-ját is törli, és a demó adatai elvesznek.

**Első telepítéskor ellenőrizd** (helyben nem próbálható). 2026-12-16-án mind teljesült: a build-argumentumok megérkeztek, a pre-deploy migráció lefutott, a Caddy a `:8080`-on figyelt, és a forgatókönyv a WebSocket-lépéssel együtt zöld volt. A proxyról lásd a 8.5. pontot. A `db` újraindítás után is megtartotta az adatot (3 fiók, 4 foglalás).
- A szolgáltatásváltozók build-argumentumként érkeznek. Ha a `web` buildje PHP-FPM-képet ad, vagy a build „VITE_REVERB_APP_KEY … üres” hibával áll le, akkor nem.
- A belső hálózat: új környezetben IPv4 és IPv6, régiben csak IPv6. A PHP-FPM, a Reverb (`--host=[::]`), a PostgreSQL és a Mailpit helyben IPv6-on is válaszolt, egy kettős veremű Docker-hálózaton.
- A `db` volume: a `postgres:18` kép a `/var/lib/postgresql/18/docker` alá ír, ezért a csatolási pont `/var/lib/postgresql`. Az újraindítás után az adat megvan-e?
- A `PORT` és a célport: a `web` naplójának első sorai között a Caddy a `:8080`-on figyel.
- A WebSocket: a kijelző a behívásra azonnal frissül-e, és a forgatókönyv utolsó lépése zöld-e. Helyben felépült.
- A pre-deploy parancs (`migrate --force`) eléri-e a `db`-t.
- A peremproxy címtartománya és fejlécei (8. lépés).

## Laravel Boost MCP

A projektgyökér `.mcp.json` fájlja a `laravel-boost` szervert a futó `app` konténerben indítja (`docker compose exec -T app php artisan boost:mcp`), ezért előtte `docker compose up -d` kell.

Az irányelvek és skillek frissítése:

```sh
docker compose exec app php artisan boost:install --guidelines --skills --no-interaction
```

A `--mcp` kapcsolót ne használd, mert hosti `php`-ra írná át a `.mcp.json`-t. A Docker-szabály a `.ai/guidelines/docker.md`-ben van, a Boost ebből fűzi a CLAUDE.md végére.
