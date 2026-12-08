USE gestion_etudiants;

START TRANSACTION;

ALTER TABLE inscriptions
    ADD COLUMN type_inscription ENUM('inscription', 'reinscription')
        NOT NULL DEFAULT 'inscription'
        AFTER niveau;

UPDATE inscriptions i
JOIN inscriptions i2
  ON i2.student_id = i.student_id
 AND (
     i2.annee_academique < i.annee_academique
     OR (i2.annee_academique = i.annee_academique AND i2.id < i.id)
 )
SET i.type_inscription = 'reinscription';

COMMIT;
