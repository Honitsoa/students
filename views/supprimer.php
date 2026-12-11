
<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Supprimer un étudiant';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: liste.php');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = :id AND deleted_at IS NULL");
    $stmt->execute(['id' => $id]);
    $etudiant = $stmt->fetch();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Impossible de charger le dossier à supprimer.");
}

if (!$etudiant) {
    header('Location: liste.php?erreur=introuvable');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);

    try {
        $stmt = $pdo->prepare("UPDATE students SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL");
        $stmt->execute(['id' => $id]);

        header('Location: liste.php?suppression=success');
        exit;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        header('Location: liste.php?erreur=suppression');
        exit;
    }

}

require_once '../includes/header.php';

?>

<section class="page-heading">
    <div>
        <span class="eyebrow">CONFIRMATION</span>
        <h1>Supprimer un étudiant</h1>
        <p>Vérifiez les informations avant de confirmer.</p>
    </div>
</section>

<section class="panel confirmation-panel">

    <div class="warning-icon">!</div>

    <h2>Confirmer la suppression</h2>

    <p>
        Voulez-vous vraiment supprimer le dossier de
        <strong>
            <?= htmlspecialchars(
                $etudiant['nom'] . ' ' . $etudiant['prenom'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </strong> ?
    </p>

    <p class="warning-text">
        L’étudiant sera déplacé dans la corbeille. Vous pourrez le restaurer ou le supprimer définitivement.
    </p>

    <form method="POST" class="form-buttons">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

        <button type="submit" class="btn btn-danger">
            Oui, supprimer
        </button>

        <a href="liste.php" class="btn btn-light">
            Non, annuler
        </a>

    </form>

</section>

<?php require_once '../includes/footer.php'; ?>
