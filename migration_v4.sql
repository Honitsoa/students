USE gestion_etudiants;

START TRANSACTION;

DELETE d
FROM departements AS d
WHERE d.nom NOT IN ('Théologie', 'Gestion', 'Informatique', 'Droit', 'Communication')
  AND NOT EXISTS (
      SELECT 1
      FROM parcours AS p
      WHERE p.departement_id = d.id
  );

UPDATE parcours AS p
JOIN departements AS d ON d.id = p.departement_id
SET p.nom = 'Biblique'
WHERE d.nom = 'Théologie'
  AND p.code = 'THEOLOGIE';

INSERT INTO parcours (departement_id, code, nom)
SELECT d.id, 'PASTORALE', 'Pastorale'
FROM departements AS d
WHERE d.nom = 'Théologie'
  AND NOT EXISTS (
      SELECT 1
      FROM parcours AS p
      WHERE p.departement_id = d.id
        AND p.code = 'PASTORALE'
  );

COMMIT;
