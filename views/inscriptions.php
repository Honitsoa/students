<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Inscriptions annuelles';
$erreur = '';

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

    if (!$studentId || !$parcoursId || !preg_match('/^\d{4}-\d{4}$/', $annee)) {
        $erreur = 'Sélectionnez un étudiant, un parcours et une année académique valide.';
    } elseif ($niveau !== '' && !in_array($niveau, ['L1', 'L2', 'L3', 'M1', 'M2'], true)) {
        $erreur = 'Le niveau sélectionné est invalide.';
    } else {
        try {
            $pdo->beginTransaction();
            $student = $pdo->prepare('SELECT id FROM students WHERE id = :id FOR UPDATE');
            $student->execute(['id' => $studentId]);
            if (!$student->fetch()) {
                throw new RuntimeException('L’étudiant sélectionné est introuvable.');
            }

            $pathway = $pdo->prepare('SELECT id FROM parcours WHERE id = :id');
            $pathway->execute(['id' => $parcoursId]);
            if (!$pathway->fetch()) {
                throw new RuntimeException('Le parcours sélectionné est introuvable.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO inscriptions (student_id, parcours_id, annee_academique, niveau)
                 VALUES (:student_id, :parcours_id, :annee, :niveau)'
            );
            $insert->execute([
                'student_id' => $studentId,
                'parcours_id' => $parcoursId,
                'annee' => $annee,
                'niveau' => $niveau ?: null
            ]);

            $update = $pdo->prepare('UPDATE students SET parcours_id = :parcours_id, niveau = :niveau WHERE id = :id');
            $update->execute([
                'parcours_id' => $parcoursId,
                'niveau' => $niveau ?: null,
                'id' => $studentId
            ]);
            $pdo->commit();

            header('Location: inscriptions.php?succes=1');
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
    $students = $pdo->query('SELECT id, numero_matricule, nom, prenom FROM students ORDER BY nom, prenom')->fetchAll();
    $pathways = $pdo->query(
        'SELECT p.id, p.nom, d.nom AS departement FROM parcours p
         JOIN departements d ON d.id = p.departement_id ORDER BY d.nom, p.nom'
    )->fetchAll();

    $search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $sql = 'SELECT i.annee_academique, i.date_inscription, i.niveau, s.id AS student_id,
                   s.numero_matricule, s.nom, s.prenom, p.nom AS parcours, d.nom AS departement
            FROM inscriptions i
            JOIN students s ON s.id = i.student_id
            JOIN parcours p ON p.id = i.parcours_id
            JOIN departements d ON d.id = p.departement_id';
    if ($search !== '') {
        $sql .= ' WHERE s.nom LIKE :nom OR s.prenom LIKE :prenom
                  OR s.numero_matricule LIKE :matricule OR i.annee_academique LIKE :annee';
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
    <div class="alert-success">Inscription enregistrée. Le matricule de l’étudiant a été conservé.</div>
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
            <label for="student_id">Étudiant</label>
            <select id="student_id" name="student_id" required>
                <option value="">Choisir un étudiant</option>
                <?php foreach ($students as $student): ?>
                    <option value="<?= (int)$student['id'] ?>">
                        <?= e($student['numero_matricule'] . ' — ' . $student['nom'] . ' ' . $student['prenom']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="annee_academique">Année académique</label>
            <input id="annee_academique" name="annee_academique" required pattern="\d{4}-\d{4}"
                   value="<?= e(currentAcademicYear()) ?>" placeholder="2026-2027">
        </div>
        <div class="form-group">
            <label for="parcours_id">Parcours de cette année</label>
            <select id="parcours_id" name="parcours_id" required>
                <option value="">Choisir un parcours</option>
                <?php foreach ($pathways as $pathway): ?>
                    <option value="<?= (int)$pathway['id'] ?>"><?= e($pathway['departement'] . ' — ' . $pathway['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="niveau">Niveau</label>
            <select id="niveau" name="niveau">
                <option value="">Non renseigné</option>
                <?php foreach (['L1', 'L2', 'L3', 'M1', 'M2'] as $level): ?>
                    <option value="<?= e($level) ?>"><?= e($level) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-buttons full-width">
            <button type="submit" class="btn btn-primary">Enregistrer l’inscription</button>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading"><h2>Historique des inscriptions</h2></div>
    <form method="get" class="search-form">
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Rechercher matricule, étudiant ou année">
        <button type="submit" class="btn btn-primary">Rechercher</button>
        <a href="inscriptions.php" class="btn btn-light">Réinitialiser</a>
    </form>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Année</th><th>Matricule</th><th>Étudiant</th><th>Département</th><th>Parcours</th><th>Niveau</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($inscriptions as $inscription): ?>
                <tr>
                    <td><?= e($inscription['annee_academique']) ?></td>
                    <td><?= e($inscription['numero_matricule']) ?></td>
                    <td><?= e($inscription['nom'] . ' ' . $inscription['prenom']) ?></td>
                    <td><?= e($inscription['departement']) ?></td>
                    <td><?= e($inscription['parcours']) ?></td>
                    <td><?= e($inscription['niveau'] ?: '—') ?></td>
                    <td><?= e(date('d/m/Y', strtotime($inscription['date_inscription']))) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$inscriptions): ?><tr><td class="empty-message" colspan="7">Aucune inscription trouvée.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once '../includes/footer.php'; ?>
