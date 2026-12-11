CREATE DATABASE IF NOT EXISTS gestion_etudiants
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE gestion_etudiants;

CREATE TABLE IF NOT EXISTS departements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL UNIQUE,
    matricule_prefix INT UNSIGNED NOT NULL UNIQUE,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    KEY idx_departements_deleted_at (deleted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parcours (
    id INT AUTO_INCREMENT PRIMARY KEY,
    departement_id INT NOT NULL,
    code VARCHAR(50) NOT NULL,
    nom VARCHAR(150) NOT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_parcours_departement_code (departement_id, code),
    KEY idx_parcours_deleted_at (deleted_at),
    CONSTRAINT fk_parcours_departement
        FOREIGN KEY (departement_id) REFERENCES departements(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero_matricule VARCHAR(50) NOT NULL UNIQUE,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    telephone VARCHAR(30) NULL,
    date_naissance DATE NULL,
    sexe VARCHAR(20) NULL,
    parcours_id INT NOT NULL,
    niveau VARCHAR(50) NULL,
    ville VARCHAR(100) NULL,
    interets TEXT NULL,
    photo VARCHAR(255) NULL,
    newsletter TINYINT(1) NOT NULL DEFAULT 0,
    date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    KEY idx_students_parcours (parcours_id),
    KEY idx_students_date_creation (date_creation),
    KEY idx_students_deleted_at (deleted_at),
    CONSTRAINT fk_students_parcours
        FOREIGN KEY (parcours_id) REFERENCES parcours(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'secretaire') NOT NULL DEFAULT 'secretaire',
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    KEY idx_users_deleted_at (deleted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    parcours_id INT NOT NULL,
    annee_academique VARCHAR(9) NOT NULL,
    niveau VARCHAR(50) NULL,
    type_inscription ENUM('inscription', 'reinscription') NOT NULL DEFAULT 'inscription',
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

INSERT INTO departements (nom, matricule_prefix) VALUES
    ('Théologie', 10000),
    ('Gestion', 20000),
    ('Informatique', 30000),
    ('Droit', 40000),
    ('Communication', 50000),
    ('Nursing', 6000),
    ('Langue Anglaise', 7000)
ON DUPLICATE KEY UPDATE
    nom = VALUES(nom),
    matricule_prefix = VALUES(matricule_prefix);

INSERT INTO parcours (departement_id, code, nom)
SELECT d.id, p.code, p.nom
FROM departements d
JOIN (
    SELECT 'Informatique' AS departement, 'IG' AS code, 'Informatique de Gestion (IG)' AS nom
    UNION ALL SELECT 'Informatique', 'RSI', 'Réseaux et Systèmes Informatiques (RSI)'
    UNION ALL SELECT 'Informatique', 'DEV', 'Développement'
    UNION ALL SELECT 'Gestion', 'COMPTABILITE', 'Comptabilité'
    UNION ALL SELECT 'Gestion', 'FINANCE', 'Finance'
    UNION ALL SELECT 'Gestion', 'MARKETING', 'Marketing'
    UNION ALL SELECT 'Gestion', 'GESTION_ENTREPRISE', 'Gestion des entreprises'
    UNION ALL SELECT 'Droit', 'DROIT_PRIVE', 'Droit privé'
    UNION ALL SELECT 'Droit', 'DROIT_PUBLIC', 'Droit public'
    UNION ALL SELECT 'Communication', 'DIGITAL', 'Communication digitale'
    UNION ALL SELECT 'Communication', 'JOURNALISME', 'Journalisme'
    UNION ALL SELECT 'Communication', 'RELATIONS_PUBLIQUES', 'Relations publiques'
    UNION ALL SELECT 'Théologie', 'THEOLOGIE', 'Biblique'
    UNION ALL SELECT 'Théologie', 'PASTORALE', 'Pastorale'
    UNION ALL SELECT 'Langue Anglaise', 'ANGLAIS', 'Anglais'
) p ON p.departement = d.nom
ON DUPLICATE KEY UPDATE nom = VALUES(nom);

INSERT IGNORE INTO students
    (numero_matricule, nom, prenom, email, sexe, parcours_id, niveau, ville)
SELECT e.matricule, e.nom, e.prenom, e.email, e.sexe, p.id, e.niveau, e.ville
FROM (
    SELECT '30000' matricule, 'Rakoto' nom, 'Andry' prenom, 'andry.rakoto@example.org' email, 'Masculin' sexe, 'IG' code, 'L1' niveau, 'Antananarivo' ville
    UNION ALL SELECT '30001', 'Rabe', 'Mialy', 'mialy.rabe@example.org', 'Féminin', 'RSI', 'L1', 'Toamasina'
    UNION ALL SELECT '30002', 'Randria', 'Hery', 'hery.randria@example.org', 'Masculin', 'DEV', 'L2', 'Fianarantsoa'
    UNION ALL SELECT '30003', 'Rasoanaivo', 'Noro', 'noro.rasoanaivo@example.org', 'Féminin', 'IG', 'L2', 'Antsirabe'
    UNION ALL SELECT '30004', 'Razanakoto', 'Tiana', 'tiana.razanakoto@example.org', 'Masculin', 'RSI', 'L3', 'Mahajanga'
    UNION ALL SELECT '30005', 'Andrianina', 'Lova', 'lova.andrianina@example.org', 'Féminin', 'DEV', 'L1', 'Antananarivo'
    UNION ALL SELECT '30006', 'Rakotomalala', 'Fetra', 'fetra.rakotomalala@example.org', 'Masculin', 'IG', 'M1', 'Toamasina'
    UNION ALL SELECT '30007', 'Raharisoa', 'Voahirana', 'voahirana.raharisoa@example.org', 'Féminin', 'RSI', 'L2', 'Toliara'
    UNION ALL SELECT '30008', 'Raveloson', 'Mamy', 'mamy.raveloson@example.org', 'Masculin', 'DEV', 'L3', 'Antananarivo'
    UNION ALL SELECT '30009', 'Rafidimanana', 'Soa', 'soa.rafidimanana@example.org', 'Féminin', 'IG', 'M2', 'Antsirabe'
    UNION ALL SELECT '10000', 'Rakotoarisoa', 'Faneva', 'faneva.rakotoarisoa@example.org', 'Masculin', 'THEOLOGIE', 'L1', 'Antananarivo'
    UNION ALL SELECT '10001', 'Ravelojaona', 'Hasina', 'hasina.ravelojaona@example.org', 'Féminin', 'THEOLOGIE', 'L1', 'Fianarantsoa'
    UNION ALL SELECT '10002', 'Andriamihaja', 'Toky', 'toky.andriamihaja@example.org', 'Masculin', 'THEOLOGIE', 'L2', 'Toamasina'
    UNION ALL SELECT '10003', 'Rasolo', 'Fara', 'fara.rasolo@example.org', 'Féminin', 'THEOLOGIE', 'L2', 'Antsirabe'
    UNION ALL SELECT '10004', 'Ratsimbazafy', 'Manda', 'manda.ratsimbazafy@example.org', 'Masculin', 'THEOLOGIE', 'L3', 'Mahajanga'
    UNION ALL SELECT '10005', 'Razanadrakoto', 'Lalaina', 'lalaina.razanadrakoto@example.org', 'Féminin', 'THEOLOGIE', 'L1', 'Toliara'
    UNION ALL SELECT '10006', 'Andriamanantena', 'Bako', 'bako.andriamanantena@example.org', 'Féminin', 'THEOLOGIE', 'M1', 'Antananarivo'
    UNION ALL SELECT '10007', 'Rafalimanana', 'Solo', 'solo.rafalimanana@example.org', 'Masculin', 'THEOLOGIE', 'L2', 'Fianarantsoa'
    UNION ALL SELECT '10008', 'Razanakolona', 'Aina', 'aina.razanakolona@example.org', 'Féminin', 'THEOLOGIE', 'L3', 'Toamasina'
    UNION ALL SELECT '10009', 'Rakotondrabe', 'Njaka', 'njaka.rakotondrabe@example.org', 'Masculin', 'THEOLOGIE', 'M2', 'Antananarivo'
) e
JOIN parcours p ON p.code = e.code
JOIN departements d ON d.id = p.departement_id
WHERE d.nom = IF(e.code = 'THEOLOGIE', 'Théologie', 'Informatique');

INSERT IGNORE INTO inscriptions (student_id, parcours_id, annee_academique, niveau)
SELECT s.id, s.parcours_id,
       CONCAT(
           IF(MONTH(CURRENT_DATE) >= 8, YEAR(CURRENT_DATE), YEAR(CURRENT_DATE) - 1),
           '-',
           IF(MONTH(CURRENT_DATE) >= 8, YEAR(CURRENT_DATE) + 1, YEAR(CURRENT_DATE))
       ),
       s.niveau
FROM students s
WHERE s.email LIKE '%@example.org';
