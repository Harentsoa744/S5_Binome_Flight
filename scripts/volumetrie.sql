-- Test de volumétrie: insérer uniquement sur une copie de database/flight.sqlite.
-- LIKE '%mot%' est un LIKE préfixé par un joker: SQLite doit lire largement la table.
-- La pagination à 8 produits limite le coût d'affichage.
WITH RECURSIVE nombres(n) AS (
    SELECT 1 UNION ALL SELECT n + 1 FROM nombres WHERE n < 10000
),
cats AS (SELECT id, ROW_NUMBER() OVER (ORDER BY id) - 1 AS rang FROM categories),
nb AS (SELECT COUNT(*) AS total FROM categories)
INSERT INTO produits (nom, description, prix, categorie_id, disponible, stock)
SELECT 'Produit test ' || nombres.n, 'Produit de volumétrie numéro ' || nombres.n,
       1000 + (nombres.n % 50000), cats.id, 1, 10 + (nombres.n % 90)
FROM nombres JOIN nb JOIN cats ON cats.rang = (nombres.n - 1) % nb.total;
