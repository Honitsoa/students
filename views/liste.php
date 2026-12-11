
<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Liste des étudiants';
$erreurChargement = '';
$anneeAcademique = currentAcademicYear();
$departementId = filter_input(INPUT_GET, 'departement_id', FILTER_VALIDATE_INT);
$departementId = $departementId && $departementId > 0 ? $departementId : null;
$departementNom = '';
$departements = [];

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
    $departements = $pdo->query(
        'SELECT id, nom FROM departements WHERE deleted_at IS NULL ORDER BY nom'
    )->fetchAll();

    if ($departementId !== null) {
        $departementStmt = $pdo->prepare('SELECT nom FROM departements WHERE id = :id AND deleted_at IS NULL');
        $departementStmt->execute(['id' => $departementId]);
        $nomDepartement = $departementStmt->fetchColumn();
        if ($nomDepartement === false) {
            $departementId = null;
        } else {
            $departementNom = (string)$nomDepartement;
        }
    }

    $conditions = ['s.deleted_at IS NULL', 'p.deleted_at IS NULL', 'd.deleted_at IS NULL'];
    $searchParams = [];
    if ($departementId !== null) {
        $conditions[] = 'd.id = :departement_id';
        $searchParams['departement_id'] = $departementId;
    }
    if ($recherche !== '') {
        $conditions[] = "(s.nom LIKE :nom OR s.prenom LIKE :prenom OR s.email LIKE :email
                  OR d.nom LIKE :departement OR p.nom LIKE :parcours
                  OR s.numero_matricule LIKE :matricule)";
        $mot = '%' . $recherche . '%';
        $searchParams += [
            'nom' => $mot,
            'prenom' => $mot,
            'email' => $mot,
            'departement' => $mot,
            'parcours' => $mot,
            'matricule' => $mot
        ];
    }
    $where = 'WHERE ' . implode(' AND ', $conditions);

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         JOIN departements d ON d.id = p.departement_id
         $where"
    );
    foreach ($searchParams as $key => $value) {
        $countStmt->bindValue(
            ':' . $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }
    $countStmt->execute();
    $totalEtudiants = (int)$countStmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalEtudiants / $parPage));
    $page = min($page, $totalPages);

    $stmt = $pdo->prepare(
        "SELECT s.*, d.id AS departement_id, d.nom AS departement, p.nom AS parcours,
                i.annee_academique AS annee_inscription,
                CASE i.type_inscription
                    WHEN 'inscription' THEN 'Inscription'
                    WHEN 'reinscription' THEN 'Réinscription'
                    ELSE 'Non inscrit'
                END AS type_inscription
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         JOIN departements d ON d.id = p.departement_id
         LEFT JOIN inscriptions i
            ON i.id = (
                SELECT i2.id
                FROM inscriptions i2
                WHERE i2.student_id = s.id
                ORDER BY i2.annee_academique DESC, i2.id DESC
                LIMIT 1
            )
         $where
         ORDER BY s.id DESC
         LIMIT :limite OFFSET :debut"
    );
    foreach ($searchParams as $key => $value) {
        $stmt->bindValue(
            ':' . $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }
    $stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $stmt->bindValue(':debut', ($page - 1) * $parPage, PDO::PARAM_INT);
    $stmt->execute();
    $etudiants = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());
    $erreurChargement = "Impossible de charger les données. Vérifiez le schéma de la base et réessayez.";
}

$filterParams = [];
if ($recherche !== '') {
    $filterParams['q'] = $recherche;
}
if ($departementId !== null) {
    $filterParams['departement_id'] = $departementId;
}
$exportQuery = http_build_query($filterParams);
$resetQuery = $departementId !== null
    ? '?' . http_build_query(['departement_id' => $departementId])
    : '';

require_once '../includes/header.php';

?>

<section class="page-heading">

    <div>
        <span class="eyebrow"><?= ($_SESSION['role'] ?? '') === 'admin' ? 'ESPACE ADMINISTRATEUR' : 'ESPACE SECRÉTARIAT' ?></span>
        <h1><?= $departementNom !== '' ? 'Étudiants — ' . e($departementNom) : 'Liste des étudiants' ?></h1>
        <p>Recherchez et gérez les dossiers des étudiants.</p>
    </div>

    <div class="form-buttons">
        <a
                href="export_etudiants.php<?= $exportQuery !== '' ? '?' . e($exportQuery) : '' ?>"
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
            <p>
                <?= $departementNom !== '' ? 'Étudiants du département : ' . e($departementNom) : 'Consultez les informations enregistrées.' ?>
                <?php if ($departementNom !== ''): ?>
                    <a href="liste.php">Afficher tous les étudiants</a>
                <?php endif; ?>
            </p>
        </div>
        <span class="student-list-count"><?= $totalEtudiants ?> étudiant(s)</span>
    </div>

    <form method="GET" class="search-form student-list-search">
        <select name="departement_id" aria-label="Filtrer par département" onchange="this.form.submit()">
            <option value="">Tous les départements</option>
            <?php foreach ($departements as $departement): ?>
                <option value="<?= (int)$departement['id'] ?>"
                    <?= $departementId === (int)$departement['id'] ? 'selected' : '' ?>>
                    <?= e($departement['nom']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input
                type="search"
                name="q"
                placeholder="Rechercher par nom, email, matricule..."
                value="<?= e($recherche) ?>"
        >

        <button type="submit" class="btn btn-primary">
            Rechercher
        </button>

        <a href="liste.php<?= e($resetQuery) ?>" class="btn btn-light">
            Réinitialiser la recherche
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
                <th>Dernière inscription</th>
                <th>Niveau</th>
                <th>Actions</th>
                 <th>Nationalte</th>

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
                        <td>
                            <a class="department-stat-link"
                               href="liste.php?departement_id=<?= (int)$etudiant['departement_id'] ?>">
                                <?= e($etudiant['departement']) ?>
                            </a>
                        </td>
                        <td>
                            <?= e($etudiant['type_inscription']) ?>
                            <?php if ($etudiant['annee_inscription'] !== null): ?>
                                (<?= e($etudiant['annee_inscription']) ?>)
                            <?php endif; ?>
                        </td>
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
                        </td><td><?= e($etudiant['nationalite']) ?></td>


                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="10" class="empty-message">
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
                <a class="btn btn-light" href="?<?= e(http_build_query($filterParams + ['page' => $page - 1])) ?>">← Précédent</a>
            <?php endif; ?>
            <?php if ($page < $totalPages): ?>
                <a class="btn btn-light" href="?<?= e(http_build_query($filterParams + ['page' => $page + 1])) ?>">Suivant →</a>
            <?php endif; ?>
        </div>
    </div>

</section>

<?php require_once '../includes/footer.php'; ?>
