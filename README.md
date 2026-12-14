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

## Tableau de bord

- **Commandes du jour** compte toutes les commandes créées aujourd'hui, quel que soit leur statut.
- **Chiffre d'affaires** additionne `orders.total` pour les commandes `delivered` créées pendant la période sélectionnée.
- **En attente** correspond aux commandes `draft` et `validated` créées pendant la période sélectionnée.

Les valeurs de `created_at` sont stockées en UTC. Les journées et périodes du tableau de bord sont calculées dans le fuseau `Indian/Antananarivo` (UTC+3) par `App\Utils\Periode`, puis converties en bornes UTC pour les requêtes SQL. Le chiffre d'affaires est rattaché au jour de création de la commande, car le schéma ne contient pas de colonne `delivered_at`. La colonne Date des listes de commandes affiche la valeur stockée en UTC.

La requête principale des statistiques de période est :

```sql
SELECT COUNT(*) AS commandes_periode,
       SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS brouillons,
       SUM(CASE WHEN status = 'validated' THEN 1 ELSE 0 END) AS validees,
       SUM(CASE WHEN status = 'delivered' THEN total ELSE 0 END) AS chiffre_affaires
FROM orders
WHERE created_at >= :debut AND created_at < :fin
```

Le graphique utilise des barres, car les données sont des totaux journaliers discrets, comparables d'un jour à l'autre. Son axe commence à zéro et les jours sans vente sont affichés à 0. Un camembert ne convient pas, car les jours ne sont pas des parts d'un tout; une courbe serait plutôt réservée aux périodes très longues.

## Test de volumétrie de l'étape 3

Effectuez toujours ce test sur une copie de la base, sans modifier la base principale :

```bash
cp database/flight.sqlite database/flight-volumetrie.sqlite
sqlite3 database/flight-volumetrie.sqlite < scripts/volumetrie.sql
```

Configurez temporairement `DB_SQLITE_PATH=database/flight-volumetrie.sqlite` pour lancer
l'application avec cette copie, puis mesurez cinq réponses du catalogue filtré :

```bash
for i in 1 2 3 4 5; do curl -o /dev/null -s -w "%{time_total}s\n" "http://localhost:8000/produits?fragment=1&q=test&categorie=1&tri=prix&ordre=asc"; done
```

La médiane est la troisième valeur après classement des cinq valeurs du temps total,
du plus faible au plus élevé. Nettoyez les données de test sur la copie avec
`sqlite3 database/flight-volumetrie.sqlite < scripts/volumetrie_nettoyage.sql`.

Le même protocole peut être repris avec 1 000 puis 50 000 lignes. `LIKE '%mot%'` ne
peut pas exploiter un préfixe d'index et peut imposer une lecture complète de la table;
la pagination à 8 produits limite cependant les données renvoyées à l'affichage.

## Configuration de production

`.env.example` utilise `APP_ENV=production` et `APP_DEBUG=false`. `APP_DEBUG=true` ne doit
être activé que pour le développement local. Le défaut de `app/config/config.php` est également
`debug=false` afin de ne pas exposer les informations de débogage.

## Mot de passe oublié

Les liens de réinitialisation simulés sont écrits dans `app/log/mails.log`.
Configurez `APP_URL` dans `.env` avec l'adresse publique du site, par exemple
`APP_URL=http://localhost:8000`.