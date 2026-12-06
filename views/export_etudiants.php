<?php

require_once '../config/auth.php';
require_once '../config/database.php';

$recherche = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$where = '';
$searchParams = [];

if ($recherche !== '') {
    $where = "WHERE s.nom LIKE :nom OR s.prenom LIKE :prenom OR s.email LIKE :email
              OR d.nom LIKE :departement OR p.nom LIKE :parcours
              OR s.numero_matricule LIKE :matricule";
    $mot = '%' . $recherche . '%';
    $searchParams = [
        'nom' => $mot,
        'prenom' => $mot,
        'email' => $mot,
        'departement' => $mot,
        'parcours' => $mot,
        'matricule' => $mot
    ];
}

$temporaryFile = fopen('php://temp/maxmemory:5242880', 'w+b');
if ($temporaryFile === false) {
    http_response_code(500);
    exit("Impossible de préparer le fichier CSV.");
}

try {
    $stmt = $pdo->prepare(
        "SELECT s.numero_matricule, s.nom, s.prenom, s.email, s.telephone,
                d.nom AS departement, p.nom AS parcours, s.niveau, s.photo
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         JOIN departements d ON d.id = p.departement_id
         $where
         ORDER BY s.id DESC"
    );
    $stmt->execute($searchParams);

    if (fwrite($temporaryFile, "\xEF\xBB\xBF") !== 3) {
        throw new RuntimeException('Impossible d’écrire le fichier CSV.');
    }
    if (fputcsv($temporaryFile, ['Matricule', 'Nom', 'Prénom', 'Email', 'Téléphone', 'Département', 'Parcours', 'Niveau', 'Photo'], ',', '"', '') === false) {
        throw new RuntimeException('Impossible d’écrire les en-têtes du fichier CSV.');
    }

    while ($etudiant = $stmt->fetch()) {
        $ligne = [];
        foreach ([
            'numero_matricule',
            'nom',
            'prenom',
            'email',
            'telephone',
            'departement',
            'parcours',
            'niveau',
            'photo'
        ] as $champ) {
            $valeur = (string)($etudiant[$champ] ?? '');
            if (preg_match('/^[\x00-\x20]*[=+\-@]/', $valeur) === 1) {
                $valeur = "'" . $valeur;
            }
            $ligne[] = $valeur;
        }

        if (fputcsv($temporaryFile, $ligne, ',', '"', '') === false) {
            throw new RuntimeException('Impossible d’écrire une ligne du fichier CSV.');
        }
    }

    $contentLength = ftell($temporaryFile);
    if ($contentLength === false) {
        throw new RuntimeException('Impossible de mesurer le fichier CSV.');
    }
    rewind($temporaryFile);
} catch (PDOException | RuntimeException $e) {
    fclose($temporaryFile);
    error_log($e->getMessage());
    http_response_code(500);
    exit("Impossible de générer le fichier CSV.");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="liste_etudiants_' . date('Ymd_His') . '.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
header('Content-Length: ' . (string)$contentLength);
fpassthru($temporaryFile);
fclose($temporaryFile);
