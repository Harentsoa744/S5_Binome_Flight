-- CREATE TABLE IF NOT EXISTS utilisateurs (
--     id INTEGER PRIMARY KEY AUTOINCREMENT,
--     nom TEXT NOT NULL,
--     email TEXT NOT NULL UNIQUE COLLATE NOCASE,
--     mot_de_passe TEXT NOT NULL,
--     role TEXT NOT NULL DEFAULT 'user'
--         CHECK (role IN ('user', 'admin', 'gestionnaire', 'commercial')),
--     date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
-- );

CREATE TABLE IF NOT EXISTS clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    prenom TEXT,
    telephone TEXT,
    email TEXT UNIQUE,
    adresse TEXT,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS produits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    description TEXT,
    prix REAL NOT NULL CHECK(prix >= 0),
    categorie_id INTEGER,
    disponible INTEGER NOT NULL DEFAULT 1,
    FOREIGN KEY (categorie_id)
        REFERENCES categories(id)
);

CREATE TABLE IF NOT EXISTS commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER,
    utilisateur_id INTEGER,
    date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
    statut TEXT NOT NULL DEFAULT 'En attente',
    total REAL NOT NULL DEFAULT 0,
    FOREIGN KEY (client_id)
        REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (utilisateur_id)
        REFERENCES utilisateurs(id) ON DELETE SET NULL,
    CHECK (statut IN ('En attente', 'En préparation',
                      'Servie', 'Annulée'))
);

CREATE TABLE IF NOT EXISTS lignes_commande (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL,
    produit_id INTEGER,
    quantite INTEGER NOT NULL CHECK(quantite > 0),
    prix_unitaire REAL NOT NULL CHECK(prix_unitaire >= 0),
    FOREIGN KEY (commande_id)
        REFERENCES commandes(id) ON DELETE CASCADE,
    FOREIGN KEY (produit_id)
        REFERENCES produits(id) ON DELETE SET NULL
);