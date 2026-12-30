-- ============================================================================
-- TP DE5 c04 — Benchmark EXPLAIN (ANALYZE, BUFFERS) sur 500 000 commandes
-- NovaShop (entreprise fictive) — données générées, aucune donnée réelle.
-- Compatible : PostgreSQL 16 (conteneur Docker local). Durée de génération : quelques secondes.
-- ============================================================================

DROP TABLE IF EXISTS orders;
CREATE TABLE orders (
  order_id   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  INTEGER       NOT NULL,   -- 500 marchands de la marketplace NovaShop
  order_date DATE          NOT NULL,   -- 2024-01-01 → 2026-12-30
  status     VARCHAR(20)   NOT NULL,   -- paid (99,75 %) | pending
  ca_ht      NUMERIC(10,2) NOT NULL
);

INSERT INTO orders (tenant_id, order_date, status, ca_ht)
SELECT (i % 500) + 1,
       DATE '2024-01-01' + (i % 1095),
       CASE WHEN i % 400 = 0 THEN 'pending' ELSE 'paid' END,
       round((random() * 200)::numeric, 2)
FROM generate_series(1, 500000) AS s(i);

ANALYZE orders;

-- ----------------------------------------------------------------------------
-- Mesure 1 — requête actuelle du tableau de bord (NON SARGable : fonction sur la colonne)
-- ----------------------------------------------------------------------------
EXPLAIN (ANALYZE, BUFFERS)
SELECT order_date, SUM(ca_ht) AS ca_ht
FROM orders
WHERE tenant_id = 42
  AND EXTRACT(YEAR FROM order_date) = 2026
  AND EXTRACT(MONTH FROM order_date) = 11
GROUP BY order_date
ORDER BY order_date DESC;

-- Notez : type de nœud (Seq Scan ?), Execution Time, shared hit / read.

-- ----------------------------------------------------------------------------
-- À VOUS
-- 1. Réécrivez le filtre de date en plage SARGable (>= début de mois, < début du mois suivant).
-- 2. Créez l'index composite (tenant_id, order_date DESC) puis relancez ANALYZE.
-- 3. Relancez EXPLAIN (ANALYZE, BUFFERS) sur la version réécrite et comparez les deux plans
--    (type de nœud, temps d'exécution, buffers). Consignez les chiffres dans votre compte rendu.
-- ----------------------------------------------------------------------------
