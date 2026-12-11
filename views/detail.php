
<?php

require_once '../config/auth.php';
require_once '../config/database.php';

$titre = 'Détails étudiant';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: liste.php');
    exit;
}

try {
    $stmt = $pdo->prepare(
            "SELECT s.*, d.nom AS departement, p.nom AS parcours
             FROM students s
             JOIN parcours p ON p.id = s.parcours_id
             JOIN departements d ON d.id = p.departement_id
             WHERE s.id = :id AND s.deleted_at IS NULL
               AND p.deleted_at IS NULL AND d.deleted_at IS NULL"
    );
    $stmt->execute(['id' => $id]);
    $etudiant = $stmt->fetch();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Impossible de charger le dossier étudiant.");
}

if (!$etudiant) {
    header('Location: liste.php?erreur=introuvable');
    exit;
}

require_once '../includes/header.php';

?>

<section class="page-heading">
    <div>
        <span class="eyebrow">DOSSIER ÉTUDIANT</span>
        <h1>Détails de l'étudiant</h1>
        <p>Consultation des informations personnelles et académiques.</p>
    </div>

    <a href="liste.php" class="btn btn-light">← Retour</a>
</section>

<section class="panel details-panel">

    <div class="details-header">
        <?php if (!empty($etudiant['photo'])): ?>
            <div class="photo-frame photo-frame--profile">
                <img src="../<?= e($etudiant['photo']) ?>" alt="Photo de <?= e($etudiant['prenom']) ?>">
            </div>
        <?php else: ?>
            <div class="photo-frame photo-frame--profile"><?= e(strtoupper(substr($etudiant['prenom'], 0, 1))) ?></div>
        <?php endif; ?>

        <div>
            <h2><?= e($etudiant['nom'] . ' ' . $etudiant['prenom']) ?></h2>
            <p><?= e($etudiant['numero_matricule']) ?></p>
        </div>
    </div>

    <h3 class="form-section-title">Informations personnelles</h3>

    <div class="details-grid">

        <div><span>Identifiant</span><strong><?= e($etudiant['id']) ?></strong></div>
        <div><span>Matricule</span><strong><?= e($etudiant['numero_matricule']) ?></strong></div>
        <div><span>Nom</span><strong><?= e($etudiant['nom']) ?></strong></div>
        <div><span>Prénom</span><strong><?= e($etudiant['prenom']) ?></strong></div>
        <div><span>Email</span><strong><?= e($etudiant['email']) ?></strong></div>
        <div><span>Téléphone</span><strong><?= e($etudiant['telephone'] ?: 'Non renseigné') ?></strong></div>
        <div><span>Date de naissance</span><strong><?= e($etudiant['date_naissance'] ? date('d/m/Y', strtotime($etudiant['date_naissance'])) : 'Non renseignée') ?></strong></div>
        <div><span>Sexe</span><strong><?= e($etudiant['sexe'] ?: 'Non renseigné') ?></strong></div>
        <div><span>Ville</span><strong><?= e($etudiant['ville'] ?: 'Non renseignée') ?></strong></div>

    </div>

    <h3 class="form-section-title">Informations académiques</h3>

    <div class="details-grid">

        <div><span>Département</span><strong><?= e($etudiant['departement']) ?></strong></div>
        <div><span>Parcours</span><strong><?= e($etudiant['parcours']) ?></strong></div>
        <div><span>Niveau</span><strong><?= e($etudiant['niveau'] ?: 'Non renseigné') ?></strong></div>
        <div><span>Centres d'intérêt</span><strong><?= nl2br(e($etudiant['interets'] ?: 'Non renseignés')) ?></strong></div>
        <div><span>Newsletter</span><strong><?= $etudiant['newsletter'] ? 'Oui' : 'Non' ?></strong></div>
        <div><span>Dossier créé le</span><strong><?= e(date('d/m/Y à H:i', strtotime($etudiant['date_creation']))) ?></strong></div>

    </div>

    <div class="form-buttons">
        <a href="modifier.php?id=<?= (int)$id ?>" class="btn btn-primary">
            Modifier ce dossier
        </a>

        <a href="liste.php" class="btn btn-light">
            Retour à la liste
        </a>
    </div>

</section>

<?php require_once '../includes/footer.php'; ?>
