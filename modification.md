# Modifications apportees au projet

## Configuration de la base SQLite

- La base SQLite utilisee est `database/flight.sqlite`.
- [app/config/config.php](app/config/config.php) pointe vers `database/flight.sqlite`.
- [app/config/config_sample.php](app/config/config_sample.php) utilise egalement ce chemin.
- La base contient les tables : `utilisateurs`, `produits`, `categories`, `clients`, `commandes`, `lignes_commande` et `sqlite_sequence`.

## Corrections de la route produits

- La route `/produits` a ete ajoutee dans [app/config/routes.php](app/config/routes.php).
- [app/Controller/ProduitController.php](app/Controller/ProduitController.php) utilise maintenant `SimplePdo` pour l’injection de la base.
- [app/Model/ProduitModel.php](app/Model/ProduitModel.php) utilise maintenant `SimplePdo` au lieu de `PDO` dans son constructeur.
- Les colonnes `p.image` ont ete retirees des requetes SQL car elles n’existent pas dans la table `produits` actuelle.
- Le namespace du modele est `App\Model\ProduitModel`.

## Corrections de l’injection de dependances

- `SimplePdo` est injecte par Dice au lieu de creer directement un objet `PDO`.
- `ProduitController` utilise donc `SimplePdo::class` indirectement via son constructeur.
- Les imports des classes utilisees ont ete places dans les fichiers correspondants.

## Corrections PHPStan

- Les annotations invalides `Engine<object>` ont ete remplacees par `Engine` dans les fichiers suivants :
  - `app/Controller/HomeController.php`
  - `app/Controller/PostController.php`
  - `app/Middleware/SecurityHeadersMiddleware.php`
  - `app/config/routes.php`
  - `app/config/services.php`
- Les types de retour des utilisateurs et produits ont ete ajoutes.
- La propriete `$session` inutilisee a ete retiree de `SecurityController`.
- `session_name()` est converti en chaine avec `(string)` avant son utilisation dans `setcookie()`.

## Corrections PHPUnit

- Le test [tests/Unit/HomeControllerTest.php](tests/Unit/HomeControllerTest.php) attend maintenant la vue `home/index` au lieu de `welcome`.

## Resultats des validations

- PHPUnit : 12 tests passes, 46 assertions.
- PHPStan : aucune erreur detectee.

## Erreurs resolues

- Ancienne erreur PDO : `Passing null to parameter #1 ($dsn) of type string`.
- Erreur Dice : `App\Controller\SimplePdo` n’existait pas, a cause d’un import ou d’un namespace manquant.
- Erreur SQL : `no such column: p.image`.

## Étape 3 — Tri, recherche et filtres

### Explication proposée
L'utilisateur choisit sa recherche ou ses filtres dans l'interface, puis ces valeurs
passent dans l'URL afin d'être partagées et restaurées avec le bouton retour.
Le contrôleur valide les paramètres, les transmet au modèle et les renvoie à Twig.
Le modèle construit uniquement un WHERE avec des paramètres liés et un ordre issu d'une liste blanche.

### Effectif testé

### Temps mesuré

### État
PHPUnit : 23 tests, 110 assertions, tous verts. PHPStan niveau 8 : aucune erreur.

### Fichiers modifiés
- app/Model/ProduitModel.php
- app/Controller/ProduitController.php
- app/views/produits/index.twig
- app/views/produits/_liste.twig
- public/js/produits.js
- app/Model/CommandeModel.php
- app/Controller/CommandeController.php
- app/views/commandes/index.twig
- tests/Unit/ProduitModelTest.php
- tests/Unit/CommandeModelTest.php
- scripts/volumetrie.sql
- scripts/volumetrie_nettoyage.sql
- README.md
- modification.md

## Étape 6 — Tableau de bord

Le tableau de bord `/gestion` affiche les commandes du jour, les commandes en attente,
le chiffre d'affaires des commandes livrées sur la période sélectionnée et une série
quotidienne. Le graphique en barres est adapté à l'évolution temporelle du chiffre
d'affaires. Les indicateurs et les cinq commandes récentes utilisent les mêmes bornes
de période que la requête principale des commandes.

Fichiers principaux :
- app/Controller/CommandeController.php
- app/Model/CommandeModel.php
- app/views/gestion/dashboard.twig
- public/js/dashboard.js
- tests/Unit/CommandeModelTest.php

## Étape 1 — Stock et contraintes

Le stock est ajouté aux produits avec `stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0)`.
Le prix reste positif ou nul pour éviter une vente à montant négatif. Les clés étrangères
préservent l'intégrité entre catégories, produits, utilisateurs et commandes : `ON DELETE RESTRICT`
protège les utilisateurs référencés, `ON DELETE CASCADE` supprime les lignes d'une commande supprimée
définitivement et `ON DELETE SET NULL` conserve l'historique des ventes si un produit est supprimé hors
du blocage de référence. Les utilisateurs peuvent lire; les gestionnaires écrivent; les administrateurs
ont tous les droits.

## Étape 2 — Commandes et prix figés

`CommandeModel::creer()` lit le prix courant du produit et copie `prix` dans
`order_lines.unit_price` lors de l'insertion de chaque ligne. `recalculerTotal()` est appelé après
ajout, modification de quantité ou suppression de ligne, puis réévalue la somme des produits. Cette copie
évite qu'une modification ultérieure du prix modifie une vente passée.

Les transitions autorisées sont brouillon vers validée, validée vers livrée, puis brouillon ou validée
vers annulée. Un client ne peut modifier/supprimer que les lignes de ses propres brouillons.

| Scénario | Résultat attendu | Couverture |
|---|---|---|
| Client ouvrant la commande d'un autre | 404/absence du détail | `CommandeModelTest::testOnlyOwnerCanModifyDraftLinesAndTotalIsRecalculated` |
| Client utilisant une route gestionnaire | 403 | Contrôle niveau contrôleur |
| Gestionnaire annulant | statut `cancelled` | `CommandeModelTest::testUnavailableProductsAreRejectedAndManagerStatusTransitionsAreRestricted` |
| Non connecté | redirection `/login` | Contrôle niveau contrôleur |

## Étape 4 — Formulaires complets

| Formulaire | Champ | Règle côté client | Règle côté serveur | Message |
|---|---|---|---|---|
| Produit ajout/modification | nom | required, maxlength 160 | non vide, longueur <= 160 | Nom obligatoire (160 caractères maximum) |
| Produit | prix | number, min 0, step 0.01 | flottant fini >= 0 <= 1 milliard | Prix invalide ou hors borne |
| Produit | stock | number, min 0, step 1 | entier >= 0 | Stock entier positif ou nul |
| Produit | categorie_id | liste des catégories | catégorie existante ou vide | Catégorie invalide |
| Produit | image | JPEG/PNG/WebP, 2 Mo | MIME réel, dimensions et taille contrôlés | Format ou taille refusé |
| Inscription | nom/email/password/confirmation | HTML requis + validations JS | longueur, email, mots de passe | Messages sous champ/flash |
| Connexion | email/password | HTML requis + email JS | email valide et champs présents | Messages sous champ/JSON |
| Profil | nom/email | HTML requis | nom 2–160, email <=254 valide | Erreur sous champ |
| Mot de passe | ancien/nouveau/confirmation | HTML requis | ancien vérifié, nouveau >=8, égalité | Erreur sous champ |
| Panier/ligne | quantite | number 1–99 | entier 1–99 et produit disponible | Quantité invalide |
| Changement de rôle | role | liste blanche HTML | liste blanche côté serveur | Rôle invalide |

## Étape 5 — Suppression logique et corbeille

Les produits sont placés en corbeille avec `deleted_at`. Leur suppression définitive n'est autorisée
pour l'administrateur que hors de toute ligne `order_lines.product_id`; sinon le message explique que
l'historique des ventes doit être conservé. Les commandes annulées peuvent être placées en corbeille,
restaurées ou supprimées définitivement par l'administrateur; la suppression définitive active les
suppression en cascade des lignes. Les utilisateurs ne sont jamais supprimés dans cette version à cause
de `customer_id ON DELETE RESTRICT`; les catégories n'ont aucune interface de suppression.

## Étape 7 — Profil sécurisé

Les routes `/profil` et `/profil/mot-de-passe` ignorent toute colonne `role`: les méthodes
`UtilisateurModel::modifierProfil()` et `changerMotDePasse()` ne mettent jamais à jour cette colonne.
Le test manuel consiste à ajouter `role=admin` au formulaire puis à constater un HTTP 400 et un rôle inchangé.

## Étape 8 — Navigation, erreurs et retours

Les écrans suivants utilisent le fil d'Ariane commun `partials/fil_ariane.twig`: produits détail/formulaire,
commandes détail/panier/liste, profil, administrateur utilisateurs/corbeille, gestion produits/tableau de bord.
Les messages utilisent l'icône ✓ ou ⚠, une couleur alert/success/danger et `role="alert"` ou `role="status"`.

| Écran | Scénario | Retour arrière | Rafraîchissement | Résultat |
|---|---|---|---|---|
| Liste produits | filtre + détail + retour | À tester | À tester | |
| Détail produit | consultation | À tester | À tester | |
| Formulaire ajout | erreur puis F5, puis succès | À tester | À tester | |
| Formulaire modification | modification puis F5 | À tester | À tester | |
| Suppression produit | confirmation puis retour | À tester | À tester | |
| Panier | ajout, modification, validation | À tester | À tester | |
| Liste commandes | filtre + détail + retour | À tester | À tester | |
| Détail commande | changement de statut + F5 | À tester | À tester | |
| Tableau de bord | période + retour + F5 | À tester | À tester | |
| Profil | modification + mot de passe + F5 | À tester | À tester | |
| Corbeille | restaurer/supprimer | À tester | À tester | |
| Admin utilisateurs | changement de rôle + F5 | À tester | À tester | |
| Connexion/inscription | erreur + F5 | À tester | À tester | |
| Déconnexion | bouton retour | À tester | À tester | |
| URL inconnue | 404 | À tester | À tester | |
| Accès refusé | 403 | À tester | À tester | |

## Mot de passe oublié

Le délai de 30 minutes permet à un e-mail retardé d'être encore utilisé tout en limitant
la durée d'exposition d'un jeton intercepté. Le jeton est un nombre aléatoire de 32 octets
transformé en chaîne hexadécimale de 64 caractères; seule son empreinte SHA-256 est stockée.
Cette empreinte suffit à retrouver directement le jeton sans conserver sa valeur en clair.
SHA-256 convient ici parce que le jeton contient déjà 256 bits d'entropie, contrairement à
un mot de passe humain.

L'envoi est simulé dans `app/log/mails.log`, faute de serveur de messagerie et d'identifiants
SMTP dans l'environnement. Pour passer à un envoi réel en production, remplacer `LogMailer`
par une implémentation SMTP/API dont les identifiants sont lus depuis `.env`; `LogMailer`
doit rester remplacé sans modifier les contrôleurs ni les règles métier.

À la demande, 32 octets aléatoires sont générés, leur empreinte SHA-256 et une expiration à
+30 minutes sont enregistrées, et les jetons précédents non utilisés sont invalidés.
Au clic, le lien n'est accepté que si l'empreinte existe, `used_at IS NULL` et
`expires_at > maintenant`; sinon un message neutre est affiché. À la validation, un seul
`UPDATE ... WHERE token_hash = ... AND used_at IS NULL AND expires_at > ...` consomme le jeton
dans la même transaction que le changement de mot de passe, donc un second usage échoue,
même simultanément.

La limite est de trois demandes par adresse e-mail sur une fenêtre glissante d'une heure,
toutes les adresses saisies étant comptées, existantes ou inconnues. Le message reste identique
dans les cas de compte existant ou inconnu. Les sessions déjà ouvertes ne sont pas fermées après
le changement de mot de passe, le temps de réponse peut légèrement varier selon l'existence du
compte, aucune limite par adresse IP n'est appliquée, et les anciennes lignes ne sont pas purgées.

| Scénario | Attendu | Résultat |
|---|---|---|
| Demande avec adresse existante | Message neutre de 30 minutes | |
| Demande avec adresse inconnue | Message identique à l'adresse existante | |
| Présence du mail dans app/log/mails.log | Mail présent seulement pour l'adresse existante | |
| Ouverture du lien | Formulaire de nouveau mot de passe | |
| Mot de passe trop court | Erreur sous le champ; lien toujours valable | |
| Changement réussi puis connexion | Nouveau mot accepté; ancien refusé | |
| Réutilisation du lien | Lien refusé | |
| Lien expiré | Message neutre; date modifiée sur une copie de la base | |
| 4e demande dans l'heure | Message de limite atteinte | |
| `/reinitialisation/abc` | Message neutre | |
