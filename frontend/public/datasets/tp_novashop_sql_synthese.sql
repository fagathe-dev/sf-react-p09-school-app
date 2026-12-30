-- ============================================================================
-- TP Synthèse SQL — Jeu de test NovaShop (4 clients, 6 produits, 7 commandes, 9 lignes)
-- La commande #104 est ANNULÉE : elle doit être exclue des 8 requêtes.
-- Compatible : SQLite 3.25+ (fonctions de fenêtrage) et PostgreSQL 13+
-- ============================================================================

DROP TABLE IF EXISTS lignes_commande;
DROP TABLE IF EXISTS commandes;
DROP TABLE IF EXISTS produits;
DROP TABLE IF EXISTS clients;

CREATE TABLE clients (
  id      INTEGER PRIMARY KEY,
  email   VARCHAR(120) NOT NULL UNIQUE,
  segment VARCHAR(3)   NOT NULL            -- B2B | B2C
);

CREATE TABLE produits (
  id            INTEGER PRIMARY KEY,
  nom           VARCHAR(80)  NOT NULL,
  categorie     VARCHAR(40)  NOT NULL,
  cout_achat_ht NUMERIC(10,2) NOT NULL
);

CREATE TABLE commandes (
  id            INTEGER PRIMARY KEY,
  client_id     INTEGER NOT NULL REFERENCES clients(id),
  date_commande DATE    NOT NULL,
  statut        VARCHAR(20) NOT NULL       -- validee | annulee
);

CREATE TABLE lignes_commande (
  commande_id      INTEGER NOT NULL REFERENCES commandes(id),
  produit_id       INTEGER NOT NULL REFERENCES produits(id),
  quantite         INTEGER NOT NULL,
  prix_unitaire_ht NUMERIC(10,2) NOT NULL,
  PRIMARY KEY (commande_id, produit_id)
);

INSERT INTO clients (id, email, segment) VALUES
  (1, 'alpha@b2b.fr', 'B2B'),
  (2, 'beta@b2b.fr', 'B2B'),
  (3, 'camille@mail.fr', 'B2C'),
  (4, 'dormant@mail.fr', 'B2C');

INSERT INTO produits (id, nom, categorie, cout_achat_ht) VALUES
  (10, 'Bureau Chêne', 'Mobilier', 200),
  (11, 'Chaise Ergo', 'Mobilier', 120),
  (12, 'Lampe LED', 'Mobilier', 30),
  (13, 'Caisson Métal', 'Mobilier', 80),
  (20, 'Écran 27"', 'Tech', 180),
  (21, 'Clavier Méca', 'Tech', 60);

INSERT INTO commandes (id, client_id, date_commande, statut) VALUES
  (101, 1, '2026-01-10', 'validee'),
  (102, 2, '2026-01-20', 'validee'),
  (103, 1, '2026-02-09', 'validee'),
  (104, 3, '2026-02-15', 'annulee'),
  (105, 3, '2026-02-18', 'validee'),
  (106, 1, '2026-03-01', 'validee'),
  (107, 2, '2026-03-22', 'validee');

INSERT INTO lignes_commande (commande_id, produit_id, quantite, prix_unitaire_ht) VALUES
  (101, 10, 2, 400),
  (101, 11, 2, 200),
  (102, 20, 3, 300),
  (103, 12, 5, 60),
  (103, 13, 2, 150),
  (104, 20, 10, 300),
  (105, 21, 2, 100),
  (106, 10, 1, 400),
  (107, 11, 3, 200);

-- ============================================================================
-- À VOUS : rédigez les 8 requêtes demandées par la direction sous chaque titre.
-- ============================================================================

-- Q1. CA HT mensuel + variation MoM (%) avec LAG()

-- Q2. Top 3 produits par catégorie avec DENSE_RANK() (ex-aequo conservés)

-- Q3. Délai en jours entre commandes consécutives par client (LAG())

-- Q4. Clients dormants sans aucune commande validée (NOT EXISTS)

-- Q5. Dernière commande validée de chaque client (ROW_NUMBER())

-- Q6. CA mensuel cumulé depuis janvier (ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW)

-- Q7. Pivot mensuel ca_b2b vs ca_b2c (CASE WHEN)

-- Q8. CA HT, marge brute HT et taux de marge (%) protégé par NULLIF, par catégorie
