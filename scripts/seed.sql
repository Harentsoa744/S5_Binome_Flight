
INSERT INTO clients (nom, prenom, telephone, email, adresse)
VALUES
('Rakoto', 'Jean', '0341234567', 'jean@gmail.com', 'Analakely'),
('Rabe', 'Marie', '0321234567', 'marie@gmail.com', 'Ambohijatovo'),
('Andria', 'Paul', '0331234567', 'paul@gmail.com', 'Ankadifotsy'),
('Razafy', 'Lina', '0381234567', 'lina@gmail.com', 'Isotry');

INSERT INTO categories (nom)
VALUES
('Plats'),
('Boissons'),
('Desserts');

INSERT INTO produits (nom, description, prix, categorie_id, image)
VALUES
('Riz au poulet', 'Riz avec poulet sauce', 8000, 1, NULL),
('Riz au boeuf', 'Riz avec viande de boeuf', 10000, 1, NULL),
('Ravitoto', 'Ravitoto avec porc', 12000, 1, NULL),
('Coca-Cola', 'Boisson gazeuse 33cl', 4000, 2, 'coca.png'),
('Eau minerale', 'Bouteille 50cl', 2000, 2, 'cristaline.png'),
('Mofo gasy', 'Gateau traditionnel', 1000, 3, NULL);

INSERT INTO commandes (client_id, utilisateur_id, statut, total)
VALUES
(1, 1, 'Servie', 12000),
(2, 1, 'En préparation', 14000),
(3, 1, 'En attente', 10000);

INSERT INTO lignes_commande
(commande_id, produit_id, quantite, prix_unitaire)
VALUES
(1, 1, 1, 8000),
(1, 4, 1, 4000),
(2, 2, 1, 10000),
(2, 5, 2, 2000),
(3, 1, 1, 8000),
(3, 5, 1, 2000);
