USE gestion_etudiants;

START TRANSACTION;

INSERT INTO parcours (departement_id, code, nom)
SELECT d.id, 'ANGLAIS', 'Anglais'
FROM departements d
WHERE d.nom IN ('Langue Anglaise', 'English Language', 'Anglais')
  AND d.deleted_at IS NULL
ON DUPLICATE KEY UPDATE nom = VALUES(nom);

COMMIT;
