USE gestion_etudiants;

-- Run once when upgrading from the first four-table schema.
-- Existing students keep their parcours; department is derived through parcours.
ALTER TABLE students
    DROP FOREIGN KEY fk_students_departement,
    DROP FOREIGN KEY fk_students_parcours,
    DROP COLUMN departement_id,
    ADD COLUMN photo VARCHAR(255) NULL AFTER interets,
    ADD CONSTRAINT fk_students_parcours
        FOREIGN KEY (parcours_id) REFERENCES parcours(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

ALTER TABLE parcours
    DROP INDEX code,
    DROP INDEX uq_parcours_id_departement,
    ADD UNIQUE KEY uq_parcours_departement_code (departement_id, code);

CREATE INDEX idx_students_date_creation ON students (date_creation);
