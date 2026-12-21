#!/bin/sh
# Próba-visszaállítás (compose `db-restore-probe`, docs/UZEMELTETES.md, „Visszaállítás”). Csak a próbakonténerben, a helyi
# socketen fut: pg_restore a foglalo_restore_probe adatbázisba, majd séma-, darabszám- és kényszerellenőrzés.
# Használat: sh /scripts/verify-restore.sh [/backups/<fájl>.dump]   (alapból a legfrissebb /backups/*.dump)
set -eu

TARGET=foglalo_restore_probe
log() { echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"; }

# Őr: más szerverre vagy más adatbázisba soha nem ír.
if [ "${POSTGRES_DB:-}" != "$TARGET" ] || [ "$(hostname)" != db-restore-probe ]; then
    log "HIBA: ez a szkript csak a db-restore-probe konténerben, a(z) $TARGET adatbázisra futhat. Nem írt semmit."
    exit 1
fi

unset PGHOST PGHOSTADDR PGPORT PGDATABASE PGSERVICE PGOPTIONS
export PGUSER="$POSTGRES_USER"
SOCKET=/var/run/postgresql

DUMP=${1:-$(ls -t /backups/*.dump 2>/dev/null | head -n 1)}
if [ -z "$DUMP" ] || [ ! -f "$DUMP" ]; then
    log "HIBA: nincs visszaállítható mentés (${DUMP:-/backups/*.dump})."
    exit 1
fi

log "Visszaállítás: ${DUMP##*/}, $(stat -c %s "$DUMP") bájt -> $TARGET"
started=$(date +%s)
pg_restore -h "$SOCKET" --no-owner --exit-on-error -d "$TARGET" "$DUMP"
restored=$(date +%s)
log "Visszaállítás kész: $((restored - started)) s"

psql -h "$SOCKET" -d "$TARGET" -X -q -At -v ON_ERROR_STOP=1 <<'SQL'
\echo '== Séma'
SELECT 'btree_gist: ' || coalesce((SELECT extversion FROM pg_extension WHERE extname = 'btree_gist'), 'HIÁNYZIK');
SELECT 'rendezés: ' || datlocprovider::text || ' ' || coalesce(datlocale, '-') FROM pg_database WHERE datname = current_database();
SELECT 'magyar ábécérend: ' || string_agg(word, ' ' ORDER BY word) FROM (VALUES ('csiga'), ('cukor'), ('dió')) AS w (word);
SELECT 'no_staff_overlap: ' || coalesce((SELECT contype::text FROM pg_constraint WHERE conname = 'no_staff_overlap'), 'HIÁNYZIK');
SELECT 'one_live_ticket_per_booking: ' || coalesce((SELECT indexdef FROM pg_indexes WHERE indexname = 'one_live_ticket_per_booking'), 'HIÁNYZIK');
SELECT 'migrations: ' || count(*) || ' sor, utolsó: ' || coalesce(max(migration), '-') FROM migrations;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'btree_gist')
        OR NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = current_database() AND datlocprovider = 'i' AND datlocale = 'hu-HU')
        -- hu-HU-ban a „cs” külön betű a „c” után: cukor < csiga.
        OR (SELECT string_agg(word, ' ' ORDER BY word) FROM (VALUES ('csiga'), ('cukor'), ('dió')) AS w (word)) <> 'cukor csiga dió'
        OR NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'no_staff_overlap' AND contype = 'x')
        OR NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'one_live_ticket_per_booking')
        OR NOT EXISTS (SELECT 1 FROM migrations) THEN
        RAISE EXCEPTION 'HIBA: a visszaállított séma hiányos (lásd fent).';
    END IF;
END $$;

\echo '== Darabszámok (tábla|darab)'
\i /scripts/table-counts.sql

\echo '== Átfedésvédelem (a próbasorok visszagörgetve)'
BEGIN;

DO $$
DECLARE
    violated text;
BEGIN
    CREATE TEMP TABLE probe_appointment AS
        SELECT * FROM appointments WHERE status = 'confirmed' ORDER BY id LIMIT 1;
    IF NOT EXISTS (SELECT 1 FROM probe_appointment) THEN
        RAISE EXCEPTION 'HIBA: nincs visszaigazolt vizit az átfedéspróbához.';
    END IF;
    UPDATE probe_appointment SET id = nextval(pg_get_serial_sequence('appointments', 'id')), public_id = gen_random_uuid();
    INSERT INTO appointments SELECT * FROM probe_appointment;
    RAISE EXCEPTION 'HIBA: az átfedő vizit beszúrása sikerült, a no_staff_overlap nem véd.';
EXCEPTION WHEN exclusion_violation THEN
    GET STACKED DIAGNOSTICS violated = CONSTRAINT_NAME;
    IF violated <> 'no_staff_overlap' THEN
        RAISE EXCEPTION 'HIBA: váratlan kényszer: %', violated;
    END IF;
    RAISE NOTICE 'Átfedő vizit ugyanannál a munkatársnál: SQLSTATE % (exclusion_violation), kényszer: %', SQLSTATE, violated;
END $$;

DO $$
DECLARE
    violated text;
BEGIN
    CREATE TEMP TABLE probe_ticket AS
        SELECT * FROM tickets
        WHERE appointment_id IS NOT NULL AND status IN ('reserved', 'waiting', 'called', 'serving')
        ORDER BY id LIMIT 1;
    IF NOT EXISTS (SELECT 1 FROM probe_ticket) THEN
        RAISE EXCEPTION 'HIBA: nincs élő, foglaláshoz kötött jegy a második élő jegy próbájához.';
    END IF;
    -- Más kód és request_key, hogy csak a one_live_ticket_per_booking akadhasson.
    UPDATE probe_ticket SET id = nextval(pg_get_serial_sequence('tickets', 'id')), code = 'ZZZZ', request_key = NULL;
    INSERT INTO tickets SELECT * FROM probe_ticket;
    RAISE EXCEPTION 'HIBA: a második élő jegy beszúrása sikerült, a one_live_ticket_per_booking nem véd.';
EXCEPTION WHEN unique_violation THEN
    GET STACKED DIAGNOSTICS violated = CONSTRAINT_NAME;
    IF violated <> 'one_live_ticket_per_booking' THEN
        RAISE EXCEPTION 'HIBA: váratlan kényszer: %', violated;
    END IF;
    RAISE NOTICE 'Második élő jegy ugyanarra a foglalásra: SQLSTATE % (unique_violation), index: %', SQLSTATE, violated;
END $$;

ROLLBACK;
SQL

log "Ellenőrzés kész: $(($(date +%s) - restored)) s. Minden ellenőrzés rendben."
