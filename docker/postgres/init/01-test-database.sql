-- Csak a volume első inicializálásakor fut. A teszt-adatbázis elkülönül a fejlesztőitől.
CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE DATABASE foglalo_test;
\connect foglalo_test
CREATE EXTENSION IF NOT EXISTS btree_gist;
