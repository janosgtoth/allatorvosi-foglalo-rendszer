# ADR-0001: QR-kódos érkezés és kódkérés a gazdi saját telefonján

- Állapot: elfogadva (a felhasználó döntése, 2026-12-14)
- Érinti: Gazdi, Naptar, Admin, Sorszam felület; WaitingRoom modul

## Kontextus

A felhasználó új funkciót kért, amely nem szerepel a `docs/KOVETELMENYEK.md`-ben: az ajtóra ragasztott QR-kód. Ezzel a gazdi a saját telefonján (1) előjegyzéssel jelezheti az érkezését, (2) időpont nélkül kódot kérhet a panasza megadásával. Az e-mailes „Megérkeztem” gomb megmarad.

Két ütközés a meglévő szabályokkal:
- `docs/MUSZAKI-TERV.md` 5.: „A rövid behívókód nem elég” az érkezés rögzítéséhez.
- `docs/KOVETELMENYEK.md` 2. és 5.: időpont nélküli jegyet csak a helyi, jóváhagyott sorszámkiadó eszköz adhat.

A CLAUDE.md szerint az aktuális felhasználói utasítás megelőzi a KOVETELMENYEK.md-t; a döntés ezért felülírja ezt a két pontot, a lenti védelmekkel.

## Döntés

1. **Egy közös QR-matrica** az ajtón. Egyetlen nyilvános oldalra visz, ahol két választás van: „Van időpontom” és „Nincs időpontom”.
2. **Előjegyzett érkezés:** a gazdi a behívókódot és a kisállat nevét adja meg. Csak az érkezési időablakban működik (a kezdés előtt 10 perctől a tervezett végig; felhasználói döntés, 2026-12-15, a KOVETELMENYEK 30 perces próbaértéke helyett), kéréskorláttal. A kisállat nevét tűréssel fogadjuk el: kis- és nagybetű, ékezet és fölösleges szóköz nem számít, és legfeljebb egy betű eltérés (Levenshtein-távolság ≤ 1) elfogadható (felhasználói döntés, 2026-12-15). Hibánál nem derül ki, melyik adat volt rossz, és semmilyen foglalási adat nem jelenik meg. Siker esetén ugyanaz történik, mint az e-mailes POST-nál: a jegy `waiting` lesz, rögzített érkezési idővel; ismételt jelzés nem hoz létre új érkezést.
3. **Kódkérés időpont nélkül:** rövid panasz kötelező, az állatfaj opcionális. Név és e-mail nem kell. Csak nyitvatartásban és engedélyezett kódkiadáskor működik. Telefononként egy aktív jegy lehet (aláírt, httpOnly süti), plusz IP-alapú kéréskorlát. Ugyanaz a napi kódkészlet és jegyállapot, mint a tableten. A panasz csak a személyzetnek látszik, a kijelzőn soha. A téves vagy kamujegyet a személyzet indoklással érvényteleníti.
4. A telefonon a sürgős felirat („Sürgős esetben azonnal szóljon a személyzetnek!”) mindkét úton látszik.
5. A matrica nyomtatható (A5/A4) oldalként az adminból érhető el: logó, QR, rövid útmutató, a rendelő telefonszáma. A QR-generáláshoz a meglévő `bacon/bacon-qr-code` függőség használható (a Fortify már telepítette).

## Következmények

- Adatvédelmi tájékoztató kell a panasz kezeléséhez (a megőrzési rend nyitott kérdés).
- A matrica URL-je nyilvános. A visszaélés ellen a korlátok és a személyzeti érvénytelenítés védenek, a fizikai jelenlétet nem igazolja (ugyanúgy önbejelentés, mint az e-mailes gomb).
- Új átvételi esetek kellenek: rossz kód és név páros; időablakon kívüli próbálkozás; kéréskorlát; két kódkérés ugyanarról a telefonról; zárt kódkiadás; a panasz nem jelenik meg a kijelző válaszában.
