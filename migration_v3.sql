USE gestion_etudiants;

-- Run once on installations using the previous four-table schema.
ALTER TABLE departements
    ADD COLUMN matricule_prefix INT UNSIGNED NOT NULL DEFAULT 60000;

UPDATE departements
SET matricule_prefix = CASE nom
    WHEN 'Théologie' THEN 10000
    WHEN 'Gestion' THEN 20000
    WHEN 'Informatique' THEN 30000
    WHEN 'Droit' THEN 40000
    WHEN 'Communication' THEN 50000
    ELSE 60000 + id
END;

ALTER TABLE departements
    ADD UNIQUE KEY uq_departements_matricule_prefix (matricule_prefix);

INSERT INTO departements (nom, matricule_prefix)
VALUES ('Théologie', 10000)
ON DUPLICATE KEY UPDATE matricule_prefix = VALUES(matricule_prefix);

INSERT INTO parcours (departement_id, code, nom)
SELECT id, 'THEOLOGIE', 'Théologie'
FROM departements
WHERE nom = 'Théologie'
ON DUPLICATE KEY UPDATE nom = VALUES(nom);

ALTER TABLE users
    ADD COLUMN role ENUM('admin', 'secretaire') NOT NULL DEFAULT 'admin';

CREATE TABLE IF NOT EXISTS inscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    parcours_id INT NOT NULL,
    annee_academique VARCHAR(9) NOT NULL,
    niveau VARCHAR(50) NULL,
    date_inscription TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inscription_etudiant_annee (student_id, annee_academique),
    KEY idx_inscriptions_parcours (parcours_id),
    CONSTRAINT fk_inscriptions_student
        FOREIGN KEY (student_id) REFERENCES students(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_inscriptions_parcours
        FOREIGN KEY (parcours_id) REFERENCES parcours(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO inscriptions (student_id, parcours_id, annee_academique, niveau)
SELECT id, parcours_id,
       CONCAT(
           IF(MONTH(CURRENT_DATE) >= 8, YEAR(CURRENT_DATE), YEAR(CURRENT_DATE) - 1),
           '-',
           IF(MONTH(CURRENT_DATE) >= 8, YEAR(CURRENT_DATE) + 1, YEAR(CURRENT_DATE))
       ),
       niveau
FROM students;
