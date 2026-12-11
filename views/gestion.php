<?php

require_once '../config/auth.php';
requireRole(['admin']);
require_once '../config/database.php';

$types = ['departements', 'parcours', 'utilisateurs'];
$type = is_string($_REQUEST['type'] ?? null) && in_array($_REQUEST['type'], $types, true)
    ? $_REQUEST['type']
    : 'departements';
$titreParType = [
    'departements' => 'Départements',
    'parcours' => 'Parcours',
    'utilisateurs' => 'Utilisateurs'
];
$catalogueParcours = [
    10000 => ['Biblique' => 'THEOLOGIE', 'Pastorale' => 'PASTORALE'],
    20000 => [
        'Comptabilité' => 'COMPTABILITE',
        'Finance' => 'FINANCE',
        'Marketing' => 'MARKETING',
        'Gestion des entreprises' => 'GESTION_ENTREPRISE'
    ],
    30000 => [
        'Informatique de Gestion (IG)' => 'IG',
        'Réseaux et Systèmes Informatiques (RSI)' => 'RSI',
        'Développement' => 'DEV'
    ],
    40000 => ['Droit privé' => 'DROIT_PRIVE', 'Droit public' => 'DROIT_PUBLIC'],
    50000 => [
        'Communication digitale' => 'DIGITAL',
        'Journalisme' => 'JOURNALISME',
        'Relations publiques' => 'RELATIONS_PUBLIQUES'
    ],
    7000 => ['Anglais' => 'ANGLAIS']
];
$erreur = '';
$edition = null;
$lignes = [];
$departementPrefixes = [];

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function nextDepartmentMatriculePrefix(PDO $pdo, string $departmentName): int
{
    $prefixes = $pdo->query(
        'SELECT matricule_prefix FROM departements WHERE deleted_at IS NULL ORDER BY matricule_prefix FOR UPDATE'
    )->fetchAll(PDO::FETCH_COLUMN);

    $candidates = [];
    if (strcasecmp($departmentName, 'Nursing') === 0) {
        $candidates[] = 6000;
    } elseif (
        strcasecmp($departmentName, 'Langue Anglaise') === 0
        || strcasecmp($departmentName, 'English Language') === 0
        || strcasecmp($departmentName, 'Anglais') === 0
    ) {
        $candidates[] = 7000;
    } else {
        $candidates[] = 8000;
        $candidates[] = 9000;
        for ($prefix = 10000; $prefix <= 99000; $prefix += 1000) {
            $candidates[] = $prefix;
        }
    }

    foreach ($candidates as $prefix) {
        $end = $prefix + 999;
        $available = true;

        foreach ($prefixes as $existingPrefix) {
            $existingStart = (int)$existingPrefix;
            $existingEnd = $existingStart + 999;
            if ($prefix <= $existingEnd && $end >= $existingStart) {
                $available = false;
                break;
            }
        }

        if ($available) {
            return $prefix;
        }
    }

    if (strcasecmp($departmentName, 'Nursing') === 0) {
        throw new RuntimeException('La plage de matricules 6000–6999 est déjà utilisée.');
    }
    if (
        strcasecmp($departmentName, 'Langue Anglaise') === 0
        || strcasecmp($departmentName, 'English Language') === 0
        || strcasecmp($departmentName, 'Anglais') === 0
    ) {
        throw new RuntimeException('La plage de matricules 7000–7999 est déjà utilisée.');
    }

    throw new RuntimeException('Aucune plage de matricules de 1000 numéros n’est disponible.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

    try {
        if ($action === 'delete' && $id) {
            if ($type === 'utilisateurs') {
                if ($id === (int)$_SESSION['user_id']) {
                    throw new RuntimeException('Vous ne pouvez pas supprimer votre propre compte.');
                }

                $pdo->beginTransaction();
                $target = $pdo->prepare('SELECT role FROM users WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
                $target->execute(['id' => $id]);
                $role = $target->fetchColumn();
                if ($role === false) {
                    throw new RuntimeException('Cet utilisateur est introuvable.');
                }
                if ($role === 'admin') {
                    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND deleted_at IS NULL FOR UPDATE")->fetchAll();
                    if (count($admins) < 2) {
                        throw new RuntimeException('Le dernier compte administrateur ne peut pas être supprimé.');
                    }
                }
                $stmt = $pdo->prepare('UPDATE users SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL');
                $stmt->execute(['id' => $id]);
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
            } else {
                $table = $type === 'departements' ? 'departements' : 'parcours';
                if ($type === 'departements') {
                    $usage = $pdo->prepare('SELECT COUNT(*) FROM parcours WHERE departement_id = :id AND deleted_at IS NULL');
                    $usage->execute(['id' => $id]);
                    if ((int)$usage->fetchColumn() > 0) {
                        throw new RuntimeException('Ce département ne peut pas être supprimé : il contient encore des parcours.');
                    }
                } elseif ($type === 'parcours') {
                    $studentUsage = $pdo->prepare('SELECT COUNT(*) FROM students WHERE parcours_id = :id AND deleted_at IS NULL');
                    $studentUsage->execute(['id' => $id]);
                    $inscriptionUsage = $pdo->prepare('SELECT COUNT(*) FROM inscriptions WHERE parcours_id = :id');
                    $inscriptionUsage->execute(['id' => $id]);
                    if ((int)$studentUsage->fetchColumn() > 0 || (int)$inscriptionUsage->fetchColumn() > 0) {
                        throw new RuntimeException('Ce parcours ne peut pas être supprimé : des étudiants y sont encore associés.');
                    }
                }
                $stmt = $pdo->prepare("UPDATE $table SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL");
                $stmt->execute(['id' => $id]);
            }

            header('Location: gestion.php?type=' . urlencode($type) . '&succes=suppression');
            exit;
        }

        if ($action !== 'save') {
            throw new RuntimeException('Action non reconnue.');
        }

        if ($type === 'departements') {
            $nom = trim(is_string($_POST['nom'] ?? null) ? $_POST['nom'] : '');
            if ($nom === '' || strlen($nom) > 100) {
                throw new RuntimeException('Saisissez un nom de département valide (100 caractères maximum).');
            }

            if ($id) {
                $stmt = $pdo->prepare('UPDATE departements SET nom = :nom WHERE id = :id');
                $stmt->execute(['nom' => $nom, 'id' => $id]);
            } else {
                $pdo->beginTransaction();
                $prefix = nextDepartmentMatriculePrefix($pdo, $nom);
                $stmt = $pdo->prepare('INSERT INTO departements (nom, matricule_prefix) VALUES (:nom, :prefix)');
                $stmt->execute(['nom' => $nom, 'prefix' => $prefix]);
                $pdo->commit();
            }
        } elseif ($type === 'parcours') {
            $nom = trim(is_string($_POST['nom'] ?? null) ? $_POST['nom'] : '');
            $nomLibre = trim(is_string($_POST['nom_libre'] ?? null) ? $_POST['nom_libre'] : '');
            $code = strtoupper(trim(is_string($_POST['code'] ?? null) ? $_POST['code'] : ''));
            $departementId = filter_var($_POST['departement_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$departementId) {
                throw new RuntimeException('Choisissez un département valide.');
            }

            $departementStmt = $pdo->prepare('SELECT matricule_prefix FROM departements WHERE id = :id AND deleted_at IS NULL');
            $departementStmt->execute(['id' => $departementId]);
            $prefix = $departementStmt->fetchColumn();
            if ($prefix === false) {
                throw new RuntimeException('Le département sélectionné est introuvable.');
            }

            if (isset($catalogueParcours[(int)$prefix])) {
                $existingNames = $pdo->prepare('SELECT code FROM parcours WHERE departement_id = :departement_id AND nom = :nom AND deleted_at IS NULL');
                $existingNames->execute(['departement_id' => $departementId, 'nom' => $nom]);
                $codesDisponibles = array_merge(
                    isset($catalogueParcours[(int)$prefix][$nom]) ? [$catalogueParcours[(int)$prefix][$nom]] : [],
                    $existingNames->fetchAll(PDO::FETCH_COLUMN)
                );
                if (!$codesDisponibles || !in_array($code, $codesDisponibles, true)) {
                    throw new RuntimeException('Choisissez le parcours et le code proposés pour le département sélectionné.');
                }
            } else {
                $nom = $nomLibre;
                if (
                    $nom === '' ||
                    $code === '' ||
                    strlen($nom) > 150 ||
                    strlen($code) > 50 ||
                    preg_match('/^[A-Z0-9_-]+$/', $code) !== 1
                ) {
                    throw new RuntimeException('Saisissez un nom de parcours et un code valides (lettres, chiffres, tiret ou soulignement).');
                }
            }

            if ($id) {
                $stmt = $pdo->prepare('UPDATE parcours SET departement_id = :departement_id, code = :code, nom = :nom WHERE id = :id');
                $stmt->execute(['departement_id' => $departementId, 'code' => $code, 'nom' => $nom, 'id' => $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO parcours (departement_id, code, nom) VALUES (:departement_id, :code, :nom)');
                $stmt->execute(['departement_id' => $departementId, 'code' => $code, 'nom' => $nom]);
            }
        } else {
            $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 || !in_array($role, ['admin', 'secretaire'], true)) {
                throw new RuntimeException('Saisissez une adresse email et un rôle valides.');
            }

            if (!$id && strlen($password) < 8) {
                throw new RuntimeException('Le mot de passe doit contenir au moins 8 caractères.');
            }
            if ($id && $id === (int)$_SESSION['user_id'] && $role !== 'admin') {
                throw new RuntimeException('Vous ne pouvez pas retirer votre propre rôle administrateur.');
            }

            if ($id) {
                $pdo->beginTransaction();
                $target = $pdo->prepare('SELECT role FROM users WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
                $target->execute(['id' => $id]);
                $oldRole = $target->fetchColumn();
                if ($oldRole === false) {
                    throw new RuntimeException('Cet utilisateur est introuvable.');
                }
                if ($oldRole === 'admin' && $role !== 'admin') {
                    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND deleted_at IS NULL FOR UPDATE")->fetchAll();
                    if (count($admins) < 2) {
                        throw new RuntimeException('Le dernier compte administrateur doit être conservé.');
                    }
                }

                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new RuntimeException('Le mot de passe doit contenir au moins 8 caractères.');
                    }
                    $stmt = $pdo->prepare('UPDATE users SET email = :email, password = :password, role = :role WHERE id = :id');
                    $stmt->execute([
                        'email' => $email,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'role' => $role,
                        'id' => $id
                    ]);
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET email = :email, role = :role WHERE id = :id');
                    $stmt->execute(['email' => $email, 'role' => $role, 'id' => $id]);
                }
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (email, password, role) VALUES (:email, :password, :role)');
                $stmt->execute([
                    'email' => $email,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role
                ]);
            }
        }

        $operationReussie = $id ? 'modification' : 'creation';
        header('Location: gestion.php?type=' . urlencode($type) . '&succes=' . $operationReussie);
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
        if ($exception->getCode() === '23000' && $action === 'delete') {
            $erreur = 'Cet élément ne peut pas être supprimé parce qu’il est encore utilisé.';
        } else {
            $erreur = $exception->getCode() === '23000'
                ? 'Une valeur unique existe déjà ou cet élément est encore utilisé.'
                : 'Impossible d’enregistrer cette modification.';
        }
    }
}

try {
    if ($type === 'departements') {
        $lignes = $pdo->query(
            'SELECT d.*, COUNT(DISTINCT p.id) AS nombre_parcours,
                    COUNT(DISTINCT s.id) AS nombre_etudiants
             FROM departements d
             LEFT JOIN parcours p ON p.departement_id = d.id AND p.deleted_at IS NULL
             LEFT JOIN students s ON s.parcours_id = p.id AND s.deleted_at IS NULL
             WHERE d.deleted_at IS NULL
             GROUP BY d.id
             ORDER BY d.nom'
        )->fetchAll();
        $departementPrefixes = $pdo->query(
            'SELECT matricule_prefix FROM departements WHERE deleted_at IS NULL ORDER BY matricule_prefix'
        )->fetchAll(PDO::FETCH_COLUMN);
    } elseif ($type === 'parcours') {
        $lignes = $pdo->query(
            'SELECT p.*, d.nom AS departement FROM parcours p
             JOIN departements d ON d.id = p.departement_id
             WHERE p.deleted_at IS NULL AND d.deleted_at IS NULL
             ORDER BY d.nom, p.nom'
        )->fetchAll();
    } else {
        $lignes = $pdo->query('SELECT id, email, role FROM users WHERE deleted_at IS NULL ORDER BY email')->fetchAll();
    }

    if (isset($_GET['id']) && is_string($_GET['id'])) {
        $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT);
        if ($editId) {
            $table = $type === 'utilisateurs' ? 'users' : $type;
            $columns = $type === 'utilisateurs' ? 'id, email, role' : '*';
            $stmt = $pdo->prepare("SELECT $columns FROM $table WHERE id = :id AND deleted_at IS NULL");
            $stmt->execute(['id' => $editId]);
            $edition = $stmt->fetch() ?: null;
        }
    }
    $departements = $type === 'parcours'
        ? $pdo->query('SELECT id, nom, matricule_prefix FROM departements WHERE deleted_at IS NULL ORDER BY nom')->fetchAll()
        : [];
    $parcoursOptions = [];
    foreach ($departements as $departement) {
        $parcoursOptions[(string)$departement['id']] = $catalogueParcours[(int)$departement['matricule_prefix']] ?? [];
    }
    if ($type === 'parcours') {
        $existingNames = $pdo->query('SELECT departement_id, nom, code FROM parcours WHERE deleted_at IS NULL ORDER BY nom, code')->fetchAll();
        foreach ($existingNames as $existingName) {
            $departementId = (string)$existingName['departement_id'];
            $parcoursOptions[$departementId][$existingName['nom']] = $existingName['code'];
        }
        if ($edition) {
            $parcoursOptions[(string)$edition['departement_id']][$edition['nom']] = $edition['code'];
        }
    }
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('Impossible de charger les données de gestion.');
}

$titre = 'Gestion ' . strtolower($titreParType[$type]);
require_once '../includes/header.php';
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">ADMINISTRATION</span>
        <h1><?= e($titreParType[$type]) ?></h1>
        <p>Gérez les comptes et les données de référence de l’établissement.</p>
    </div>
</section>

<nav class="management-tabs" aria-label="Gestion administrative">
    <?php foreach ($titreParType as $key => $label): ?>
        <a class="<?= $type === $key ? 'active' : '' ?>" href="?type=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($type === 'utilisateurs'): ?>
    <p><a class="btn btn-light" href="../register.php">Créer un compte administrateur</a></p>
<?php endif; ?>

<?php if (isset($_GET['succes'])): ?>
    <?php
    $messageSucces = 'Modification enregistrée avec succès.';
    $succes = is_string($_GET['succes']) ? $_GET['succes'] : '';
    if ($type === 'departements') {
        if ($succes === 'creation') {
            $messageSucces = 'Département ajouté avec succès.';
        } elseif ($succes === 'modification') {
            $messageSucces = 'Département modifié avec succès.';
        } elseif ($succes === 'suppression') {
            $messageSucces = 'Département déplacé vers la corbeille.';
        }
    }
    ?>
    <div class="alert-success"><?= e($messageSucces) ?></div>
<?php endif; ?>
<?php if ($erreur !== ''): ?>
    <div class="alert-error"><?= e($erreur) ?></div>
<?php endif; ?>

<section class="panel form-panel">
    <div class="panel-heading">
        <h2><?= $edition ? 'Modifier' : 'Ajouter' ?> : <?= e(rtrim($titreParType[$type], 's')) ?></h2>
    </div>
    <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <input type="hidden" name="action" value="save">
        <?php if ($edition): ?>
            <input type="hidden" name="id" value="<?= (int)$edition['id'] ?>">
        <?php endif; ?>

        <?php if ($type === 'departements'): ?>
            <div class="form-group">
                <label for="nom">Nom du département</label>
                <input id="nom" name="nom" maxlength="100" required value="<?= e($edition['nom'] ?? '') ?>">
            </div>
            <?php if ($edition): ?>
                <?php $prefixeDepartement = (int)$edition['matricule_prefix']; ?>
                <div class="form-group">
                    <label for="plage_matricules">Plage de matricules (fixe)</label>
                    <input id="plage_matricules" readonly value="<?= $prefixeDepartement ?> à <?= $prefixeDepartement + 999 ?>">
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label for="plage_matricules">Plage de matricules (automatique)</label>
                    <input id="plage_matricules" readonly value="">
                    <small class="field-help">Chaque département reçoit une plage unique de 1000 matricules.</small>
                </div>
            <?php endif; ?>
        <?php elseif ($type === 'parcours'): ?>
            <div class="form-group">
                <label for="departement_id">Département</label>
                <select id="departement_id" name="departement_id" required>
                    <option value="" data-custom="1">Choisir un département</option>
                    <?php foreach ($departements as $departement): ?>
                        <option value="<?= (int)$departement['id'] ?>"
                            data-custom="<?= isset($catalogueParcours[(int)$departement['matricule_prefix']]) ? '0' : '1' ?>"
                            <?= (string)($edition['departement_id'] ?? '') === (string)$departement['id'] ? 'selected' : '' ?>>
                            <?= e($departement['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="code">Code</label>
                <input id="code" name="code" maxlength="50" required readonly value="<?= e($edition['code'] ?? '') ?>">
            </div>
            <div class="form-group full-width" id="nom-catalogue-group">
                <label for="nom">Nom du parcours</label>
                <select id="nom" name="nom" required>
                    <option value="">Choisir un parcours</option>
                    <?php foreach ($parcoursOptions[(string)($edition['departement_id'] ?? '')] ?? [] as $nomParcours => $codeParcours): ?>
                        <option value="<?= e($nomParcours) ?>"
                            data-code="<?= e($codeParcours) ?>"
                            <?= ($edition['nom'] ?? '') === $nomParcours ? 'selected' : '' ?>>
                            <?= e($nomParcours) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group full-width" id="nom-libre-group" hidden>
                <label for="nom_libre">Nom du parcours</label>
                <input id="nom_libre" name="nom_libre" maxlength="150" value="<?= e($edition['nom'] ?? '') ?>" disabled>
                <small class="field-help">Le code doit contenir des lettres, chiffres, tirets ou soulignements.</small>
            </div>
        <?php else: ?>
            <div class="form-group">
                <label for="email">Adresse email</label>
                <input id="email" name="email" type="email" maxlength="150" required value="<?= e($edition['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="role">Rôle</label>
                <select id="role" name="role" required>
                    <option value="admin" <?= ($edition['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrateur</option>
                    <option value="secretaire" <?= ($edition['role'] ?? 'secretaire') === 'secretaire' ? 'selected' : '' ?>>Secrétaire</option>
                </select>
            </div>
            <div class="form-group full-width">
                <label for="password">Mot de passe <?= $edition ? '(laisser vide pour le conserver)' : '' ?></label>
                <input id="password" name="password" type="password" minlength="8" <?= $edition ? '' : 'required' ?> autocomplete="new-password">
            </div>
        <?php endif; ?>

        <div class="form-buttons full-width">
            <button type="submit" class="btn btn-primary"><?= $edition ? 'Enregistrer' : 'Ajouter' ?></button>
            <?php if ($edition): ?><a href="?type=<?= e($type) ?>" class="btn btn-light">Annuler</a><?php endif; ?>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading"><h2>Éléments existants</h2></div>
    <div class="table-responsive">
        <table>
            <thead>
            <?php if ($type === 'departements'): ?>
                <tr><th>Département</th><th>Premier matricule</th><th>Nombre de parcours</th><th>Actions</th></tr>
            <?php elseif ($type === 'parcours'): ?>
                <tr><th>Département</th><th>Code</th><th>Parcours</th><th>Actions</th></tr>
            <?php else: ?>
                <tr><th>Email</th><th>Rôle</th><th>Actions</th></tr>
            <?php endif; ?>
            </thead>
            <tbody>
            <?php foreach ($lignes as $ligne): ?>
                <tr>
                    <?php if ($type === 'departements'): ?>
                        <td><a class="action-view" href="liste.php?departement_id=<?= (int)$ligne['id'] ?>"><?= e($ligne['nom']) ?></a></td>
                        <td><?= e($ligne['matricule_prefix']) ?></td>
                        <td><span class="parcours-count"><?= (int)$ligne['nombre_parcours'] ?></span></td>
                    <?php elseif ($type === 'parcours'): ?>
                        <td><?= e($ligne['departement']) ?></td><td><?= e($ligne['code']) ?></td><td><?= e($ligne['nom']) ?></td>
                    <?php else: ?>
                        <td><?= e($ligne['email']) ?></td><td><?= $ligne['role'] === 'admin' ? 'Administrateur' : 'Secrétaire' ?></td>
                    <?php endif; ?>
                    <td>
                        <div class="action-buttons">
                            <a class="action-edit" href="?type=<?= e($type) ?>&id=<?= (int)$ligne['id'] ?>">Modifier</a>
                            <?php if ($type !== 'utilisateurs' || (int)$ligne['id'] !== (int)$_SESSION['user_id']): ?>
                                <form method="post" class="inline-form" onsubmit="return confirm('Confirmer la suppression ?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="type" value="<?= e($type) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$ligne['id'] ?>">
                                    <button class="action-delete" type="submit">Supprimer</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$lignes): ?><tr><td class="empty-message" colspan="4">Aucun élément enregistré.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($type === 'departements' && !$edition): ?>
    <script>
        const prefixesUtilises = <?= json_encode(array_map('intval', $departementPrefixes), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const nomDepartement = document.getElementById('nom');
        const plageMatricules = document.getElementById('plage_matricules');

        function plageDisponible(prefix) {
            const fin = prefix + 999;
            return !prefixesUtilises.some((existing) => {
                const existingEnd = existing + 999;
                return prefix <= existingEnd && fin >= existing;
            });
        }

        function actualiserPlageMatricules() {
            const nom = nomDepartement.value.trim().toLocaleLowerCase('fr');
            let prefix = null;

            if (nom === 'nursing') {
                prefix = 6000;
            } else if (['langue anglaise', 'english language', 'anglais'].includes(nom)) {
                prefix = 7000;
            } else {
                for (const candidat of [8000, 9000, ...Array.from(
                    { length: 90 },
                    (_, index) => 10000 + index * 1000
                )]) {
                    if (plageDisponible(candidat)) {
                        prefix = candidat;
                        break;
                    }
                }
            }

            if (prefix === null) {
                plageMatricules.value = 'Aucune plage disponible';
            } else if (!plageDisponible(prefix)) {
                plageMatricules.value = prefix + ' à ' + (prefix + 999) + ' — déjà utilisée';
            } else {
                plageMatricules.value = prefix + ' à ' + (prefix + 999);
            }
        }

        nomDepartement.addEventListener('input', actualiserPlageMatricules);
        actualiserPlageMatricules();
    </script>
<?php endif; ?>

<?php if ($type === 'parcours'): ?>
    <script>
        const parcoursOptions = <?= json_encode($parcoursOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const departementSelect = document.getElementById('departement_id');
        const nomParcoursSelect = document.getElementById('nom');
        const nomParcoursLibre = document.getElementById('nom_libre');
        const nomCatalogueGroup = document.getElementById('nom-catalogue-group');
        const nomLibreGroup = document.getElementById('nom-libre-group');
        const codeInput = document.getElementById('code');

        function actualiserModeParcours() {
            const parcoursLibre = departementSelect.selectedOptions[0]?.dataset.custom === '1';
            nomCatalogueGroup.hidden = parcoursLibre;
            nomParcoursSelect.disabled = parcoursLibre;
            nomLibreGroup.hidden = !parcoursLibre;
            nomParcoursLibre.disabled = !parcoursLibre;
            nomParcoursLibre.required = parcoursLibre;
            codeInput.readOnly = !parcoursLibre;
        }

        function afficherCodeParcours() {
            const optionsParcours = parcoursOptions[departementSelect.value] || {};
            codeInput.value = optionsParcours[nomParcoursSelect.value] || '';
        }

        departementSelect.addEventListener('change', () => {
            actualiserModeParcours();
            nomParcoursSelect.innerHTML = '';
            codeInput.value = '';
            const optionInitiale = document.createElement('option');
            optionInitiale.value = '';
            optionInitiale.textContent = 'Choisir un parcours';
            nomParcoursSelect.appendChild(optionInitiale);

            Object.keys(parcoursOptions[departementSelect.value] || {}).forEach((nom) => {
                const option = document.createElement('option');
                option.value = nom;
                option.textContent = nom;
                nomParcoursSelect.appendChild(option);
            });
        });

        nomParcoursSelect.addEventListener('change', afficherCodeParcours);
        actualiserModeParcours();
        afficherCodeParcours();
    </script>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
