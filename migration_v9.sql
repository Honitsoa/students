USE gestion_etudiants;

ALTER TABLE departements
    ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER matricule_prefix,
    ADD INDEX idx_departements_deleted_at (deleted_at);

ALTER TABLE parcours
    ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER nom,
    ADD INDEX idx_parcours_deleted_at (deleted_at);

ALTER TABLE users
    ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER role,
    ADD INDEX idx_users_deleted_at (deleted_at);
