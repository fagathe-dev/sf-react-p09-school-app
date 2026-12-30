-- ============================================================================
-- TP DE5 c02 — Chargement SCD Type 2 de dwh.dim_client sur 3 journées simulées
-- NovaShop (entreprise fictive) — données pédagogiques, aucune donnée réelle.
-- Compatible : PostgreSQL 16 (psql ou DBeaver). Script rejouable de bout en bout.
-- ============================================================================

DROP SCHEMA IF EXISTS dwh CASCADE;
DROP SCHEMA IF EXISTS staging CASCADE;
CREATE SCHEMA staging;
CREATE SCHEMA dwh;

-- Zone de dépôt quotidienne : le chargement du jour REMPLACE son contenu.
CREATE TABLE staging.clients (
  client_id  VARCHAR(10)  NOT NULL PRIMARY KEY,
  nom        VARCHAR(120) NOT NULL,
  ville      VARCHAR(80)  NOT NULL,
  segment    VARCHAR(3)   NOT NULL,
  load_date  DATE         NOT NULL
);

-- ----------------------------------------------------------------------------
-- 1. À VOUS : créez dwh.dim_client
--    client_sk (clé de substitution), client_id (clé métier), nom, ville, segment,
--    row_hash, valid_from, valid_to (9999-12-31 pour la version courante), is_current,
--    + index unique PARTIEL garantissant une seule version courante par client_id,
--    + la ligne « membre inconnu » client_sk = -1.
-- ----------------------------------------------------------------------------


-- ----------------------------------------------------------------------------
-- J1 — 2026-11-01 : chargement initial (3 clients)
-- ----------------------------------------------------------------------------
TRUNCATE staging.clients;
INSERT INTO staging.clients (client_id, nom, ville, segment, load_date) VALUES
  ('C1', 'Camille Martin', 'Lyon',     'B2C', DATE '2026-11-01'),
  ('C2', 'Atelier Opale SAS', 'Paris', 'B2B', DATE '2026-11-01'),
  ('C3', 'Hugo Bernard', 'Nantes',     'B2C', DATE '2026-11-01');

-- 2. À VOUS : procédure de chargement SCD2 (à rejouer identique chaque jour)
--    a) fermer les versions courantes dont le row_hash a changé (valid_to = load_date - 1, is_current = FALSE)
--    b) insérer les nouvelles versions + les nouveaux clients


-- ----------------------------------------------------------------------------
-- J2 — 2026-11-02 : C1 déménage de Lyon à Bordeaux
-- ----------------------------------------------------------------------------
TRUNCATE staging.clients;
INSERT INTO staging.clients (client_id, nom, ville, segment, load_date) VALUES
  ('C1', 'Camille Martin', 'Bordeaux', 'B2C', DATE '2026-11-02'),
  ('C2', 'Atelier Opale SAS', 'Paris', 'B2B', DATE '2026-11-02'),
  ('C3', 'Hugo Bernard', 'Nantes',     'B2C', DATE '2026-11-02');

-- 3. À VOUS : rejouez la procédure de chargement.


-- ----------------------------------------------------------------------------
-- J2 bis — rejeu identique (test d'idempotence) : rien ne doit changer.
-- ----------------------------------------------------------------------------
-- 4. À VOUS : rejouez une seconde fois la procédure, sans modifier staging.clients.


-- ----------------------------------------------------------------------------
-- Vérifications finales (à exécuter telles quelles)
-- ----------------------------------------------------------------------------
-- a) Aucun client avec 2 versions courantes : doit retourner 0 ligne.
-- SELECT client_id, COUNT(*) AS nb_actifs FROM dwh.dim_client WHERE is_current = TRUE GROUP BY client_id HAVING COUNT(*) > 1;

-- b) C1 doit avoir exactement 2 lignes (Lyon fermée au 2026-11-01, Bordeaux courante).
-- SELECT client_id, ville, valid_from, valid_to, is_current FROM dwh.dim_client WHERE client_id = 'C1' ORDER BY valid_from;

-- c) Total attendu : 1 membre inconnu + 4 lignes clients.
-- SELECT COUNT(*) FROM dwh.dim_client;
