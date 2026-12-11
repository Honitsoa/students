<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Inscriptions annuelles';
$erreur = '';
$anneeSaisie = currentAcademicYear();
$etudiantSaisi = '';
$parcoursSaisi = '';
$niveauSaisi = '';
$typeInscriptionAffiche = '';

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
    $parcoursId = filter_var($_POST['parcours_id'] ?? null, FILTER_VALIDATE_INT);
    $annee = is_string($_POST['annee_academique'] ?? null) ? trim($_POST['annee_academique']) : '';
    $niveau = is_string($_POST['niveau'] ?? null) ? trim($_POST['niveau']) : '';
    $anneeSaisie = $annee;
    $etudiantSaisi = is_string($_POST['student_id'] ?? null) ? $_POST['student_id'] : '';
    $parcoursSaisi = is_string($_POST['parcours_id'] ?? null) ? $_POST['parcours_id'] : '';
    $niveauSaisi = $niveau;
    $typeInscriptionAffiche = $niveau === ''
        ? ''
        : ($niveau === 'L1' ? 'Inscription' : 'Réinscription');
    $anneeValide = preg_match('/^(\d{4})-(\d{4})$/', $annee, $anneeParts)
        && (int)$anneeParts[2] === (int)$anneeParts[1] + 1;

    if (!$studentId || !$parcoursId || !$anneeValide) {
        $erreur = 'Sélectionnez un étudiant, un parcours et une année académique valide.';
    } elseif (!in_array($niveau, ['L1', 'L2', 'L3', 'M1', 'M2'], true)) {
        $erreur = 'Le niveau sélectionné est invalide.';
    } else {
        try {
            $pdo->beginTransaction();
            $student = $pdo->prepare('SELECT id FROM students WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
            $student->execute(['id' => $studentId]);
            if (!$student->fetch()) {
                throw new RuntimeException('L’étudiant sélectionné est introuvable.');
            }

            $existingEnrollment = $pdo->prepare(
                'SELECT id FROM inscriptions
                 WHERE student_id = :student_id AND annee_academique = :annee
                 LIMIT 1 FOR UPDATE'
            );
            $existingEnrollment->execute(['student_id' => $studentId, 'annee' => $annee]);
            if ($existingEnrollment->fetch()) {
                throw new RuntimeException(
                    'Cet étudiant est déjà inscrit pour l’année académique ' . $annee . '. Choisissez une année disponible.'
                );
            }

            $typeInscription = $niveau === 'L1' ? 'inscription' : 'reinscription';

            $pathway = $pdo->prepare('SELECT id FROM parcours WHERE id = :id AND deleted_at IS NULL');
            $pathway->execute(['id' => $parcoursId]);
            if (!$pathway->fetch()) {
                throw new RuntimeException('Le parcours sélectionné est introuvable.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO inscriptions (student_id, parcours_id, annee_academique, niveau, type_inscription)
                 VALUES (:student_id, :parcours_id, :annee, :niveau, :type_inscription)'
            );
            $insert->execute([
                'student_id' => $studentId,
                'parcours_id' => $parcoursId,
                'annee' => $annee,
                'niveau' => $niveau ?: null,
                'type_inscription' => $typeInscription
            ]);

            $update = $pdo->prepare('UPDATE students SET parcours_id = :parcours_id, niveau = :niveau WHERE id = :id');
            $update->execute([
                'parcours_id' => $parcoursId,
                'niveau' => $niveau ?: null,
                'id' => $studentId
            ]);
            $pdo->commit();

            header('Location: inscriptions.php?succes=1&type=' . urlencode($typeInscription));
            exit;
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erreur = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $erreur = $exception->getCode() === '23000'
                ? 'Cet étudiant est déjà inscrit pour cette année académique.'
                : 'La réinscription n’a pas pu être enregistrée.';
        }
    }
}

try {
    $students = $pdo->query(
        'SELECT id, numero_matricule, nom, prenom FROM students WHERE deleted_at IS NULL ORDER BY nom, prenom'
    )->fetchAll();
    $pathways = $pdo->query(
        'SELECT p.id, p.nom, d.nom AS departement FROM parcours p
         JOIN departements d ON d.id = p.departement_id
         WHERE p.deleted_at IS NULL AND d.deleted_at IS NULL
         ORDER BY d.nom, p.nom'
    )->fetchAll();
    $anneesInscriptionParEtudiant = [];
    foreach ($pdo->query('SELECT i.student_id, i.annee_academique
                          FROM inscriptions i
                          JOIN students si ON si.id = i.student_id
                          WHERE si.deleted_at IS NULL') as $inscriptionExistante) {
        $anneesInscriptionParEtudiant[(string)$inscriptionExistante['student_id']][] = $inscriptionExistante['annee_academique'];
    }

    $search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $sql = 'SELECT i.annee_academique, i.date_inscription, i.niveau, i.type_inscription, s.id AS student_id,
                   s.numero_matricule, s.nom, s.prenom, p.nom AS parcours, d.nom AS departement
            FROM inscriptions i
            JOIN students s ON s.id = i.student_id
            JOIN parcours p ON p.id = i.parcours_id
            JOIN departements d ON d.id = p.departement_id
            WHERE s.deleted_at IS NULL AND p.deleted_at IS NULL AND d.deleted_at IS NULL';
    if ($search !== '') {
        $sql .= ' AND (s.nom LIKE :nom OR s.prenom LIKE :prenom
                  OR s.numero_matricule LIKE :matricule OR i.annee_academique LIKE :annee)';
    }
    $sql .= ' ORDER BY i.annee_academique DESC, s.nom, s.prenom';
    $stmt = $pdo->prepare($sql);
    if ($search !== '') {
        $term = '%' . $search . '%';
        $stmt->execute(['nom' => $term, 'prenom' => $term, 'matricule' => $term, 'annee' => $term]);
    } else {
        $stmt->execute();
    }
    $inscriptions = $stmt->fetchAll();

    $anneeCourante = currentAcademicYear();
    preg_match('/^(\d{4})-(\d{4})$/', $anneeCourante, $anneeCouranteParts);
    $anneeDepart = (int)$anneeCouranteParts[1];
    $anneesDisponibles = [];
    foreach ($students as $student) {
        $anneeCandidate = $anneeDepart;
        $anneesEtudiant = $anneesInscriptionParEtudiant[(string)$student['id']] ?? [];
        do {
            $anneeProposee = sprintf('%04d-%04d', $anneeCandidate, $anneeCandidate + 1);
            if (in_array($anneeProposee, $anneesEtudiant, true)) {
                $anneeCandidate++;
            }
        } while (in_array($anneeProposee, $anneesEtudiant, true));
        $anneesDisponibles[(string)$student['id']] = $anneeProposee;
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger les inscriptions.');
}

require_once '../includes/header.php';
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">SUIVI ACADÉMIQUE</span>
        <h1>Inscriptions annuelles</h1>
        <p>Réinscrivez les étudiants sans modifier leur matricule permanent.</p>
    </div>
</section>

<?php if (isset($_GET['succes'])): ?>
    <div class="alert-success">
        <?= ($_GET['type'] ?? '') === 'reinscription' ? 'Réinscription enregistrée.' : 'Inscription enregistrée.' ?>
        Le matricule de l’étudiant a été conservé.
    </div>
<?php endif; ?>
<?php if ($erreur !== ''): ?>
    <div class="alert-error"><?= e($erreur) ?></div>
<?php endif; ?>

<section class="panel form-panel">
    <div class="panel-heading">
        <h2>Inscrire ou réinscrire un étudiant</h2>
        <p>Une seule inscription par étudiant et par année académique est autorisée.</p>
    </div>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="form-group">
            <label for="student-search">Rechercher un étudiant</label>
            <input id="student-search" type="search" placeholder="Nom, prénom ou matricule"
                   aria-describedby="student-search-help">
            <small id="student-search-help" class="field-help" aria-live="polite">
                <?= count($students) ?> étudiant(s) disponible(s).
            </small>
        </div>
        <div class="form-group">
            <label for="student_id">Étudiant</label>
            <select id="student_id" name="student_id" required>
                <option value="">Choisir un étudiant</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?= (int)$student['id'] ?>"
                        <?= $etudiantSaisi === (string)$student['id'] ? 'selected' : '' ?>>
                        <?= e($student['numero_matricule'] . ' — ' . $student['nom'] . ' ' . $student['prenom']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="annee_academique">Année académique</label>
            <input id="annee_academique" name="annee_academique" required pattern="\d{4}-\d{4}"
                   value="<?= e($anneeSaisie) ?>" placeholder="2026-2027" aria-describedby="annee-help">
            <small id="annee-help" class="field-help" aria-live="polite">
                Choisissez un étudiant pour proposer sa prochaine année académique disponible.
            </small>
        </div>
        <div class="form-group">
            <label for="parcours_id">Parcours de cette année</label>
            <select id="parcours_id" name="parcours_id" required>
                <option value="">Choisir un parcours</option>
                <?php foreach ($pathways as $pathway): ?>
                    <option value="<?= (int)$pathway['id'] ?>"
                        <?= $parcoursSaisi === (string)$pathway['id'] ? 'selected' : '' ?>>
                        <?= e($pathway['departement'] . ' — ' . $pathway['nom']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="niveau">Niveau</label>
            <select id="niveau" name="niveau" required>
                <option value="" <?= $niveauSaisi === '' ? 'selected' : '' ?>>Choisir un niveau</option>
                <?php foreach (['L1', 'L2', 'L3', 'M1', 'M2'] as $level): ?>
                    <option value="<?= e($level) ?>" <?= $niveauSaisi === $level ? 'selected' : '' ?>>
                        <?= e($level) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="type_inscription">Type d’opération</label>
            <input id="type_inscription" type="text" value="<?= e($typeInscriptionAffiche) ?>"
                   placeholder="Choisissez un niveau" readonly>
            <small class="field-help">L1 : Inscription ; L2, L3, M1, M2 : Réinscription.</small>
        </div>
        <div class="form-buttons full-width">
            <button type="submit" class="btn btn-primary">Enregistrer l’inscription</button>
        </div>
    </form>
</section>

<script>
    const anneesDisponibles = <?= json_encode(
        $anneesDisponibles,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;
    const rechercheEtudiant = document.getElementById('student-search');
    const aideRechercheEtudiant = document.getElementById('student-search-help');
    const etudiantSelect = document.getElementById('student_id');
    const optionsEtudiants = Array.from(etudiantSelect.options).filter(option => option.value !== '');
    const anneeInput = document.getElementById('annee_academique');
    const anneeHelp = document.getElementById('annee-help');
    const niveauSelect = document.getElementById('niveau');
    const typeInscriptionInput = document.getElementById('type_inscription');

    function normaliserRecherche(valeur) {
        return valeur.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase();
    }

    rechercheEtudiant.addEventListener('input', () => {
        const recherche = normaliserRecherche(rechercheEtudiant.value.trim());
        let nombreResultats = 0;

        optionsEtudiants.forEach(option => {
            const correspond = normaliserRecherche(option.textContent).includes(recherche);
            option.hidden = !correspond;
            if (correspond) {
                nombreResultats++;
            }
        });

        aideRechercheEtudiant.textContent = recherche === ''
            ? `${nombreResultats} étudiant(s) disponible(s).`
            : `${nombreResultats} étudiant(s) trouvé(s).`;
    });

    function actualiserTypeInscription() {
        typeInscriptionInput.value = niveauSelect.value === ''
            ? ''
            : (niveauSelect.value === 'L1' ? 'Inscription' : 'Réinscription');
    }

    etudiantSelect.addEventListener('change', () => {
        const anneeProposee = anneesDisponibles[etudiantSelect.value];
        if (anneeProposee) {
            anneeInput.value = anneeProposee;
            anneeHelp.textContent = `Prochaine année disponible : ${anneeProposee}. Vous pouvez la modifier.`;
        } else {
            anneeInput.value = <?= json_encode(currentAcademicYear()) ?>;
            anneeHelp.textContent = 'Choisissez un étudiant pour proposer sa prochaine année académique disponible.';
        }
    });
    niveauSelect.addEventListener('change', actualiserTypeInscription);

    if (etudiantSelect.value !== '' || niveauSelect.value !== '') {
        actualiserTypeInscription();
    }
</script>

<section class="panel">
    <div class="panel-heading"><h2>Historique des inscriptions</h2></div>
    <form method="get" class="search-form">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Rechercher matricule, étudiant ou année">
        <button type="submit" class="btn btn-primary">Rechercher</button>
        <a href="inscriptions.php" class="btn btn-light">Réinitialiser</a>
    </form>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Année</th><th>Opération</th><th>Matricule</th><th>Étudiant</th><th>Département</th><th>Parcours</th><th>Niveau</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($inscriptions as $inscription): ?>
                <tr>
                    <td><?= e($inscription['annee_academique']) ?></td>
                    <td><?= $inscription['type_inscription'] === 'reinscription' ? 'Réinscription' : 'Inscription' ?></td>
                    <td><?= e($inscription['numero_matricule']) ?></td>
                    <td><?= e($inscription['nom'] . ' ' . $inscription['prenom']) ?></td>
                    <td><?= e($inscription['departement']) ?></td>
                    <td><?= e($inscription['parcours']) ?></td>
                    <td><?= e($inscription['niveau'] ?: '—') ?></td>
                    <td><?= e(date('d/m/Y', strtotime($inscription['date_inscription']))) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$inscriptions): ?><tr><td class="empty-message" colspan="8">Aucune inscription trouvée.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once '../includes/footer.php'; ?>
