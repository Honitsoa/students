<?php

require_once '../config/auth.php';
require_once '../config/database.php';

$titre = 'Tableau de bord';
$erreurChargement = '';
$stats = ['total' => 0, 'femmes' => 0, 'hommes' => 0, 'ceMois' => 0];
$statsParDepartement = [];
$statsParNiveau = [];

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

try {
    $stmtStats = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN sexe = 'Féminin' THEN 1 ELSE 0 END) AS femmes,
                SUM(CASE WHEN sexe = 'Masculin' THEN 1 ELSE 0 END) AS hommes,
                (SELECT COUNT(*) FROM inscriptions i
                 JOIN students si ON si.id = i.student_id
                 WHERE si.deleted_at IS NULL
                   AND i.date_inscription >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')) AS ce_mois
         FROM students
         WHERE deleted_at IS NULL"
    );
    $statsRow = $stmtStats->fetch();
    $stats = [
        'total' => (int)$statsRow['total'],
        'femmes' => (int)$statsRow['femmes'],
        'hommes' => (int)$statsRow['hommes'],
        'ceMois' => (int)$statsRow['ce_mois']
    ];

    $statsParDepartement = $pdo->query(
        "SELECT d.id, d.nom, COUNT(s.id) AS total
         FROM departements d
         LEFT JOIN parcours p ON p.departement_id = d.id AND p.deleted_at IS NULL
         LEFT JOIN students s ON s.parcours_id = p.id AND s.deleted_at IS NULL
         WHERE d.deleted_at IS NULL
         GROUP BY d.id, d.nom
         HAVING COUNT(s.id) > 0
         ORDER BY d.nom"
    )->fetchAll();

    $statsParNiveau = $pdo->query(
        "SELECT COALESCE(NULLIF(niveau, ''), 'Non renseigné') AS nom, COUNT(*) AS total
         FROM students
         WHERE deleted_at IS NULL
         GROUP BY COALESCE(NULLIF(niveau, ''), 'Non renseigné')
         ORDER BY nom"
    )->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $erreurChargement = "Impossible de charger les statistiques. Vérifiez le schéma de la base et réessayez.";
}

require_once '../includes/header.php';

?>

<section class="page-heading">
    <div>
        <span class="eyebrow"><?= ($_SESSION['role'] ?? '') === 'admin' ? 'ESPACE ADMINISTRATEUR' : 'ESPACE SECRÉTARIAT' ?></span>
        <h1>Tableau de bord</h1>
        <p>Consultez les statistiques générales de la gestion des étudiants.</p>
    </div>
    <div class="form-buttons">
        <a href="liste.php" class="btn btn-light">Liste des étudiants</a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <a href="export_database.php" class="btn btn-light">Télécharger la base SQL</a>
        <?php endif; ?>
        <a href="ajouter.php" class="btn btn-primary">+ Ajouter un étudiant</a>
    </div>
</section>

<?php if ($erreurChargement !== ''): ?>
    <div class="alert-error"><?= e($erreurChargement) ?></div>
<?php else: ?>
    <section class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">👨‍🎓</div>
            <div>
                <p>Total des étudiants</p>
                <h2><?= $stats['total'] ?></h2>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">📅</div>
            <div>
                <p>Inscriptions ce mois</p>
                <h2><?= $stats['ceMois'] ?></h2>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">👩‍🎓</div>
            <div>
                <p>Étudiantes</p>
                <h2><?= $stats['femmes'] ?></h2>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">👨‍🎓</div>
            <div>
                <p>Étudiants</p>
                <h2><?= $stats['hommes'] ?></h2>
            </div>
        </div>
    </section>

    <section class="statistics-grid">
        <div class="panel statistics-panel">
            <div class="panel-heading">
                <h2>Répartition par département</h2>
                <p>Effectifs calculés à partir des parcours inscrits.</p>
            </div>
            <?php foreach ($statsParDepartement as $departementStat): ?>
                <?php $pourcentage = $stats['total'] > 0 ? (int)round($departementStat['total'] * 100 / $stats['total']) : 0; ?>
                <a class="statistic-row department-stat-row"
                   href="liste.php?departement_id=<?= (int)$departementStat['id'] ?>"
                   title="Afficher les étudiants du département <?= e($departementStat['nom']) ?>">
                    <div class="statistic-label">
                        <span><?= e($departementStat['nom']) ?></span>
                        <strong><?= (int)$departementStat['total'] ?></strong>
                    </div>
                    <div class="statistic-track"><span style="width: <?= $pourcentage ?>%"></span></div>
                </a>
            <?php endforeach; ?>
            <?php if (!$statsParDepartement): ?>
                <p class="empty-message">Aucun département enregistré.</p>
            <?php endif; ?>
        </div>

        <div class="panel statistics-panel">
            <div class="panel-heading">
                <h2>Répartition par niveau</h2>
                <p>Les niveaux non saisis sont comptés séparément.</p>
            </div>
            <?php foreach ($statsParNiveau as $niveauStat): ?>
                <?php $pourcentage = $stats['total'] > 0 ? (int)round($niveauStat['total'] * 100 / $stats['total']) : 0; ?>
                <div class="statistic-row">
                    <div class="statistic-label">
                        <span><?= e($niveauStat['nom']) ?></span>
                        <strong><?= (int)$niveauStat['total'] ?></strong>
                    </div>
                    <div class="statistic-track"><span style="width: <?= $pourcentage ?>%"></span></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$statsParNiveau): ?>
                <p class="empty-message">Aucun étudiant enregistré.</p>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
