USE gestion_etudiants;

START TRANSACTION;

ALTER TABLE students
    ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER date_creation,
    ADD INDEX idx_students_deleted_at (deleted_at);

COMMIT;
