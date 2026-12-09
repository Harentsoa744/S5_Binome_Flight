##Commande à lancer pour lacer l' application
**instalation dépendances**
.`composer install`

**Creation Tables**
.`sqlite3 database/flight.sqlite < scripts/create_tables.sql`

**Données Utilisateurs**
.`php scripts/seed_users.php`

**Toutes les données autre que l' utilisateur**
.`sqlite3 database/flight.sqlite < scripts/seed.sql`

### Comptes de démonstration

Après avoir créé les table `utilisateurs`, lancez `php scripts/seed_users.php`.
Le script utilise la base définie dans `app/config/config.php` (ou `DB_SQLITE_PATH`)
et peut être relancé sans écraser les comptes existants. Il génère les mots de
passe avec `password_hash` et `PASSWORD_DEFAULT`, comme lors de l'inscription.

**Comptes de test :**

| Rôle | Adresse | Mot de passe |
|---|---|---|
| Administrateur | `admin@flight.test` | `Admin1234` |
| Gestionnaire | `gestionnaire@flight.test` | `GestionDemo!2026` |
| Commercial | `commercial@flight.test` | `CommercialDemo!2026` |
| Utilisateur | `utilisateur@flight.test` | `UserDemo!2026` |

Les gestionnaires et administrateurs peuvent gérer la disponibilité des produits
depuis `/gestion/produits`. Un produit rendu indisponible est conservé dans la base,
mais n’apparaît plus dans le catalogue public; il peut être réactivé depuis cette vue.

Les clients (rôle `user`) peuvent ajouter des produits disponibles au panier, confirmer
une commande et consulter ou modifier leurs brouillons depuis `/panier` et `/commandes`.
Les gestionnaires et administrateurs peuvent consulter les commandes, les valider, les
marquer comme livrées ou les annuler. Appliquez le nouveau schéma avec `php runway migrate`.