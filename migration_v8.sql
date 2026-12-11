USE gestion_etudiants;

START TRANSACTION;

UPDATE departements
SET matricule_prefix = 7000
WHERE nom IN ('Langue Anglaise', 'English Language', 'Anglais')
  AND matricule_prefix <> 7000;

INSERT INTO departements (nom, matricule_prefix)
SELECT 'Langue Anglaise', 7000
WHERE NOT EXISTS (
    SELECT 1
    FROM departements
    WHERE nom IN ('Langue Anglaise', 'English Language', 'Anglais')
);

CREATE TEMPORARY TABLE english_matricule_remap (
    student_id INT PRIMARY KEY,
    matricule VARCHAR(50) NOT NULL
);

INSERT INTO english_matricule_remap (student_id, matricule)
SELECT s.id,
       CAST(6999 + ROW_NUMBER() OVER (ORDER BY s.id) AS CHAR)
FROM students s
JOIN parcours p ON p.id = s.parcours_id
JOIN departements d ON d.id = p.departement_id
WHERE d.nom IN ('Langue Anglaise', 'English Language', 'Anglais');

UPDATE students s
JOIN english_matricule_remap remap ON remap.student_id = s.id
SET s.numero_matricule = CONCAT('ENGLISH-TMP-', s.id);

UPDATE students s
JOIN parcours p ON p.id = s.parcours_id
JOIN departements d ON d.id = p.departement_id
JOIN english_matricule_remap remap ON remap.student_id = s.id
SET s.numero_matricule = remap.matricule;

DROP TEMPORARY TABLE english_matricule_remap;

COMMIT;
