<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Corbeille';
$erreur = '';
$message = '';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $entity = is_string($_POST['entity'] ?? null) ? $_POST['entity'] : '';
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if (!$id || !in_array($entity, ['etudiant', 'departement', 'parcours', 'utilisateur'], true)
        || !in_array($action, ['restaurer', 'supprimer_definitivement'], true)) {
        $erreur = 'Action invalide.';
    } else {
        try {
            if ($action === 'restaurer') {
                if ($entity === 'etudiant') {
                    $sql = 'UPDATE students SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL';
                } elseif ($entity === 'departement') {
                    $sql = 'UPDATE departements SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL';
                } elseif ($entity === 'parcours') {
                    $sql = 'UPDATE parcours SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL';
                } else {
                    $sql = 'UPDATE users SET deleted_at = NULL WHERE id = :id AND deleted_at IS NOT NULL';
                }
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['id' => $id]);
                if ($stmt->rowCount() > 0) {
                    $message = 'Élément restauré avec succès.';
                } else {
                    $erreur = 'Cet élément ne se trouve pas dans la corbeille.';
                }
            } else {
                $pdo->beginTransaction();
                if ($entity === 'etudiant') {
                    $stmt = $pdo->prepare('SELECT photo FROM students WHERE id = :id AND deleted_at IS NOT NULL');
                    $stmt->execute(['id' => $id]);
                    $etudiant = $stmt->fetch();
                    if (!$etudiant) throw new RuntimeException('Cet étudiant ne se trouve pas dans la corbeille.');
                    $delete = $pdo->prepare('DELETE FROM students WHERE id = :id AND deleted_at IS NOT NULL');
                    $delete->execute(['id' => $id]);
                    deleteStudentPhoto($etudiant['photo'] ?? null);
                }
                elseif ($entity === 'departement') {
                    $usage = $pdo->prepare('SELECT COUNT(*) FROM parcours WHERE departement_id = :id');
                    $usage->execute(['id' => $id]);
                    if ((int)$usage->fetchColumn() > 0) {
                        throw new RuntimeException('Ce département ne peut pas être supprimé définitivement : des parcours y sont encore associés.');
                    }
                    $delete = $pdo->prepare('DELETE FROM departements WHERE id = :id AND deleted_at IS NOT NULL');
                    $delete->execute(['id' => $id]);
                    if ($delete->rowCount() === 0) throw new RuntimeException('Ce département ne se trouve pas dans la corbeille.');
                }
                elseif ($entity === 'parcours') {
                    $usage = $pdo->prepare('SELECT COUNT(*) FROM students WHERE parcours_id = :id');
                    $usage->execute(['id' => $id]);
                    if ((int)$usage->fetchColumn() > 0) {
                        throw new RuntimeException('Ce parcours ne peut pas être supprimé définitivement : des étudiants y sont encore associés.');
                    }
                    $delete = $pdo->prepare('DELETE FROM parcours WHERE id = :id AND deleted_at IS NOT NULL');
                    $delete->execute(['id' => $id]);
                    if ($delete->rowCount() === 0) throw new RuntimeException('Ce parcours ne se trouve pas dans la corbeille.');
                }
                else {
                    $delete = $pdo->prepare('DELETE FROM users WHERE id = :id AND deleted_at IS NOT NULL');
                    $delete->execute(['id' => $id]);
                    if ($delete->rowCount() === 0) throw new RuntimeException('Cet utilisateur ne se trouve pas dans la corbeille.');
                }
                if ($pdo->inTransaction()) $pdo->commit();
                $message = 'Élément supprimé définitivement.';
            }
        } catch (RuntimeException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $erreur = $exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $erreur = 'Impossible de traiter cet étudiant.';
        }
    }
}

$recherche = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$etudiants = [];
$departements = [];
$parcours = [];
$utilisateurs = [];

try {
    $where = 'WHERE s.deleted_at IS NOT NULL';
    $params = [];
    if ($recherche !== '') {
        $where .= ' AND (s.nom LIKE :nom OR s.prenom LIKE :prenom
                         OR s.email LIKE :email OR s.numero_matricule LIKE :matricule)';
        $mot = '%' . $recherche . '%';
        $params = [
            'nom' => $mot,
            'prenom' => $mot,
            'email' => $mot,
            'matricule' => $mot
        ];
    }

    $stmt = $pdo->prepare(
        "SELECT s.*, d.nom AS departement, p.nom AS parcours
         FROM students s
         JOIN parcours p ON p.id = s.parcours_id
         JOIN departements d ON d.id = p.departement_id
         $where
         ORDER BY s.deleted_at DESC"
    );
    $stmt->execute($params);
    $etudiants = $stmt->fetchAll();

    $departements = $pdo->query(
        'SELECT id, nom, matricule_prefix, deleted_at FROM departements
         WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
    )->fetchAll();

    $parcours = $pdo->query(
        'SELECT p.id, p.code, p.nom, d.nom AS departement, p.deleted_at
         FROM parcours p
         JOIN departements d ON d.id = p.departement_id
         WHERE p.deleted_at IS NOT NULL ORDER BY p.deleted_at DESC'
    )->fetchAll();

    $utilisateurs = $pdo->query(
        'SELECT id, email, role, deleted_at FROM users
         WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
    )->fetchAll();
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    $erreur = 'Impossible de charger la corbeille.';
}

require_once '../includes/header.php';
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">GESTION DES DOSSIERS</span>
        <h1>Corbeille</h1>
        <p>Restaurer les éléments supprimés ou les effacer définitivement.</p>
    </div>
</section>

<?php if ($message !== ''): ?>
    <div class="alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($erreur !== ''): ?>
    <div class="alert-error"><?= e($erreur) ?></div>
<?php endif; ?>

<section class="panel student-list-panel">
    <div class="panel-heading student-list-panel-heading">
        <div>
            <h2>Dossiers supprimés</h2>
            <p>Les dossiers restent disponibles jusqu’à suppression définitive.</p>
        </div>
        <span class="student-list-count"><?= count($etudiants) ?> étudiant(s)</span>
    </div>

    <form method="GET" class="search-form student-list-search">
        <input type="search" name="q" placeholder="Rechercher dans la corbeille..."
               value="<?= e($recherche) ?>">
        <button type="submit" class="btn btn-primary">Rechercher</button>
        <a href="corbeille.php" class="btn btn-light">Réinitialiser</a>
    </form>

    <div class="table-responsive">
        <table class="student-list-table">
            <thead>
            <tr>
                <th>Matricule</th>
                <th>Nom</th>
                <th>Prénom</th>
                <th>Email</th>
                <th>Département</th>
                <th>Parcours</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (count($etudiants) > 0): ?>
                <?php foreach ($etudiants as $etudiant): ?>
                    <tr>
                        <td><?= e($etudiant['numero_matricule']) ?></td>
                        <td><?= e($etudiant['nom']) ?></td>
                        <td><?= e($etudiant['prenom']) ?></td>
                        <td><?= e($etudiant['email']) ?></td>
                        <td><?= e($etudiant['departement']) ?></td>
                        <td><?= e($etudiant['parcours']) ?></td>
                        <td>
                            <div class="action-buttons">
                                <form method="POST" class="form-buttons">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int)$etudiant['id'] ?>">
                                    <input type="hidden" name="entity" value="etudiant">
                                    <button type="submit" name="action" value="restaurer" class="action-view">
                                        Restaurer
                                    </button>
                                    <button type="submit" name="action" value="supprimer_definitivement"
                                            class="action-delete"
                                            onclick="return confirm('Supprimer définitivement cet étudiant ? Cette action est irréversible.')">
                                        Supprimer définitivement
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" class="empty-message">La corbeille est vide.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><h2>Départements supprimés</h2><p>Départements déplacés dans la corbeille.</p></div>
        <span class="student-list-count"><?= count($departements) ?> département(s)</span>
    </div>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Nom</th><th>Préfixe matricules</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($departements as $departement): ?>
                <tr>
                    <td><?= e($departement['nom']) ?></td>
                    <td><?= (int)$departement['matricule_prefix'] ?></td>
                    <td>
                        <form method="POST" class="form-buttons">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="entity" value="departement">
                            <input type="hidden" name="id" value="<?= (int)$departement['id'] ?>">
                            <button type="submit" name="action" value="restaurer" class="action-view">Restaurer</button>
                            <button type="submit" name="action" value="supprimer_definitivement" class="action-delete"
                                    onclick="return confirm('Supprimer définitivement ce département ?')">Supprimer définitivement</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$departements): ?><tr><td colspan="3" class="empty-message">Aucun département dans la corbeille.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><h2>Parcours supprimés</h2><p>Parcours déplacés dans la corbeille.</p></div>
        <span class="student-list-count"><?= count($parcours) ?> parcours</span>
    </div>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Département</th><th>Code</th><th>Nom</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($parcours as $element): ?>
                <tr>
                    <td><?= e($element['departement']) ?></td>
                    <td><?= e($element['code']) ?></td>
                    <td><?= e($element['nom']) ?></td>
                    <td>
                        <form method="POST" class="form-buttons">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="entity" value="parcours">
                            <input type="hidden" name="id" value="<?= (int)$element['id'] ?>">
                            <button type="submit" name="action" value="restaurer" class="action-view">Restaurer</button>
                            <button type="submit" name="action" value="supprimer_definitivement" class="action-delete"
                                    onclick="return confirm('Supprimer définitivement ce parcours ?')">Supprimer définitivement</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$parcours): ?><tr><td colspan="4" class="empty-message">Aucun parcours dans la corbeille.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><h2>Utilisateurs supprimés</h2><p>Comptes déplacés dans la corbeille.</p></div>
        <span class="student-list-count"><?= count($utilisateurs) ?> utilisateur(s)</span>
    </div>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Email</th><th>Rôle</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($utilisateurs as $utilisateur): ?>
                <tr>
                    <td><?= e($utilisateur['email']) ?></td>
                    <td><?= $utilisateur['role'] === 'admin' ? 'Administrateur' : 'Secrétaire' ?></td>
                    <td>
                        <form method="POST" class="form-buttons">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="entity" value="utilisateur">
                            <input type="hidden" name="id" value="<?= (int)$utilisateur['id'] ?>">
                            <button type="submit" name="action" value="restaurer" class="action-view">Restaurer</button>
                            <button type="submit" name="action" value="supprimer_definitivement" class="action-delete"
                                    onclick="return confirm('Supprimer définitivement cet utilisateur ?')">Supprimer définitivement</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$utilisateurs): ?><tr><td colspan="3" class="empty-message">Aucun utilisateur dans la corbeille.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once '../includes/footer.php'; ?>
