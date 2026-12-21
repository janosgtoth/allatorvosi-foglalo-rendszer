#!/bin/sh
# Mentőszolgáltatás (compose `backup`, docs/UZEMELTETES.md, „Mentés és visszaállítás”).
# pg_dump -Fc a BACKUP_DATABASE adatbázisról BACKUP_INTERVAL_MINUTES percenként, indulástól indulásig mérve;
# a legújabb BACKUP_KEEP darab <adatbázis>-*.dump marad. A kapcsolat adatai a PGHOST, PGUSER, PGPASSWORD változóból.
set -eu
# A mentés rootként fut: a dump csak root számára olvasható (0600). A verify-restore.sh pg_restore-ja is rootként olvas.
umask 077

log() { echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"; }

if [ -z "${BACKUP_DATABASE:-}" ]; then
    log 'HIBA: a BACKUP_DATABASE nincs beállítva. Élesben: BACKUP_DATABASE=foglalo (docs/UZEMELTETES.md). A mentés nem indul.'
    exit 1
fi

DIR=/backups
INTERVAL_SECONDS=$((${BACKUP_INTERVAL_MINUTES:-15} * 60))
KEEP=${BACKUP_KEEP:-96}

if [ "$INTERVAL_SECONDS" -lt 60 ] || [ "$KEEP" -lt 1 ]; then
    log 'HIBA: a BACKUP_INTERVAL_MINUTES és a BACKUP_KEEP legalább 1 legyen. A mentés nem indul.'
    exit 1
fi

trap 'log "Leállítás."; exit 0' TERM INT

# Egy korábbi, félbeszakadt mentés részfájlja.
rm -f "$DIR/$BACKUP_DATABASE"-*.dump.part

log "Indul: $BACKUP_DATABASE, ${INTERVAL_SECONDS} másodpercenként, megőrzés: $KEEP darab."

while :; do
    started=$(date -u +%s)
    file="$BACKUP_DATABASE-$(date -u +%Y%m%dT%H%M%SZ).dump"
    log "Mentés indul: $file"

    if pg_dump -Fc -d "$BACKUP_DATABASE" -f "$DIR/$file.part"; then
        mv "$DIR/$file.part" "$DIR/$file"
        log "Mentés kész: $file, $(stat -c %s "$DIR/$file") bájt, $(($(date -u +%s) - started)) s"
    else
        rm -f "$DIR/$file.part"
        log "HIBA: a mentés nem sikerült ($file), a következő a szokott időben indul."
    fi

    # A fájlnév UTC-időbélyege miatt a névsor egyben időrend; csak ennek az adatbázisnak a kész mentéseit érinti.
    ls -1 "$DIR/$BACKUP_DATABASE"-*.dump 2>/dev/null | sort -r | tail -n +$((KEEP + 1)) | while read -r old; do
        rm -f "$old"
        log "Megőrzésen túl, törölve: ${old##*/}"
    done

    wait_seconds=$((started + INTERVAL_SECONDS - $(date -u +%s)))
    if [ "$wait_seconds" -le 0 ]; then
        log "A mentés tovább tartott az intervallumnál ($((INTERVAL_SECONDS - wait_seconds)) s), a következő azonnal indul."
    else
        sleep "$wait_seconds" &
        wait $!
    fi
done
