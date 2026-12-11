USE gestion_etudiants;

START TRANSACTION;

UPDATE departements
SET matricule_prefix = 6000
WHERE nom = 'Nursing'
  AND matricule_prefix <> 6000;

INSERT INTO departements (nom, matricule_prefix)
SELECT 'Nursing', 6000
WHERE NOT EXISTS (
    SELECT 1
    FROM departements
    WHERE nom = 'Nursing'
);

CREATE TEMPORARY TABLE nursing_matricule_remap (
    student_id INT PRIMARY KEY,
    matricule VARCHAR(50) NOT NULL
);

INSERT INTO nursing_matricule_remap (student_id, matricule)
SELECT s.id,
       CAST(5999 + ROW_NUMBER() OVER (ORDER BY s.id) AS CHAR)
FROM students s
JOIN parcours p ON p.id = s.parcours_id
JOIN departements d ON d.id = p.departement_id
WHERE d.nom = 'Nursing';

UPDATE students s
JOIN nursing_matricule_remap remap ON remap.student_id = s.id
SET s.numero_matricule = CONCAT('NURSING-TMP-', s.id);

UPDATE students s
JOIN parcours p ON p.id = s.parcours_id
JOIN departements d ON d.id = p.departement_id
JOIN nursing_matricule_remap remap ON remap.student_id = s.id
SET s.numero_matricule = remap.matricule;

DROP TEMPORARY TABLE nursing_matricule_remap;

COMMIT;
