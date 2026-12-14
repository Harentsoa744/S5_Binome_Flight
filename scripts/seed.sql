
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

INSERT INTO produits (nom, description, prix, categorie_id, image, disponible, stock)
VALUES
('Riz au poulet', 'Riz avec poulet sauce', 8000, 1, NULL, 1, 25),
('Riz au boeuf', 'Riz avec viande de boeuf', 10000, 1, NULL, 1, 20),
('Ravitoto', 'Ravitoto avec porc', 12000, 1, NULL, 1, 15),
('Coca-Cola', 'Boisson gazeuse 33cl', 4000, 2, 'coca.png', 1, 50),
('Eau minerale', 'Bouteille 50cl', 2000, 2, 'cristaline.png', 1, 40),
('Mofo gasy', 'Gateau traditionnel', 1000, 3, NULL, 1, 30);
