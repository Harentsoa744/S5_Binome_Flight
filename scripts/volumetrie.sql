-- Test de volumétrie: insérer uniquement sur une copie de database/flight.sqlite.
-- LIKE '%mot%' est un LIKE préfixé par un joker: SQLite doit lire largement la table.
-- La pagination à 8 produits limite le coût d'affichage.
WITH RECURSIVE nombres(n) AS (
    SELECT 1
    UNION ALL
    SELECT n + 1 FROM nombres WHERE n < 10000
)
INSERT INTO produits (nom, description, prix, categorie_id, disponible)
SELECT
    'Produit test ' || n,
    'Produit de volumétrie numéro ' || n,
    1000 + (n % 50000),
    (
        SELECT id
        FROM categories
        ORDER BY id
        LIMIT 1 OFFSET ((n - 1) % (SELECT COUNT(*) FROM categories))
    ),
    1
FROM nombres;
