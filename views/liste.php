
<?php

require_once '../config/auth.php';
require_once '../config/database.php';

$titre = 'Liste des étudiants';
$erreurChargement = '';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$recherche = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $page && $page > 0 ? $page : 1;
$parPage = 10;
$totalEtudiants = 0;
$totalPages = 1;
$etudiants = [];

try {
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

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         JOIN departements d ON d.id = p.departement_id
         $where"
    );
    $countStmt->execute($searchParams);
    $totalEtudiants = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalEtudiants / $parPage));
    $page = min($page, $totalPages);

    $stmt = $pdo->prepare(
        "SELECT s.*, d.nom AS departement, p.nom AS parcours
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         JOIN departements d ON d.id = p.departement_id
         $where
         ORDER BY s.id DESC
         LIMIT :limite OFFSET :debut"
    );
    foreach ($searchParams as $key => $value) {
        $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $stmt->bindValue(':debut', ($page - 1) * $parPage, PDO::PARAM_INT);
    $stmt->execute();
    $etudiants = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());
    $erreurChargement = "Impossible de charger les données. Vérifiez le schéma de la base et réessayez.";
}

require_once '../includes/header.php';

?>

<section class="page-heading">

    <div>
        <span class="eyebrow"><?= ($_SESSION['role'] ?? '') === 'admin' ? 'ESPACE ADMINISTRATEUR' : 'ESPACE SECRÉTARIAT' ?></span>
        <h1>Liste des étudiants</h1>
        <p>Recherchez et gérez les dossiers des étudiants.</p>
    </div>

    <div class="form-buttons">
        <a
                href="export_etudiants.php<?= $recherche !== '' ? '?q=' . urlencode($recherche) : '' ?>"
                class="btn btn-light"
        >Télécharger CSV</a>
        <a href="ajouter.php" class="btn btn-primary">
            + Ajouter un étudiant
        </a>
    </div>

</section>

<?php if (($_GET['ajout'] ?? '') === 'success'): ?>
    <div class="alert-success">Étudiant ajouté avec succès.</div>
<?php endif; ?>

<?php if (($_GET['modification'] ?? '') === 'success'): ?>
    <div class="alert-success">Étudiant modifié avec succès.</div>
<?php endif; ?>

<?php if (($_GET['suppression'] ?? '') === 'success'): ?>
    <div class="alert-success">Étudiant supprimé avec succès.</div>
<?php endif; ?>

<?php if ($erreurChargement !== ''): ?>
    <div class="alert-error"><?= e($erreurChargement) ?></div>
<?php endif; ?>

<?php
$messagesErreur = [
    'introuvable' => "L’étudiant demandé est introuvable.",
    'suppression' => "La suppression de l’étudiant a échoué. Réessayez."
];
$erreurCode = is_string($_GET['erreur'] ?? null) ? $_GET['erreur'] : '';
?>
<?php if (isset($messagesErreur[$erreurCode])): ?>
    <div class="alert-error"><?= e($messagesErreur[$erreurCode]) ?></div>
<?php endif; ?>

<section class="panel student-list-panel">

    <div class="panel-heading student-list-panel-heading">
        <div>
            <h2>Liste des étudiants</h2>
            <p>Consultez les informations enregistrées.</p>
        </div>
        <span class="student-list-count"><?= $totalEtudiants ?> étudiant(s)</span>
    </div>

    <form method="GET" class="search-form student-list-search">

        <input
                type="search"
                name="q"
                placeholder="Rechercher par nom, email, matricule..."
                value="<?= e($recherche) ?>"
        >

        <button type="submit" class="btn btn-primary">
            Rechercher
        </button>

        <a href="liste.php" class="btn btn-light">
            Réinitialiser
        </a>

    </form>

    <div class="table-responsive">

        <table class="student-list-table">

            <thead>
            <tr>
                <th>Photo</th>
                <th>Matricule</th>
                <th>Nom</th>
                <th>Prénom</th>
                <th>Email</th>
                <th>Téléphone</th>
                <th>Département</th>
                <th>Niveau</th>
                <th>Actions</th>
            </tr>
            </thead>

            <tbody>

            <?php if (count($etudiants) > 0): ?>

                <?php foreach ($etudiants as $etudiant): ?>

                    <tr>

                        <td>
                            <?php if (!empty($etudiant['photo'])): ?>
                                <span class="photo-frame photo-frame--thumbnail">
                                    <img src="../<?= e($etudiant['photo']) ?>" alt="Photo de <?= e($etudiant['prenom']) ?>" width="28" height="28">
                                </span>
                            <?php else: ?>
                                <span class="photo-frame photo-frame--thumbnail"><?= e(strtoupper(substr($etudiant['prenom'], 0, 1))) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($etudiant['numero_matricule']) ?></td>
                        <td><?= e($etudiant['nom']) ?></td>
                        <td><?= e($etudiant['prenom']) ?></td>
                        <td><?= e($etudiant['email']) ?></td>
                        <td><?= e($etudiant['telephone']) ?></td>
                        <td><?= e($etudiant['departement']) ?></td>
                        <td><?= e($etudiant['niveau']) ?></td>

                        <td>
                            <div class="action-buttons">

                                <a
                                        href="detail.php?id=<?= (int)$etudiant['id'] ?>"
                                        class="action-view"
                                >Détails</a>

                                <a
                                        href="modifier.php?id=<?= (int)$etudiant['id'] ?>"
                                        class="action-edit"
                                >Modifier</a>

                                <a
                                        href="supprimer.php?id=<?= (int)$etudiant['id'] ?>"
                                        class="action-delete"
                                >Supprimer</a>

                            </div>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="9" class="empty-message">
                        Aucun étudiant trouvé.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

    <div class="pagination" aria-label="Pagination">
        <span><?= $totalEtudiants ?> étudiant(s) · page <?= $page ?> / <?= $totalPages ?></span>
        <div>
            <?php if ($page > 1): ?>
                <a class="btn btn-light" href="?q=<?= urlencode($recherche) ?>&page=<?= $page - 1 ?>">← Précédent</a>
            <?php endif; ?>
            <?php if ($page < $totalPages): ?>
                <a class="btn btn-light" href="?q=<?= urlencode($recherche) ?>&page=<?= $page + 1 ?>">Suivant →</a>
            <?php endif; ?>
        </div>
    </div>

</section>

<?php require_once '../includes/footer.php'; ?>
