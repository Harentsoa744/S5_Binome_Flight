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
