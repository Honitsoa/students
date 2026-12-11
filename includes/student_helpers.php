<?php

function studentPostString(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

function isValidBirthDate(string $date): bool
{
    if ($date === '') {
        return true;
    }

    $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $dateErrors = DateTimeImmutable::getLastErrors();

    return $birthDate !== false
        && $birthDate->format('Y-m-d') === $date
        && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
        && $birthDate < new DateTimeImmutable('today');
}

function currentAcademicYear(): string
{
    $today = new DateTimeImmutable();
    $startYear = (int)$today->format('n') >= 8
        ? (int)$today->format('Y')
        : (int)$today->format('Y') - 1;

    return $startYear . '-' . ($startYear + 1);
}

function nextStudentMatricule(PDO $pdo, int $departementId, bool $lock = false): string
{
    $departmentSql = 'SELECT matricule_prefix FROM departements WHERE id = :id AND deleted_at IS NULL';
    if ($lock) {
        $departmentSql .= ' FOR UPDATE';
    }

    $department = $pdo->prepare($departmentSql);
    $department->execute(['id' => $departementId]);
    $prefix = $department->fetchColumn();

    if ($prefix === false) {
        throw new RuntimeException('Le département sélectionné est introuvable.');
    }

    $start = (int)$prefix;
    if ($start === 6000) {
        $end = 6999;
    } elseif ($start === 7000) {
        $end = 7999;
    } elseif ($start === 8000) {
        $end = 8999;
    } elseif ($start === 9000) {
        $end = 9999;
    } elseif ($start >= 10000 && $start <= 99000) {
        $end = $start + 999;
    } else {
        throw new RuntimeException('Aucune plage de matricules valide n’est définie pour ce département.');
    }

    $stmt = $pdo->prepare(
        "SELECT MAX(CAST(s.numero_matricule AS UNSIGNED))
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         WHERE p.departement_id = :departement_id
           AND p.deleted_at IS NULL
           AND s.deleted_at IS NULL
           AND s.numero_matricule REGEXP '^[0-9]+$'
           AND CAST(s.numero_matricule AS UNSIGNED) BETWEEN :start AND :end"
    );
    $stmt->execute([
        'departement_id' => $departementId,
        'start' => $start,
        'end' => $end
    ]);
    $lastNumber = $stmt->fetchColumn();
    $nextNumber = max($start, (int)$lastNumber + 1);

    if ($nextNumber > $end) {
        throw new RuntimeException('La plage de matricules de ce département est complète.');
    }

    return (string)$nextNumber;
}

function generateStudentMatricule(PDO $pdo, int $departementId): string
{
    return nextStudentMatricule($pdo, $departementId, true);
}

function saveStudentPhoto(?array $upload): ?string
{
    if ($upload === null) {
        return null;
    }

    if (!isset($upload['error']) || is_array($upload['error'])) {
        throw new RuntimeException('Le fichier image reçu est invalide.');
    }

    if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('La photo ne doit pas dépasser 2 Mo.');
    }

    if ($upload['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Le téléversement de la photo a échoué. Réessayez.');
    }

    if (($upload['size'] ?? 0) < 1 || $upload['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('La photo ne doit pas dépasser 2 Mo.');
    }

    $temporaryPath = $upload['tmp_name'] ?? '';
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('Le fichier image envoyé est invalide.');
    }

    if (!function_exists('getimagesize') || !class_exists('finfo')) {
        throw new RuntimeException('La vérification sécurisée des images n’est pas disponible sur le serveur.');
    }

    $imageInfo = getimagesize($temporaryPath);
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($temporaryPath);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (
        $imageInfo === false ||
        !isset($extensions[$mimeType]) ||
        ($imageInfo['mime'] ?? '') !== $mimeType ||
        $imageInfo[0] < 80 ||
        $imageInfo[1] < 80
    ) {
        throw new RuntimeException('Choisissez une image JPG, PNG ou WebP d’au moins 80 × 80 pixels.');
    }

    $relativeDirectory = 'uploads/students';
    $absoluteDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'students';

    if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0755, true) && !is_dir($absoluteDirectory)) {
        throw new RuntimeException('Le dossier de stockage des photos n’est pas accessible.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    if (!move_uploaded_file($temporaryPath, $absoluteDirectory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('La photo n’a pas pu être enregistrée. Vérifiez les permissions du dossier.');
    }

    return $relativeDirectory . '/' . $filename;
}

function deleteStudentPhoto(?string $relativePath): void
{
    $prefix = 'uploads/students/';
    if ($relativePath === null || strpos($relativePath, $prefix) !== 0) {
        return;
    }

    $filename = substr($relativePath, strlen($prefix));
    if ($filename === '' || basename($filename) !== $filename) {
        error_log('Student photo path rejected during deletion.');
        return;
    }

    $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'students' . DIRECTORY_SEPARATOR . $filename;
    if (is_file($absolutePath) && !unlink($absolutePath)) {
        error_log('Unable to delete student photo: ' . $absolutePath);
    }
}
