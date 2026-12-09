##Commande à lancer pour lacer l' application
.**composer install**
.`sqlite3 database/flight.sqlite < scripts/create_tables.sql`
.`php scripts/seed_users.php`
.`sqlite3 database/flight.sqlite < scripts/seed.sql`

### Comptes de démonstration

Après avoir créé la table `utilisateurs`, lancez `php scripts/seed_users.php`.
Le script utilise la base définie dans `app/config/config.php` (ou `DB_SQLITE_PATH`)
et peut être relancé sans écraser les comptes existants. Il génère les mots de
passe avec `password_hash` et `PASSWORD_DEFAULT`, comme lors de l'inscription.

Ces comptes sont réservés au développement local :

| Rôle | Adresse | Mot de passe |
|---|---|---|
| Administrateur | `admin@flight.test` | `Admin1234` |
| Gestionnaire | `gestionnaire@flight.test` | `GestionDemo!2026` |
| Commercial | `commercial@flight.test` | `CommercialDemo!2026` |
| Utilisateur | `utilisateur@flight.test` | `UserDemo!2026` |

### Catalogue et accès par rôle

Le schéma de `scripts/create_tables.sql` inclut la colonne d’image des produits.
Pour une base existante créée avant cet ajout, appliquez la migration avec
`php runway migrate` avant d’utiliser les pages produits. La liste est paginée en AJAX;
les images téléversées doivent être au format JPEG, PNG ou WebP, faire 2 Mo maximum,
et le dossier `public/images/produits` doit être accessible en écriture par PHP.

Les gestionnaires et les administrateurs peuvent ajouter et modifier les produits.
Seuls les administrateurs ont accès à `/admin/utilisateurs` et peuvent modifier les
rôles des comptes. Les liens correspondants sont affichés selon le rôle connecté.
