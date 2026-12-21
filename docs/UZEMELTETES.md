# Üzemeltetés

## Nyilvános és belső útvonalak

A KOVETELMENYEK 2. része szerint az internetes bejáraton a munkatársi, admin-, párosítási, sorszámkiadó és kijelzőútvonalak nem érhetők el. A gazdi felülete kívülről is működik. A rendszer ezért két bejáratot kínál, és két egymástól független rétegben szűr.

### Két bejárat (Caddy, `docker/caddy/Caddyfile`)

| Bejárat | Konténerport | Helyi fejlesztés | Mit szolgál ki |
|---|---|---|---|
| Belső | `:80` | http://127.0.0.1:8080 | Mindent: személyzet, admin, a két tablet és a gazdi oldalai is |
| Nyilvános | `:8081` | http://127.0.0.1:8081 | Csak az alábbi nyilvános útvonalakat; minden más: 404 „Az oldal nem található.” |

Fejlesztéskor mindkét bejárat csak a saját gépről érhető el (`127.0.0.1`). A belső hálózati tabletekhez lásd lent a `compose.lan.yaml` leírását.

### Nyilvános útvonalak

Ezek kívülről is elérhetők. A Caddy nyilvános blokkja csak ezeket engedi tovább. A Laravelben a `routes/web.php` nyilvános csoportja tartalmazza őket; a Fortify jelszó-beállító útvonalai útvonalnév szerint kapnak kivételt (`EnsureInternalNetwork::PUBLIC_ROUTES`).

| Útvonal | Mire való | Állapot |
|---|---|---|
| `/` | Gazdi kezdőoldal, regisztráció nélkül | kész |
| `GET /foglalas/tipus`, `/foglalas/tipus/munkatars`, `/foglalas/munkatars`, `/foglalas/munkatars/szolgaltatas`, `/foglalas/legkorabbi` | A három keresési út katalóguslépései („Vizittípus szerint”, „Munkatárs szerint”, „Legkorábbi időpont”) | kész (ATVETEL 04) |
| `GET /foglalas/legkorabbi/talalat`, `GET /foglalas/idopont` | Legkorábbi találat és időpontválasztás (csak közzétett naptár) | kész (ATVETEL 04) |
| `GET`, `POST /foglalas/adatok`; `GET /foglalas/osszesites`; `GET /foglalas/eredmeny` | Adatlap, összesítő, eredmény (a munkamenetből; más böngésző nem látja a kódot) | kész (ATVETEL 04) |
| `POST /foglalasok` | Foglalás beküldése (csak a beküldési kulcs; újratöltés és dupla kattintás nem foglal kétszer) | kész (ATVETEL 04) |
| `GET`, `POST /erkezes/{public_id}?v=&s=` | E-mailes „Megérkeztem” link: a GET semmit nem ír, a POST érkeztet (ismételten is egyszer) | kész (ATVETEL 04) |
| `GET`, `POST /lemondas/{public_id}?v=&s=` | E-mailes lemondási, függő kérelemnél visszavonási link: a GET semmit nem ír, a POST a kezdésig lemond (ismételten is egyszer) | kész (demó-visszajelzés 05) |
| `GET /erkezes` | Az ajtómatrica QR-belépője: „Van időpontom” / „Nincs időpontom” | kész (ATVETEL 05) |
| `GET`, `POST /erkezes/idoponttal` | QR-érkezés behívókóddal és kisállatnévvel (10 sikertelen próba 10 percen belül IP-címenként, utána várni kell) | kész (ATVETEL 04) |
| `GET`, `POST /erkezes/kodkeres` | Kódkérés időpont nélkül a gazdi telefonján (panasz, opcionális faj; telefononként egy aktív jegy, IP-címenként 5 új kód 10 percenként) | kész (ATVETEL 05) |
| `GET /erkezes/allapot` | A telefon saját jegyének várakozási becslése | kész (ATVETEL 05) |
| `GET /reset-password/{token}`, `POST /reset-password` | Jelszó beállítása a meghívó- vagy jelszólevél linkjéről (Fortify `password.reset`, `password.update`) | kész |
| `/build/*`, `/images/*`, `/favicon.ico`, `/favicon.svg`, `/apple-touch-icon.png`, `/robots.txt` | Statikus fájlok (a levelek képei is) | kész |

### Belső útvonalak

Ezek csak a rendelő hálózatából érhetők el. Máshonnan 404 a válasz, hogy a létezésük se derüljön ki.

| Útvonal | Mire való |
|---|---|
| `/login`, `/forgot-password`, `/two-factor-challenge`, `/user/*` | Személyzeti bejelentkezés és jelszólink kérése (Fortify) |
| `/nap`, `/vizitek/*`, `/dashboard` | Munkatársi napi nézet és vizitek |
| `POST /vizitek/{public_id}/{művelet}` | Vizitműveletek: elfogadás, elutasítás, lemondás, érkeztetés, „Nem jelent meg”, átfoglalás (`AppointmentPolicy`; más orvos vizitjére 404) |
| `GET /vizitek/{public_id}/atfoglalas`, `POST /nap/foglalasok` | Átfoglalás szabad kezdései és kézi foglalás a napi nézetből |
| `/admin/*` | Admin felület (fiókok, eszközök, ajtómatrica, később a többi) |
| `/admin/osszesites` | Össznézet: nap és hét, munkatárs- és állapotszűrő (`?allapot=pending`: függő kérelmek; jog: `overview.view`) |
| `/admin/levelhibak*` | Levélhibák: sikertelen foglalási levelek, újraküldés, címjavítás (jog: `mail-failures.manage`) |
| `/admin/szolgaltatasok*` | Szolgáltatásmenü: kategória, almenü, szolgáltatás, sorrend, archiválás (`admin.services.*`, `admin.categories.*`; jog: `catalog.manage`) |
| `/admin/beosztas*` | Beosztás: nyitvatartás, heti műszakminta, hétváltás, kivételek, szünetek, sávok, közzététel (`admin.schedule.*`; jog: `schedule.manage`) |
| `/settings/*` | Saját profil és biztonság |
| `/sorszam`, `/sorszam/allapot`, `/sorszam/parositas` | Sorszámkiadó tablet: kódkiadás (`POST /sorszam`), a kódkiadás állapota és a párosítás |
| `/kijelzo`, `/kijelzo/allapot`, `/kijelzo/parositas` | Behívókijelző és párosítása |
| `/jegyek/{jegy}/{művelet}` | A várólista műveletei: behívás, ismétlés, visszatétel, az ellátás kezdete és vége, érvénytelenítés (jog: `waiting-room.manage`) |
| `/varoterem/kodkiadas` | A kódkiadás kézi szüneteltetése (jog: `waiting-room.manage`) |
| `/broadcasting/auth` | Élő jelzés: privát csatorna engedélye (Laravel, `routes/channels.php`) |
| `/app/*` | Élő jelzés: WebSocket a Reverbhez (a Caddy belső blokkja adja át a `reverb:8080`-nak, a nyilvános blokk nem) |
| `/up` | Állapotellenőrzés; a nyilvános bejárat nem engedi tovább |

A belső útvonalakon a szokásos szabályok is érvényesek: bejelentkezés és szerepkör, illetve a tableteknél az eszközjog (`device:kiosk`, `device:display`).

### A két védelmi réteg

1. **Caddy, nyilvános blokk:** csak a nyilvános útvonalakat adja tovább. Minden kérésre ráteszi az `X-Foglalo-Public-Entrance` jelölő fejlécet.
2. **Laravel, `App\Http\Middleware\EnsureInternalNetwork`:** a web csoport minden útvonalán fut, tehát alapból minden útvonal belső. Csak a `routes/web.php` nyilvános csoportja kap kivételt. A szűrő a hitelesítés előtt fut, így kívülről a bejelentkezési átirányítás sem árulja el az útvonalat. Egy kérés akkor számít belsőnek, ha:
   - nincs rajta a nyilvános bejárat jelölése, **és**
   - a kliens címe benne van az `INTERNAL_NETWORKS` listában (`.env`, CIDR, vesszővel; alapból `127.0.0.0/8,::1/128,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16`).

A jelölő fejléc azért kell, mert Docker mögött (és egy esetleges alagút mögött) a Laravel nem a valódi kliens címét látja. Docker Desktopon például minden kérés a hálózati átjáró címéről (pl. `172.18.0.1`) érkezik, ami magáncím. A jelölés nélkül egy rosszul beállított nyilvános blokk mögött minden kérés belsőnek látszana.

**Kliens-IP és proxy:** a Caddy a `php_fastcgi`-vel adja át a kérést. A `REMOTE_ADDR` mindig a Caddyhoz közvetlenül kapcsolódó gép címe, a fejléc ezt nem írja át. A Caddy az `X-Forwarded-For` és `X-Forwarded-Proto` fejlécet csak a `CADDY_TRUSTED_PROXIES` listán szereplő forrástól fogadja el. Mástól felülírja a valódi címmel és sémával. Két beállítás tartozik ide (`.env`), alapból mindkettő üres, vagyis senki nem hamisíthatja a kliens címét:

- `CADDY_TRUSTED_PROXIES` (`docker/caddy/Caddyfile`, a `compose.yaml` adja át a `web`-nek): CIDR, **szóközzel** elválasztva.
- `TRUSTED_PROXIES` (`config/trustedproxy.php`, Laravel): ugyanaz a CIDR, **vesszővel** elválasztva.

Ha a Caddy elé alagút vagy másik fordított proxy kerül, annak a címét mindkét sorba be kell írni, majd `docker compose up -d web` és `docker compose restart app`. Ha csak a `TRUSTED_PROXIES` van kitöltve, a Laravel a proxy címét és `http`-t lát. Ilyenkor a nyilvános kéréskorlátok minden gazdira együtt vonatkoznak, és HTTPS mögött `http://` linkek keletkezhetnek. Ha csak a `CADDY_TRUSTED_PROXIES`, ugyanez a helyzet. A belső hálózat jelölő fejlécét ez nem érinti.

Mért viselkedés az E2E-példányon (`curl`, a Docker-átjáró `172.18.0.1`, belső bejárat):

| Beállítás | Hamis `X-Forwarded-For: 8.8.8.8` → `/login` | `X-Forwarded-For: 192.168.50.7`, `X-Forwarded-Proto: https` → `/nap` |
|---|---|---|
| Alap (mindkettő üres) | 200, a valódi cím számít | `302 http://…/login` |
| Csak `TRUSTED_PROXIES` (régi beállítás) | 200, a Caddy felülírta a fejlécet | `302 http://…/login` |
| Mindkettő tartalmazza a proxyt | 404, a fejléc címe számít (külső) | `302 https://…/login` |
| Mindkettő csak egy másik hálózatot | 200, a valódi cím számít | `302 http://…/login` |

**A belső hosztnév nem védelem.** A `Host` fejlécet a kliens szabadon küldheti, ezért a Laravel nem ez alapján dönt. Élesben a belső site-blokkot a Caddy csak a rendelő hálózati interfészén (vagy az internet felé nem nyitott porton) szolgálja ki. A nyilvános blokk kapja a nyilvános domaint, HTTPS-sel.

### Új nyilvános útvonal felvétele

Két helyen kell felvenni, különben kívülről 404 marad:

1. `routes/web.php`: a `Route::withoutMiddleware(EnsureInternalNetwork::class)` csoportba (csomag által regisztrált útvonalnál a nevét az `EnsureInternalNetwork::PUBLIC_ROUTES` listába);
2. `docker/caddy/Caddyfile`: a nyilvános blokk `@public` listájába, majd `docker compose restart web`.

Ellenőrzés: `docker compose exec web caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile`, a tesztsor `tests/Feature/InternalNetworkTest.php` fájlja, végül `curl` mindkét bejáratra.

### Tabletek a belső hálózaton (`compose.lan.yaml`)

Az alap `compose.yaml` minden portot csak a `127.0.0.1`-re köt. A két tablet a rendelő hálózatáról éri el a gépet, ezért a belső bejáratot a gép LAN-címén is ki kell ajánlani. Ez külön felülírás, a nyilvános bejárat (8081) itt sem nyílik meg:

```sh
# a gép címe a rendelő hálózatán, pl. 192.168.10.5
LAN_BIND_IP=192.168.10.5 docker compose -f compose.yaml -f compose.lan.yaml up -d web
# vissza a csak helyi kötéshez
docker compose up -d web
```

- A tabletek címe: `http://<LAN-cím>:8080/sorszam` és `http://<LAN-cím>:8080/kijelzo`. Az `INTERNAL_NETWORKS` listában szerepelnie kell a tabletek alhálózatának. Docker Desktopon a kérések az átjáró címéről érkeznek, ami az alapértékkel belsőnek számít. Ezért Docker Desktopon az `INTERNAL_NETWORKS`-t ne szűkítsd, mert mindenkit kizárna: ott a határ a `LAN_BIND_IP` portkötése.
- Windowson a tűzfalon engedélyezni kell a 8080-as bejövő portot a helyi hálózat felé.
- A futó Vite-fejlesztőszerver (`public/hot`) a `127.0.0.1:5173`-ra irányítja a böngészőt, ezt a tablet és a gazdi telefonja nem éri el: üres lapot kap. A sima `docker compose up -d` (például áramszünet vagy visszaállítás után) a `vite`-ot is elindítja, és az újra megírja a `public/hot`-ot. **Élesben és tabletes próbánál** ezért:
  1. a `.env`-be: `VITE_HOT_FILE=/var/www/html/storage/framework/nincs-hot`. Ez nem létező fájl, így a Laravel a `public/hot`-ot figyelmen kívül hagyja, és mindig a `public/build`-et szolgálja ki;
  2. `docker compose exec vite npm run build`, és minden kódfrissítés után újra.

  Ellenőrzés: `curl -s http://127.0.0.1:8080/login` kimenetében `/build/assets/...` van, `5173` nincs. Fejlesztéskor a sor üres marad, a munkamenet nem változik.

### Párosítás és a hozzáférés visszavonása (röviden)

- Párosítás: Admin › Eszközök › „Párosítás indítása” a kívánt profilnál. A kód 10 percig érvényes, egyszer használható, és csak egyszer látszik. A tablet a saját nem párosított képernyőjén (`/sorszam` vagy `/kijelzo`) írja be. A tablet hosszú életű, `httpOnly` sütit kap, újraindítás után is a saját nézetében indul. Ha a böngészőben személyzeti bejelentkezés volt, a párosítás kijelentkezteti.
- Visszavonás: Admin › Eszközök › „Hozzáférés visszavonása”. A tablet a következő kérésénél 401-et kap, és a nem párosított képernyőre vált; a régi sütivel sem kap új adatot. Újra csak új párosítással használható.
  - Élő jelzés (Reverb): a visszavont eszköz új feliratkozása (`/broadcasting/auth`) 403-at kap, újracsatlakozás után sem iratkozhat fel. A visszavonás előtt nyitott kapcsolat a következő megszakadásig még megkapja a jelzéseket, de ezek csak verziószámot tartalmaznak (`{"version": …}`), adatot nem. Az adatot a tablet csak a lekérdezéssel kérhetné, az pedig 401.
- Az `APP_KEY` cseréje után a tablet sütije érvénytelen, a tableteket újra kell párosítani.
- A napló (`storage/logs`) a párosítást, az elutasított kódot és a visszavonást rögzíti. Csak azonosítók kerülnek bele, maga a kód és a token soha.

### Tudnivaló a személyzetnek szóló linkekről

A meghívó- és a jelszó-visszaállító levél linkje (`/reset-password/{token}`) bárhonnan megnyílik (felhasználói döntés, 2026-12-15), így a levél a nyilvános `APP_URL`-lel is működik. A jelszó beállítható otthonról is, de bejelentkezni továbbra is csak a rendelő hálózatáról lehet:

- belső bejáraton a sikeres mentés után a bejelentkezésre visz, a megszokott üzenettel;
- a nyilvános bejáraton a bejelentkezés 404 volna, ezért az oldalon marad, és ezt írja ki: „A jelszava be van állítva. Bejelentkezni a rendelő gépén tud.”

Új jelszólinket kérni (`/forgot-password`) csak a rendelő hálózatáról lehet.

## Váróterem

- **Útvonalak.**
  - Belső bejárat: a sorszámkiadó és a kijelző (`/sorszam*`, `/kijelzo*`), a várólista műveletei (`/jegyek/*`), a kódkiadás kapcsolója (`/varoterem/kodkiadas`), valamint a WebSocket (`/app/*`) és az engedélykérés (`/broadcasting/auth`). A felsorolás a fenti „Belső útvonalak” táblázatban van.
  - Nyilvános bejárat: csak a gazdi telefonos útjai (`/erkezes*`):
    - az ajtómatrica belépője (`/erkezes`);
    - a „Megérkeztem” link;
    - a QR-érkezés (`/erkezes/idoponttal`);
    - a kódkérés időpont nélkül (`/erkezes/kodkeres`);
    - a várakozási becslés (`/erkezes/allapot`).
  - A sorszámkiadó, a kijelző és a QR-kódkérés válaszában nincs név, e-mail-cím, állatnév és panasz. A QR-panaszt csak a személyzet látja, a várólistán.
- **A kódkiadás szüneteltetése.** Az Admin › Eszközök oldalon vagy a napi nézet várólistájának alján kapcsolható, opcionális üzenettel, minden munkatárs számára. Szünet alatt a sorszámkiadó „Most nem kérhető kód” üzenetet mutat, és a telefonos kódkérés sem ad kódot. A szünet a visszakapcsolásig marad, másnap reggel is. Nyitvatartáson kívül a beosztás szerint magától „Zárva” jelenik meg, a következő nyitással; ilyenkor a „Zárva” látszik akkor is, ha szünet is van. A sorszámkiadó 30 másodpercenként kérdezi le az állapotot.
- **Eszköz visszavonása.**
  - A visszavont tablet minden eszközvégponton 401-et kap, a csatorna-engedélyezésen (`/broadcasting/auth`) 403-at, és a nem párosított képernyőre vált:
    - a kijelző legfeljebb 5 másodpercen belül;
    - a sorszámkiadó a következő lekérdezésnél (30 s) vagy kódkérésnél.
  - A visszavonás után a kijelzőn nem marad kód. Újra csak új párosítással használható.
  - A sorszámkiadó nem olvashat jegylistát (`/kijelzo/allapot`: 403, `/nap`: bejelentkezés). A kijelző nem adhat ki jegyet (`POST /sorszam`: 403).
- **A nap végi lezárás.**
  - A `foglalo:varoterem-napzaras` parancsot az ütemező naponta 00:10-kor futtatja, budapesti idő szerint. Az előző napokon nyitva maradt jegyekkel ez történik:
    - a várakozó és a behívott jegy „Nap végén nyitva maradt” indokkal érvénytelen lesz;
    - az ellátás alatti jegy lezárul, a kapcsolt visszaigazolt vizit `completed` lesz;
    - a még meg nem érkezett (`reserved`) jegy érintetlen marad.
  - A parancs ismételhető, kézzel is futtatható: `docker compose exec app php artisan foglalo:varoterem-napzaras`. A napló csak azonosítókat és darabszámot tartalmaz. A kódok naponta újrakezdődnek, mert egy kód csak egy napon belül egyedi.
- **Reverb nélkül.**
  - Ha a `reverb` szolgáltatás nem fut, vagy nincs kulcs, a műveletek ugyanúgy sikerülnek, mert a jelzés hibája nem buktatja el a kérést.
  - A kijelző 5 másodpercenként lekérdez. A napi nézet a csatorna kiesésekor szintén 5 másodpercenként frissül.
  - Ha a szerver sem érhető el, a kijelző az „Újracsatlakozás…” feliratot mutatja kód nélkül, a napi nézet pedig „A nap és a várólista most rejtve” üzenetet. A kapcsolat visszatérésekor a valós állapot magától visszaáll.
  - Indítás: `docker compose up -d reverb`.
- **Próbaértékek** (`.env`, `config/clinic.php` `waiting_room`):
  - `CALL_VISIBLE_MINUTES` (10): meddig látszik egy hívás;
  - `KIOSK_RESET_SECONDS` (30): mikor tűnik el a kód a sorszámkiadóról;
  - `DISPLAY_HISTORY` (legfeljebb 3): hány korábbi hívás látszik;
  - `WAITING_ESTIMATE_FALLBACK_MIN` (15): a becslés alapértéke, amíg aznap nincs lezárt ellátás.

  Változtatás után futtasd: `docker compose restart app`.

## Foglalási szabályok

A szabályok a `.env` `BOOKING_*` soraiból jönnek (`config/clinic.php`, `booking`), adminfelület nincs. A horizont és az előzetes határ csak a gazdi online foglalására vonatkozik. A személyzet bármely jövőbeli, szabad kezdést foglalhat, horizont nélkül.

| Változó | Alapérték | Jelentés |
|---|---|---|
| `BOOKING_GRID_MINUTES` | 10 | A kezdési rács percben, a helyi éjfélhez igazítva. |
| `BOOKING_HORIZON_DAYS` | 30 | A gazdi ennyi naptári nappal előre foglalhat. |
| `BOOKING_AUTO_LEAD_MINUTES` | 60 | Automatikus jóváhagyásnál a kezdés legalább ennyi perccel a foglalás után van. |
| `BOOKING_MANUAL_DEADLINE_WEEKDAYS` | `1,2,3,4,5` | Kézi jóváhagyásnál az előjegyzési munkanapok (1 = hétfő … 7 = vasárnap). |
| `BOOKING_LOCK_TIMEOUT_MS` | 3000 | Ennyi ezredmásodpercig vár egy foglalás, ha közben más módosítja ugyanazt a beosztást. Utána: „Kérjük, próbálja újra!” |

- **Rács és rövid vizit (K1):** a 10 és a 30 perces vizit 10 percenként kezdődhet (16:00, 16:10 …). A rácsnál rövidebb, annak osztójaként megadott vizit a saját hosszával lép: az 5 perces vizit 16:00, 16:05, 16:10 … kezdéssel kérhető.
- **Horizont (K2):** a mai nap és utána 30 naptári nap, mindkét vég benne van. 2027. január 11-én az utolsó foglalható nap február 10.
- **Előzetes határ:** abszolút időkülönbség. 10:00-kor beküldve az első automatikus kezdés 11:00.
- **Kézi határidő (K4):** a kérelem az előző előjegyzési munkanapon, a vizit kezdési órájáig küldhető be. Szerda 18:00-s vizitre kedd 18:00-ig; hétfő 16:00-sra péntek 16:00-ig. Ha a kedd zárva van (egyedi zárás), a szerda 18:00-sra hétfő 18:00-ig.
- **Önkiszolgáló lemondás (demó-visszajelzés 05, felülírja a KOVETELMENYEK.md 4.5 „Nincs önkiszolgáló lemondási felület az első kiadásban.” mondatát a felhasználó 2026-12-15-i döntése alapján):**
  - A visszaigazoló és az átfoglaló levélben „Időpont lemondása”, a kérelem átvételi levelében „Kérelem visszavonása” link van (`/lemondas/{public_id}?v=&s=`).
  - A link megnyitása semmit nem módosít. A „Lemondom” vagy a „Visszavonom” gomb a vizit kezdéséig mond le; a függő kérelem is lemondott állapotba kerül. Az időpont felszabadul, a gazdi lemondó levelet kap, a napi nézet élőben frissül. A napló `appointment.cancelled` sora `source: owner_email_link`.
  - Nem mondható le: a kezdés után, megérkezett gazdinál (élő jegy), lejárt, elutasított vagy lezárt vizitnél. A régi link átfoglalás után érvénytelen, az új levél új linket ad.
  - A link ugyanazzal a kulccsal és `credential_version`-nel aláírt, mint a „Megérkeztem” link, de külön céllal, így egyik sem használható a másik helyett. Az `APP_KEY` cseréje ezt is érvényteleníti.

**Érték módosítása:**

1. Írd át a sort a `.env`-ben.
2. Ha a konfiguráció gyorsítótárazva van (élesítés), futtasd: `docker compose exec app php artisan config:cache`. Fejlesztésben nincs gyorsítótár, a `.env` a következő kérésnél érvényes. A fejlesztői konténerben ne futtasd a `config:cache`-t, mert a tesztek is a gyorsítótárazott (fejlesztői) beállítást látnák.
3. A hosszan futó háttérfolyamat az újraindítás után látja az új értéket: `docker compose restart queue`.

## Adatmegőrzés: éjszakai anonimizálás

A szabály terméktulajdonosi döntés (2026-12-15): a személyes adat csak addig marad meg, amíg az ellátáshoz kell.

- **Parancs:** `php artisan foglalo:anonymize` (`docker compose exec app php artisan foglalo:anonymize`). Az ütemező (`routes/console.php`) naponta 03:30-kor futtatja, budapesti idő szerint, átfedés nélkül, a 00:10-es nap végi lezárás után. A 03:30 a tavaszi óraátállítás éjjelén is létező időpont (a 02:00–03:00 akkor kimarad).
- **Mi törlődik:** a gazdi neve, a kisállat neve és az e-mail-cím (`booking_details.owner_name`, `pet_name`, `email`), és kitöltődik az `anonymized_at`.
- **Mi marad:** az állatfaj, a „visszatérő” jelölés és a panasz, valamint maga a vizit (időpont, szolgáltatás, állapot). A vizit `revision`-je és `updated_at`-je nem változik, levél és esemény nem megy.
- **Mikor:**
  - a behívott, ellátott, meg nem jelent és lezáratlanul maradt (visszaigazolt) vizit a vizit napjának éjszakáján;
  - a lemondott, elutasított és lejárt foglalás a lezárását követő éjszakán, a vizit napjától függetlenül;
  - a függő kérelem soha (lejárat után `expired`, onnan a fenti szabály szerint).
  - Napközben, ellátás alatt a nevek még láthatók. A napi nézet az anonimizált vizitnél „(anonimizálva)” feliratot mutat.
- **Napló:** csak a darabszám („Anonimizálva: N foglalás.”). Név, e-mail-cím és azonosítólista nem kerül bele.
- **Ismételhető:** a már anonimizált sort nem érinti, egy kimaradt éjszaka után a következő futás pótolja. A törlés nem vonható vissza; a mentésből visszaállított adatbázison a következő futás újra anonimizál.
- Az outbox nem tárol címzettet, ezért az anonimizált foglalásra már nem megy levél (a kimenő levél címzett hiányában kiesik).

## Levelek és háttérfeladatok

- **Szolgáltatások** (`compose.yaml`, az `app` képével):
  - `queue`: `php artisan queue:work`, az adatbázisos queue-ból (`jobs` tábla) küldi a foglalási leveleket és a munkatársi meghívót. Óránként magától újraindul.
  - `scheduler`: `php artisan schedule:work`, a `routes/console.php` ütemezett feladatait futtatja (például az éjszakai anonimizálást).
- **Kezelés:**

  ```sh
  docker compose up -d queue scheduler   # indítás (a sima docker compose up -d is elindítja)
  docker compose stop queue              # a levelek küldésének szüneteltetése; a levelek a jobs táblában várnak
  docker compose start queue             # folytatás: a várakozó levelek kimennek
  docker compose restart queue           # kódváltozás után, hogy az új kód fusson
  docker compose logs -f queue scheduler # napló
  ```

- **Tesztpostafiók:** fejlesztésben minden levél a Mailpitbe megy (`MAIL_HOST=mailpit`), valódi címre semmi nem jut ki: http://127.0.0.1:8025.
- **Hogyan megy egy foglalási levél:** a vizit minden váltása (visszaigazolás, lemondás, átfoglalás stb.) ugyanabban a tranzakcióban egy sort ír a `mail_outbox` táblába, és a küldés csak a véglegesítés után kerül a queue-ra. Ha a küldésig a vizit újra változott, a régi levél nem megy ki (`skipped`, „Elavult: a vizit azóta változott.”). Címzett nélküli (anonimizált) foglalásnál a levél „Nincs címzett.” okkal kiesik.
- **Levélhibák helye:**
  - Foglalási levél: a `mail_outbox` sora. Hibánál nő az `attempts`, a `last_error` e-mail-cím nélkül mutatja az okot. A rendszer 8-szor próbálkozik, növekvő várakozással (1, 2, 5, 10, 30, 60, 120 perc, összesen kb. 4 óra), utána a sor `failed` lesz, és az Admin › Levélhibák oldalon kézzel újraküldhető.
  - Munkatársi meghívó: a `failed_jobs` tábla (`docker compose exec app php artisan queue:failed`). Új meghívót az admin küldhet.
  - Ha a `queue` áll, a levelek nem vesznek el, csak késnek: a `jobs` táblában várnak az indításig.
- **Levélhibák kezelése (Admin › Levélhibák, `/admin/levelhibak`):**
  - A lista a `failed` foglalási leveleket mutatja, és a 15 percnél régebben függő, egyszer sem próbált leveleket is („A küldés nem indult el.”; ilyenkor a folyamat a mentés és a sorba állítás között állt le, vagy a `queue` áll). Oszlopok: címzett, a hiba oka (cím nélkül), a levél fajtája, a próbálkozások száma és az utolsó próbálkozás ideje. Fölötte a legrégebbi függő levél kora látszik: ha órák óta vár, a `queue` valószínűleg áll.
  - „Újrapróbálás”: ugyanarra a címre, azonnal a queue-ra kerül.
  - „Cím javítása” › „Mentés és újraküldés”: a foglalás e-mail-címét írja át (`booking_details.email`), és újraküldi. Sikeres küldés után a sor eltűnik a listából.
  - Ha a vizit közben változott (például lemondták), az újraküldött régi levél elavultként kiesik; a gazdi a későbbi váltás saját levelét kapja.
  - Anonimizált foglalásnál nincs cím, ilyenkor sem újraküldés, sem javítás nem lehetséges.

## Gazdi és személyzet (ATVETEL 04)

- **Helyi címek fejlesztésben:** a gazdi kezdőoldala http://127.0.0.1:8081/ (nyilvános bejárat), az érkezés QR nélkül http://127.0.0.1:8081/erkezes/idoponttal. A személyzet http://127.0.0.1:8080/nap címen dolgozik.
- **Kéréskorlátok** (`config/clinic.php` `rate_limits`, `rate_limits_daily`, `.env`; IP-címenként, IPv6-nál /64 előtagonként, túllépéskor 429 „Túl sok kérés” magyar oldallal). A módosítás menete ugyanaz, mint a foglalási szabályoknál:

  | Név | `.env` | Alapérték | Hol |
  |---|---|---|---|
  | `public-pages` | `RATE_LIMIT_PUBLIC_PAGES` | 60 kérés/perc | a foglalás és az érkezés oldalai (`GET /foglalas*`, `GET /erkezes*`) |
  | `public-forms` | `RATE_LIMIT_PUBLIC_FORMS` | 20 kérés/perc | adatlap, QR-érkezés és kódkérés (`POST`) |
  | `public-booking` | `RATE_LIMIT_PUBLIC_BOOKING` | 10 kérés/perc | foglalás beküldése (`POST /foglalasok`) |
  | `public-booking` (napi) | `RATE_LIMIT_PUBLIC_BOOKING_DAILY` | 20 kérés/nap | foglalás beküldése (`POST /foglalasok`), a percenkénti mellett |
  | `arrival` | `RATE_LIMIT_ARRIVAL` | 10 kérés/perc | e-mailes „Megérkeztem” (`POST /erkezes/{public_id}`) |

  Ezen felül: QR-érkezésnél 10 sikertelen kód–név páros 10 percen belül (a sikeres nem számít bele), telefonos kódkérésnél 5 új kód 10 percen belül, mindkettő IP-címenként, a vezérlőben rögzítve. A rendelő wifijén a gazdik közös IP-címről érkeznek; ha emiatt a korlát szűk, a fenti értékek emelhetők.
- **Érkezési ablak:** az e-mailes link és a QR a kezdés előtt `ARRIVAL_OPENS_BEFORE_MINUTES` perctől (alapból 10) a vizit tervezett végéig érkeztet, mindkét határ benne van (16:00–16:30-as vizit: 15:50:00-tól 16:30:00-ig). A munkatárs a napi nézetből a vizit napján bármikor érkeztethet. Az érték egyetlen helyen él (`config/clinic.php` `arrival_opens_before_minutes`, olvasója az `ArrivalWindow`).
- **Az érkezési link visszavonása:** a link a vizit `credential_version`-jével aláírt. Lemondás és átfoglalás növeli, így a régi link „érvénytelen” oldalt mutat, foglalási adat nélkül; átfoglaláskor a gazdi új kódot és új linket kap. Az `APP_KEY` cseréje minden kiküldött érkezési linket érvénytelenít. A link mindig az `APP_URL`-re mutat, akkor is, ha a levél a belső bejárat kérésében készül.
- **Függő kérelmek lejárata:** `php artisan foglalo:expire-pending`, az ütemező percenként futtatja. A kezdésig el nem bírált kérelem `expired` lesz, a gazdi „lejárt kérelem” levelet kap.
- **Adminjelzés:** a két nyitvatartási óránál régebben függő kérelmek száma az admin sávjában látszik, és az Össznézet függő szűrőjére visz (`/admin/osszesites?allapot=pending`). E-mail nem megy.
- **Ütemezett feladatok összesítve** (`routes/console.php`, a `scheduler` szolgáltatás futtatja, budapesti idő):

  | Parancs | Mikor | Mit |
  |---|---|---|
  | `foglalo:expire-pending` | percenként | a kezdésig el nem bírált kérelmek lejárata |
  | `foglalo:varoterem-napzaras` | 00:10 | az előző nap nyitva maradt jegyeinek lezárása (Váróterem) |
  | `foglalo:anonymize` | 03:30 | éjszakai anonimizálás (Adatmegőrzés) |

  Kézi futtatás: `docker compose exec app php artisan <parancs>`. Mindhárom ismételhető, átfedés nélkül fut. Az átfedés elleni zár (`cache_locks`) a percenkénti feladatnál 5, az éjszakaiaknál 60 perc után lejár, így egy futás közbeni leállás sem tartja fel a következő futásokat.
- **Munkamenetzár a napi nézeten:** a `/nap` és a műveleti útvonalak (`/vizitek/{public_id}/{művelet}`, `/jegyek/{jegy}/{művelet}`, `/nap/foglalasok`) ugyanabban a böngészőben egymás után futnak (`->block()`, legfeljebb 10 s várakozás). Így az élő frissítés nem írja felül a művelet visszajelzését. A zár az adatbázisos gyorsítótárat használja (`cache_locks`).
- **Facebook-oldal a főoldalon (demó-visszajelzés 13):** a gazdi főoldalának alján, a nyitvatartás alatt „Kövessen minket a Facebookon” blokk, benne a Facebook Page Plugin (idővonal).
  - Beállítás: a `.env` `FACEBOOK_PAGE_URL` sora, például `FACEBOOK_PAGE_URL=https://www.facebook.com/oldalnev` (`config/clinic.php` `facebook_page_url`). A módosítás menete ugyanaz, mint a foglalási szabályoknál.
  - Csak `https://www.facebook.com/...` vagy `https://facebook.com/...` cím érvényes. Üresen vagy más címmel a blokk nem jelenik meg, és a böngésző semmit nem kér a Facebooktól. Az iframe címét a szerver állítja össze, mindig a `https://www.facebook.com/plugins/page.php` címre, így más oldal nem ágyazható be.
  - A beágyazás a felhasználó döntése alapján (2026-12-15) automatikusan, kattintás és hozzájárulás kérése nélkül tölt be. Ha a cím be van állítva, a főoldal minden látogatójának böngészője kapcsolatba lép a Meta (Facebook) szervereivel: a Meta megkapja a látogató IP-címét és böngészőadatait, és sütit helyezhet el. A hozzájárulás nélküli betöltés adatvédelmi kockázatát a felhasználó ennek ismeretében vállalta. Az adatkezelési tájékoztatóban ezért szerepelnie kell a Meta-beágyazásnak (`docs/ATALLAS.md`, „mehet” lista).
  - Beállított címmel a nyilvános oldal már nem csak helyi erőforrást tölt be.

## Kiesési eljárás

A rendszer a rendelő helyi gépén fut. A személyzet és a két tablet a helyi hálózaton éri el, böngészőben tárolt párhuzamos naptár nincs (KOVETELMENYEK 6.). Az internet, a Reverb és a szerver kiesését az E2E-példányon valódi konténerleállítással próbáltuk ki (`tests/e2e/kiesesek.spec.ts`, README, „E2E-próba”). A valódi rendelői hálózat, a Wi-Fi, a tabletek, a routeren elvágott internet és az áramszünet helyszíni próba, ezek még nem történtek meg.

**Papíralapú tartalék, minden nap.** Nyitáskor egy munkatárs kinyomtatja az Admin › Össznézet napi nézetét (böngészős nyomtatás, Ctrl + P). A lapon munkatársanként egy-egy oszlopban látszanak a vizitek: időpont, szolgáltatás, kisállatnév, behívókód és állapot. A teljes nap több oldalra tördelődik. A gazdi neve és elérhetősége nincs rajta, ezt a napi nézet vizitjének részletei mutatják. Kiesés alatt ezen a lapon és egy üres lapon vezeti:

- az érkezéseket, érkezési sorrendben;
- az időpont nélküli gazdikat; a tablet helyett kézzel adott sorszámmal (például P1, P2), amelyet szóban szólít;
- a telefonon kért új időpontokat (név, telefonszám, kisállat, munkatárs, időpont).

Helyreállás után a munkatárs felviszi, ami még számít: az új időpontokat a napi nézet kézi foglalásával (e-mail-cím nélkül, így levél sem megy), a még várakozó gazdikat érkeztetéssel vagy a sorszámkiadóról kért kóddal. Az utólag már ellátott vizitek állapotát a napi nézetben kell lezárni.

### Internet

- **Mit lát:**
  - A személyzet és a két tablet: semmi változást. A szerver külső névfeloldás nélkül is kiszolgál, a felület nem tölt semmit az internetről (helyi betűk, nincs CDN).
  - A gazdi: a nyilvános foglaló, a levélben kapott „Megérkeztem” link és az ajtómatrica QR-kódja kívülről nem érhető el.
- **Mi működik tovább:** belépés, napi nézet, kézi foglalás, érkeztetés, behívás, a sorszámkiadó és a kijelző. A foglalási levelek nem vesznek el: a `mail_outbox`-ban várnak, a `queue` 8-szor próbálkozik, összesen kb. 4 óráig („Levelek és háttérfeladatok”).
- **Mit tesz a munkatárs:** a telefonos foglalást kézi foglalással rögzíti, és megmondja a gazdinak, hogy a visszaigazoló levél később érkezhet. Az érkező gazdit a napi nézetben érkezteti, az időpont nélküli a sorszámkiadón kér kódot.
- **Helyreállás:** magától, beavatkozás nem kell. Ha a kiesés 4 óránál tovább tartott, az admin az Admin › Levélhibák oldalon újraküldi a végleg sikertelen leveleket („Újrapróbálás”).
- **Kit kell értesíteni:** az internetszolgáltatót, és ha a kiesés hosszú, az admint a Levélhibák miatt.

### Reverb (élő csatorna)

- **Mit lát:** a napi nézet és a kijelző alján „Újracsatlakozás… Frissítés 5 másodpercenként.” A kijelző továbbra is mutatja a kódokat. A sorszámkiadón és a gazdi telefonján nincs változás.
- **Mi működik tovább:** minden. A behívás és az új kód legfeljebb kb. 5 másodperc késéssel jelenik meg, mert a felület lekérdezésre vált. A próbán a behívástól a kijelzőig Reverbbel 0,3–0,6 s, leállított Reverbbel 0,6–1,6 s telt el (az 5 s-os lekérdezés szerencsés pillanatában; a felső határ kb. 5 s).
- **Mit tesz a munkatárs:** semmit.
- **Helyreállás:** `docker compose up -d reverb` (ha leállt) vagy `docker compose restart reverb`. A felületek maguktól visszacsatlakoznak, az „Újracsatlakozás…” sáv eltűnik.
- **Kit kell értesíteni:** a gép üzemeltetőjét, hogy nézze meg a naplót: `docker compose logs --tail=100 reverb`.

### Szerver vagy áramszünet

- **Mit lát (legfeljebb kb. 7 másodpercen belül):**
  - A kijelző: a kódok eltűnnek, „Újracsatlakozás…”, alul „Nincs kapcsolat a szerverrel”. Elavult kódot nem mutat.
  - A napi nézet: „A nap és a várólista most rejtve”.
  - A sorszámkiadó: kódkérésre „A kódkérés most nem működik.” Helyben generált kódot nem ad.
  - A gazdi: a foglaló és a linkek nem működnek.
  - Ha csak az alkalmazás (PHP) áll, de a webszerver és a Reverb fut, a kijelző és a sorszámkiadó ugyanígy viselkedik. A már nyitott napi nézet viszont csak a következő változásnál vagy műveletnél rejti el az adatot. Addig nem is változhat semmi, mert írni csak az alkalmazáson át lehet; a műveletek hibaüzenetet adnak.
- **Mi működik tovább:** a rendszerből semmi. A munkatársak a reggeli nyomtatással és papíron dolgozik (fent).
- **Helyreállás:**
  1. Áramszünet után a gép indulásával a szolgáltatások maguktól elindulnak (`restart: unless-stopped`). Ellenőrzés: `docker compose ps`. Minden sor „Up” (a `db` „healthy”), és a `backup` is fut: `docker compose --profile backup ps backup`.
  2. Ha valami nem fut: `docker compose up -d` és `docker compose --profile backup up -d backup`. Az okot a napló mutatja: `docker compose logs --tail=100 app web db`. Az `up -d` a `vite`-ot is elindítja; ez élesben csak akkor nem okoz üres lapot, ha a `.env`-ben a `VITE_HOT_FILE` be van állítva („Tabletek a belső hálózaton”).
  3. A tabletek és a napi nézet maguktól visszaállnak, és a **tényleges** állapotot mutatják, nem a kiesés előttit: a kijelző és a napi nézet 5 másodpercen belül, a sorszámkiadó a következő lekérdezésnél (30 s) vagy kódkérésnél. Ha egy tablet 1 perc után sem áll vissza, töltsd újra (a párosítás megmarad).
  4. A munkatárs felviszi a papíron vezetett tételeket (fent).
  5. Ha az adatbázis sérült, vagy a `db` nem indul: „Mentés és visszaállítás” (visszaállítás működő gépen vagy teljes géppótlás). A `pgdata` volume-ot ne töröld.
- **Kit kell értesíteni:** a gép üzemeltetőjét (rendszergazda), és ha adat is sérült, az admint. Az elveszett időszak foglalásait a gazdiknak kiment levelek és a papír alapján kell egyeztetni.

### Tablet vagy Wi-Fi

- **Mit lát:** csak az érintett tablet. A kijelző a kódokat elrejti, „Újracsatlakozás…”. A sorszámkiadó kódkérésre „A kódkérés most nem működik”. A vezetékes gépen futó napi nézet működik.
- **Mi működik tovább:** a napi nézet, az érkeztetés és a behívás. A gazdi a telefonján, saját mobilinternettel kérhet kódot az ajtómatrica QR-kódjával.
- **Mit tesz a munkatárs:** az előjegyzett gazdit a napi nézetben érkezteti, az időpont nélkülinek kézzel ad sorszámot (fent). Ha a kijelző áll, a behívott kódot szóban szólítja.
- **Helyreállás:** a Wi-Fi vagy a tablet újraindítása. A tablet magától visszaáll; ha nem, töltsd újra. Ha a tablet a nem párosított képernyőt mutatja, az admin az Admin › Eszközök oldalon új párosítást indít. Elveszett vagy ellopott tabletnél előbb vonja vissza a hozzáférését („Párosítás és a hozzáférés visszavonása”).
- **Kit kell értesíteni:** a hálózatért felelőst (router, Wi-Fi), illetve elveszett tabletnél az admint.

## Mentés és visszaállítás

### Mentés

- **Mit ment:** az adatbázist, egyetlen fájlba (`pg_dump -Fc`). Benne van minden foglalás, fiók, szerepkör, beosztás, eszközpárosítás, jegy és kimenő levél. Feltöltött fájl nincs (`storage/app` üres), ezért más adatot nem kell menteni.
- **Mit nem ment: a `.env` titkait.** Az `APP_KEY`, a `DB_PASSWORD` és a `REVERB_*` értéket telepítéskor és minden cseréjükkor kézzel kell biztonságos helyre tenni: jelszókezelőbe vagy titkosított, offline hordozóra. Soha ne kerüljenek a kódtárolóba vagy a mentések mellé.
  - Az `APP_KEY` nélkül a visszaállított adatbázis mellett is érvénytelen minden tabletsüti és kiküldött érkezési link: a tableteket újra kell párosítani, a gazdik régi linkje nem működik.
- **Szolgáltatás:** `backup` (`compose.yaml`, profil: `backup`, `postgres:18-alpine`), szkript: `docker/backup/backup-loop.sh`. A sima `docker compose up -d` nem indítja el, fejlesztésben nem fut.
- **Időzítés:** `BACKUP_INTERVAL_MINUTES` (alapból 15) percenként, indulástól indulásig mérve, így a mentés ideje nem tolja el a következőt. Ha egy mentés tovább tart az intervallumnál, a következő azonnal indul, és ezt a napló jelzi.
- **Indítás élesben:** a `.env`-be írd be: `BACKUP_DATABASE=foglalo`, majd:

  ```sh
  docker compose --profile backup up -d backup
  ```

  A szolgáltatás a gép újraindítása után magától elindul (`restart: unless-stopped`).
  - A `BACKUP_DATABASE` kötelező, alapérték nélkül. Üresen a szolgáltatás nem ment: a naplóba „HIBA: a BACKUP_DATABASE nincs beállítva.” kerül, a konténer pedig újraindulva ismétli. Fejlesztésben ne állítsd be.
  - Leállítás: `docker compose --profile backup stop backup`.
- **Állapot:** `docker compose --profile backup ps backup`.
  - `healthy`: a legfrissebb kész mentés 2 × intervallumnál (alapból 30 percnél) frissebb.
  - `unhealthy`: nincs ennél frissebb mentés. Az okot a napló `HIBA` sorai mutatják, például ha az adatbázis nem érhető el.
- **Napló:** `docker compose --profile backup logs -f backup`. Soronként: időbélyeg (UTC), fájlnév, méret és időtartam. Adattartalom és jelszó nem kerül bele.
- **A fájlok helye:** `./backups/` a projektmappában (`.gitignore`-ban).
  - Név: `<adatbázis>-<UTC ÉÉÉÉHHNNTÓÓPPMMZ>.dump`, például `foglalo-20261215T133708Z.dump`.
  - Írás közben a fájl neve `….dump.part`. Végleges nevét csak sikeres mentés után kapja meg, a hibás részfájl törlődik.
  - Jogosultság: `0600`, tulajdonos a root (a szkript `umask 077`-tel fut). Linuxos gépen a külső másolatot ezért rootként (`sudo`) kell készíteni. A próba-visszaállítás `docker compose exec`-je rootként fut, így olvassa.
- **Megőrzés:** a legújabb `BACKUP_KEEP` (alapból 96, vagyis 15 percenként 24 óra) darab `<adatbázis>-*.dump` marad, a régebbiek törlődnek. Más fájlhoz a szolgáltatás nem nyúl. Napi vagy heti ritkított megőrzés nincs; ami ennél régebbi, az csak a külső másolatban marad meg.
- **Kézi mentés** (például frissítés előtt), egy paranccsal, akár fut a szolgáltatás, akár nem:

  ```sh
  docker compose --profile backup run --rm --no-deps backup sh -c 'pg_dump -Fc -d foglalo -f /backups/kezi-foglalo-$(date -u +%Y%m%dT%H%M%SZ).dump'
  ```

  A `kezi-` kezdetű fájlt a megőrzés nem törli, a healthcheck sem számolja; kézzel kell törölni.
- **Külső másolat (kézi menet, élesítés előtti döntés):**
  1. Csatlakoztasd a titkosított külső lemezt, vagy nyisd meg a NAS titkosított megosztását.
  2. Másold rá a `./backups/` legfrissebb `foglalo-*.dump` fájlját (vagy az egész mappát). A titkokat egyszer, külön, ugyanígy titkosítva.
  3. Ellenőrizd, hogy a másolat mérete egyezik az eredetiével.
  4. Válaszd le a lemezt, és a géptől külön tárold.

  Hogy hová és milyen gyakran kerül másolat (külső lemez, NAS, titkosított felhő), azt élesítés előtt el kell dönteni. A rendszer semmit nem küld magától külső tárolóba.

  **Amíg nincs rendszeres külső másolat, a 15 perces adatvesztési cél (RPO) lemezhiba esetén nem teljesül.** A helyi mentések ugyanazon a lemezen vannak, mint az adatbázis, így azzal együtt elvesznek. A helyi mentés csak az adatbázis hibája és a véletlen törlés ellen véd.
- **Titkosítás:** a helyi `./backups/` nincs titkosítva, mert ugyanazon a gépen, ugyanazzal a hozzáféréssel érhető el, mint maga az adatbázis. A mentés a gazdik nevét és e-mail-címét is tartalmazza (az anonimizálásig), ezért **a gépről kikerülő minden másolatot titkosítani kell.**

### Visszaállítás

Három eset van: éles visszaállítás működő gépen, teljes géppótlás és a rendszeres próba-visszaállítás. Az élesben használt adatbázis neve `foglalo`, a felhasználóé a `.env` `DB_USERNAME` értéke (alapból `foglalo`). A parancsok bashben és PowerShellben is működnek. Windowson a Git Bashben a konténeren belüli útvonalat (`/backups/…`, `/scripts/…`) tartalmazó parancs elé `MSYS_NO_PATHCONV=1` kell, különben a Git Bash Windows-útvonallá alakítja.

#### Éles visszaállítás működő gépen

Feltétel: a gép működik, a Docker, a kód és a `.env` a titkokkal megvan. Ha a `.env` elveszett, előbb a jelszókezelőből vagy a titkosított hordozóról kell visszatenni. Az `APP_KEY` csak az eredeti lehet, különben a tableteket újra kell párosítani.

1. **Döntés.** Ettől számít a helyreállítási idő. A munkatársak közben papíron dolgoznak („Kiesési eljárás”).
2. **Az írók leállítása**, hogy a mentőszolgáltatás se mentse tovább a sérült adatbázist, és ne törölje a jó mentéseket a megőrzés miatt:

   ```sh
   docker compose stop web app queue scheduler reverb
   docker compose --profile backup stop backup
   ```

3. **A mentés kiválasztása:** a `./backups/` legfrissebb `foglalo-*.dump` fájlja. Ha a hiba (például egy téves törlés) már a legfrissebb mentésben is benne van, a hiba előtti utolsó. A fájlnév időpontja UTC: a magyar idő télen 1, nyáron 2 órával több.
4. **Az adatbázisszerver indítása:**

   ```sh
   docker compose up -d db
   ```

5. **A sérült adatbázis félretétele, nem törlése.** A dátum a mai nap:

   ```sh
   docker compose exec db psql -U foglalo -d postgres -c "ALTER DATABASE foglalo RENAME TO foglalo_serult_20261215"
   docker compose exec db psql -U foglalo -d postgres -c "CREATE DATABASE foglalo"
   ```

   Az új adatbázis a szerver magyar rendezését örökli. A `btree_gist` kiterjesztést a mentés hozza.
6. **Visszaállítás** a mentőszolgáltatás képével, amely a `./backups/` mappát látja:

   ```sh
   docker compose --profile backup run --rm --no-deps backup pg_restore --no-owner --exit-on-error -d foglalo /backups/foglalo-20261215T133708Z.dump
   ```

   Ha hibával áll le, a félig visszaállított `foglalo`-t nevezd át ugyanígy (például `foglalo_hibas_1`), hozz létre újat, és próbáld egy korábbi mentéssel.
7. **Migrációk:** ne legyen függő migráció.

   ```sh
   docker compose run --rm --no-deps app php artisan migrate:status
   ```

   Ha egy frissítés előtti mentésből állítottál vissza, és van függő migráció, a frissítés szerint futtasd: `docker compose run --rm --no-deps app php artisan migrate --force`.
8. **A többi szolgáltatás indítása**, a mentéssel együtt:

   ```sh
   docker compose up -d
   docker compose --profile backup up -d backup
   ```

   Ez a `vite`-ot is elindítja. Ha a `.env` új gépről vagy mentésből jött, ellenőrizd, hogy a `VITE_HOT_FILE` be van állítva, és volt `npm run build` („Tabletek a belső hálózaton”). Különben a tabletek és a gazdik üres lapot kapnak.
9. **Ellenőrzés:**
   - egy munkatárs belép, és a napi nézetben a várt foglalások látszanak;
   - a két tablet (sorszámkiadó, kijelző) egy újratöltés után működik. Az `APP_KEY` azonos, ezért párosítás nem kell. Csak az a tablet kér új párosítást, amelyet a mentés időpontja után párosítottak vagy vontak vissza.
10. **Ami a mentés és a kiesés között történt**, az nincs a visszaállított adatbázisban:
    - az online foglalások, a visszaigazolások és a lemondások;
    - a kiadott sorszámok.

    A foglalásokat a gazdiknak kiment levelek és a papíron vezetett lista alapján a személyzet kézzel viszi fel (napi nézet, kézi foglalás).
11. **A félretett adatbázis** néhány nap múlva, ha már biztosan nem kell, törölhető: `DROP DATABASE foglalo_serult_20261215`.

Ha maga a `db` konténer nem indul el, például mert a lemez vagy a `pgdata` volume sérült, a volume-ot ne töröld. Ilyenkor a teljes géppótlás szerint, új gépen vagy új lemezen kell helyreállítani.

#### Teljes géppótlás (becslés, nem mért)

Új gép vagy új lemez, a külső másolatból. **Feltétel: van külső másolat (K1).** Nélküle csak a gép üzembe helyezése marad, az adat nem állítható vissza.

| Lépés | Becsült idő |
|---|---|
| A gép előkészítése (operációs rendszer, hálózat, fix cím a rendelő hálózatán) | 30–60 perc |
| A Docker telepítése | 15–30 perc |
| A kód visszamásolása, a `.env` a titkokkal a jelszókezelőből vagy a titkosított hordozóról | 10–15 perc |
| A képek és a függőségek építése (README, „Első indítás nulláról”, a `key:generate` és a `migrate` **nélkül**; internet kell) | 10–20 perc |
| A legfrissebb mentés visszamásolása a külső másolatból a `./backups/` mappába, majd visszafejtése | 5–10 perc |
| Visszaállítás a fenti 4–9. lépés szerint | 5–10 perc |
| A tabletek ellenőrzése. Ha a gép címe megváltozott, a tabletek új címre mutatnak (`compose.lan.yaml`), párosítás nem kell | 5–15 perc |
| **Összesen** | **kb. 1,5–2,5 óra** |

Ez becslés, nem mért. A kétórás helyreállítási cél (RTO) a teljes géppótlásra nem igazolt. Az adatvesztés ilyenkor a külső másolat korától függ, nem a 15 perces ciklustól.

#### Próba-visszaállítás (rendszeres próba)

A próba a mentést egy külön, eldobható PostgreSQL-szerverre állítja vissza, és nem érinti a `foglalo`-t. A próbaszerver a `db-restore-probe` szolgáltatás (`compose.yaml`, profil: `restore-probe`). Az adatbázisa a `foglalo_restore_probe`, az adat memóriában (`tmpfs`) van, nincs kiajánlott portja és volume-ja. Ugyanazzal a magyar rendezéssel indul, mint a `db`. Ajánlott havonta egyszer és minden frissítés után.

```sh
# 1. Üres próbaszerver
docker compose --profile restore-probe up -d --no-deps --wait db-restore-probe

# 2. Visszaállítás és ellenőrzés (alapból a ./backups/ legfrissebb .dump fájlja; egy adott fájl: /backups/<név>.dump a végén)
docker compose --profile restore-probe exec -T db-restore-probe sh /scripts/verify-restore.sh

# 3. Az alkalmazás a visszaállított adatbázison. Első parancs: a Host és a Database a próbaszerver legyen, különben állj meg.
docker compose run --rm --no-deps -e DB_HOST=db-restore-probe -e DB_DATABASE=foglalo_restore_probe app php artisan db:show
docker compose run --rm --no-deps -e DB_HOST=db-restore-probe -e DB_DATABASE=foglalo_restore_probe app php artisan migrate:status

# 4. Takarítás: a próbaszerver adatával együtt eltűnik
docker compose --profile restore-probe rm -sf db-restore-probe
```

- **A `verify-restore.sh`** (`docker/backup/`) csak a próbakonténerben, a helyi socketen fut. Ha a konténer vagy az adatbázis neve más, semmit nem ír, és hibával kilép. Lépései:
  - `pg_restore --no-owner --exit-on-error`;
  - a séma ellenőrzése: `btree_gist`, a `hu-HU` ICU-rendezés (a „cs” a „c” után), a `no_staff_overlap` kizárási kényszer, a `one_live_ticket_per_booking` index, a `migrations` tábla;
  - a `public` séma minden táblájának darabszáma (`tábla|darab`, a `docker/backup/table-counts.sql` szerint);
  - az átfedésvédelem működés közben, egy visszagörgetett tranzakcióban. Egy visszaigazolt vizit átfedő másolata ugyanannál a munkatársnál `23P01`-et ad (`exclusion_violation`). Egy második élő jegy ugyanarra a foglalásra `23505`-öt (`unique_violation`).

  Ha bármelyik ellenőrzés elbukik, a szkript nem nullával lép ki.
- **A forrás darabszámai** összevetéshez, csak olvasva:

  ```sh
  docker compose --profile backup run --rm --no-deps -e PGOPTIONS="-c default_transaction_read_only=on" backup psql -d foglalo -X -At -f /scripts/table-counts.sql
  ```

  Élesben a forrás a mentés óta változhatott, ezért a friss foglalások és munkamenetek miatt kis eltérés lehet. Pontos egyezés a mentés pillanatában vagy csendes időszakban várható.
- **Az alkalmazás a próbaszerverre** csak a fenti, olvasó parancsokkal csatlakozik. A `migrate`, a `db:seed` és a `migrate:fresh` ide nem kell.

#### Mért eredmény

Kitalált tesztadaton (`foglalo_test`, `Atvetel04` E2E-forgatókönyv és egy behívás), a fejlesztői gépen (Windows 11, Docker Desktop):

| Dátum | Adat | Mentés mérete | `pg_dump` | A próbaszerver indulása | Visszaállítás és ellenőrzés | Az alkalmazás csatlakozása (`db:show`, `migrate:status`, admin-fiók és belépési adat) | Döntéstől az utolsó zöld ellenőrzésig |
|---|---|---|---|---|---|---|---|
| 2026-12-15 | 29 tábla, 6 vizit, 3 jegy, 1 behívás, 3 fiók | 87 909 bájt | 0,28 s | 3,9 s | 1,2 s (ebből `pg_restore` kb. 1 s) | 9,9 s (három egymás utáni `run`) | **27,0 s** (benne 12 s kézi összevetés) |

Darabszám: a forrás és a visszaállított adatbázis mind a 29 táblában egyezett. Az átfedő vizit `23P01`, a második élő jegy `23505` hibát adott.

**RPO-próba** (valódi 15 perces ciklus, `foglalo_test`, 2026-12-15, az időpontok UTC-ben):

| Esemény | Időpont |
|---|---|
| 1. mentés indulása (87 909 bájt, 0 s) | 13:49:44 |
| „A” jelölő (kitalált `rpo-proba-a@example.test` fiók) | 14:04:14 |
| 2. mentés indulása (87 952 bájt, 0 s) | 14:04:44, vagyis **15:00** az előző indulás után |
| „B” jelölő (`rpo-proba-b@example.test`), közvetlenül a 2. mentés után | 14:04:45 |
| „Kiesés”: a mentés leáll, a legfrissebb mentés visszaállítása üres próbaszerverre | 14:04:56 |
| Eredmény | **„A” megvan, „B” nincs** (`users`: 4 sor). Az ellenőrzések zöldek. |

Elveszett az utolsó mentés indulása után írt adat, itt 12 s. A legrosszabb esetben ez legfeljebb egy intervallum (15 perc): ennyi telik el, ha a kiesés közvetlenül a következő mentés előtt történik.

#### A cél állapota

- **RTO (2 óra), működő gépen: teljesítve, ezekkel a feltételekkel.** A hatókör: működik a gép, megvan a Docker, a kód és a `.env`. Az idő a visszaállítás döntésétől addig tart, amíg egy munkatárs be tud lépni. A mért idő 27 s volt, kitalált próbaadaton.
  - Nem igazolt az éles adatméret. A `pg_restore` ideje az adattal nő, ezért az első éles hónap után a próbát a valódi mentéssel meg kell ismételni.
  - Nem mértük a felismerés és a döntés idejét, sem az éles menet kézi lépéseit (2., 5. és 9. lépés). Ezek becslés szerint percek.
  - **A teljes géppótlás becslés, nem igazolt** (kb. 1,5–2,5 óra, lásd fent). Külső másolat nélkül nem is lehetséges.
- **RPO (15 perc): teljesítve az adatbázis hibájára és a véletlen törlésre, helyi mentéssel.** A két mentés indulása között mérten 15:00 telt el, és a jelölőpróba eredménye „A megvan, B nincs”.
  - **Lemezhiba ellen külső másolat nélkül nem véd (K1).** A helyi mentés ugyanazon a lemezen van, mint az adatbázis.
  - A `.env` titkait a mentés nem tartalmazza, azokat külön kell őrizni.
  - Csak akkor teljesül, ha a `backup` szolgáltatás fut. Riasztás nincs: az `unhealthy` állapotot csak az látja, aki ránéz (`docker compose --profile backup ps backup`), ezért naponta ellenőrizni kell.
