# Structure Merise

## MCD — entités et associations

- **DEPARTEMENT** (0,N) — propose — (1,1) **PARCOURS**
- **PARCOURS** (0,N) — accueille — (1,1) **STUDENT**
- **USER**: compte administrateur ou secrétaire, authentifié par son email.
- **INSCRIPTION**: inscription annuelle d’un étudiant à un parcours; son matricule reste attaché à l’étudiant.

Un étudiant est rattaché à un seul parcours. Son département se déduit de ce parcours: `students` ne duplique donc pas `departement_id`.

## MLD — tables relationnelles

- `departements(id PK, nom UQ, matricule_prefix UQ)`
- `parcours(id PK, departement_id FK, code, nom, UQ(departement_id, code))`
- `students(id PK, numero_matricule UQ, nom, prenom, email UQ, telephone NULL, date_naissance NULL, sexe NULL, parcours_id FK, niveau NULL, ville NULL, interets NULL, photo NULL, newsletter, date_creation)`
- `users(id PK, email UQ, password, role)`
- `inscriptions(id PK, student_id FK, parcours_id FK, annee_academique, niveau, type_inscription, date_inscription, UQ(student_id, annee_academique))`

## Champs obligatoires du formulaire étudiant

Nom, prénom, email, département et parcours sont obligatoires. Le matricule est généré automatiquement à partir du préfixe du département. La date de naissance, le téléphone, le sexe, le niveau, la ville, les centres d’intérêt et la photo sont facultatifs. `date_creation` est renseignée automatiquement par la base.

## Mise à niveau

- Nouvelle installation: exécuter `database.sql` (inclut 20 dossiers d’exemple).
- Ancienne base avec `etudiants` et `utilisateurs`: sauvegarder d’abord les données, puis créer le nouveau schéma dans une base vide avant d’y importer la table `etudiants` et d’exécuter `migration_legacy.sql`. Les anciennes tables restent conservées comme archive; les dossiers sont copiés vers `students`.
- Base ayant déjà reçu le premier schéma à quatre tables: exécuter `migration_v2.sql` une seule fois.
- Base existante utilisant le schéma v2: exécuter `migration_v3.sql` une seule fois. Ne réimportez pas `database.sql` sur une base déjà créée.
- Base existante après `migration_v3.sql`: exécuter `migration_v4.sql` une seule fois pour retirer le département `sahazatsiory` s’il n’a aucun parcours, et configurer Théologie avec les parcours Biblique et Pastorale.
- Base existante après `migration_v4.sql`: exécuter `migration_v5.sql` une seule fois pour ajouter le type inscription/réinscription à l’historique annuel.

Le premier compte créé avec `register.php` reçoit le rôle administrateur. Les autres comptes et leurs rôles se gèrent dans l’espace d’administration. Les paramètres PDO peuvent être définis avec `DB_HOST`, `DB_NAME`, `DB_USER` et `DB_PASSWORD`; par défaut, le projet utilise le compte local `root` sans mot de passe.

Les préfixes des matricules se règlent dans la gestion des départements. Les valeurs initiales sont 30000 pour Informatique et 10000 pour Théologie. La première inscription est créée en même temps que le dossier étudiant; les réinscriptions ultérieures gardent le même matricule.
