USE gestion_etudiants;

-- Run database.sql first. This preserves the original etudiants table as an archive.
INSERT IGNORE INTO departements (nom, matricule_prefix)
SELECT imported.nom,
       CASE imported.nom
           WHEN 'Théologie' THEN 10000
           WHEN 'Gestion' THEN 20000
           WHEN 'Informatique' THEN 30000
           WHEN 'Droit' THEN 40000
           WHEN 'Communication' THEN 50000
           ELSE 60000 + imported.position
       END
FROM (
    SELECT normalized.nom, ROW_NUMBER() OVER (ORDER BY normalized.nom) AS position
    FROM (
        SELECT DISTINCT
            CASE LOWER(TRIM(filiere))
                WHEN 'info' THEN 'Informatique'
                WHEN 'informatique' THEN 'Informatique'
                WHEN 'gestion' THEN 'Gestion'
                WHEN 'droit' THEN 'Droit'
                WHEN 'communication' THEN 'Communication'
                WHEN 'théologie' THEN 'Théologie'
                ELSE COALESCE(NULLIF(TRIM(filiere), ''), 'Non renseigné')
            END AS nom
        FROM etudiants
    ) normalized
) imported;

INSERT INTO parcours (departement_id, code, nom)
SELECT d.id, 'LEGACY', 'Parcours historique'
FROM departements d
WHERE NOT EXISTS (
    SELECT 1 FROM parcours p WHERE p.departement_id = d.id
)
ON DUPLICATE KEY UPDATE nom = VALUES(nom);

INSERT INTO students (
    numero_matricule,
    nom,
    prenom,
    email,
    telephone,
    date_naissance,
    sexe,
    parcours_id,
    niveau,
    ville,
    interets,
    photo,
    newsletter,
    date_creation
)
SELECT
    CONCAT('LEGACY-', e.id),
    COALESCE(NULLIF(TRIM(e.nom), ''), 'Non renseigné'),
    COALESCE(NULLIF(TRIM(e.prenom), ''), 'Non renseigné'),
    CASE
        WHEN e.email IS NULL
          OR TRIM(e.email) = ''
          OR e.email NOT REGEXP '^[^[:space:]@]+@[^[:space:]@]+[.][^[:space:]@]+$'
          OR EXISTS (
              SELECT 1
              FROM etudiants duplicate_email
              WHERE duplicate_email.email = e.email
                AND duplicate_email.id < e.id
          )
        THEN CONCAT('legacy-', e.id, '@migration.invalid')
        ELSE TRIM(e.email)
    END,
    NULLIF(TRIM(e.telephone), ''),
    e.date_naissance,
    CASE UPPER(TRIM(e.sexe))
        WHEN 'M' THEN 'Masculin'
        WHEN 'MASCULIN' THEN 'Masculin'
        WHEN 'F' THEN 'Féminin'
        WHEN 'FEMININ' THEN 'Féminin'
        WHEN 'FÉMININ' THEN 'Féminin'
        ELSE NULL
    END,
    (
        SELECT p.id
        FROM parcours p
        WHERE p.departement_id = d.id
        ORDER BY
            CASE
                WHEN d.nom = 'Informatique' AND p.code = 'IG' THEN 0
                WHEN d.nom = 'Gestion' AND p.code = 'COMPTABILITE' THEN 0
                ELSE 1
            END,
            p.id
        LIMIT 1
    ),
    NULLIF(TRIM(e.niveau), ''),
    NULLIF(TRIM(e.ville), ''),
    NULLIF(TRIM(e.interets), ''),
    NULL,
    COALESCE(e.newsletter, 0),
    COALESCE(e.created_at, CURRENT_TIMESTAMP)
FROM etudiants e
JOIN departements d
    ON d.nom = CASE LOWER(TRIM(e.filiere))
        WHEN 'info' THEN 'Informatique'
        WHEN 'informatique' THEN 'Informatique'
        WHEN 'gestion' THEN 'Gestion'
        WHEN 'droit' THEN 'Droit'
        WHEN 'communication' THEN 'Communication'
        WHEN 'théologie' THEN 'Théologie'
        ELSE COALESCE(NULLIF(TRIM(e.filiere), ''), 'Non renseigné')
    END
WHERE NOT EXISTS (
    SELECT 1
    FROM students s
    WHERE s.numero_matricule = CONCAT('LEGACY-', e.id)
);

-- Legacy usernames cannot safely become login emails; create a new admin using register.php.
