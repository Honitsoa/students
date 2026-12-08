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
$plagesMatricules = [
    10000 => 'Théologie (10000–10999)',
    20000 => 'Gestion (20000–20999)',
    30000 => 'Informatique (30000–30999)',
    40000 => 'Droit (40000–40999)',
    50000 => 'Communication (50000–50999)'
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
    ]
];
$erreur = '';
$edition = null;
$lignes = [];

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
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
                $target = $pdo->prepare('SELECT role FROM users WHERE id = :id FOR UPDATE');
                $target->execute(['id' => $id]);
                if ($target->fetchColumn() === 'admin') {
                    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' FOR UPDATE")->fetchAll();
                    if (count($admins) < 2) {
                        throw new RuntimeException('Le dernier compte administrateur ne peut pas être supprimé.');
                    }
                }
                $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $stmt->execute(['id' => $id]);
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
            } else {
                $table = $type === 'departements' ? 'departements' : 'parcours';
                $stmt = $pdo->prepare("DELETE FROM $table WHERE id = :id");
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
            $prefix = filter_var($_POST['matricule_prefix'] ?? null, FILTER_VALIDATE_INT);
            if ($nom === '' || strlen($nom) > 100 || !isset($plagesMatricules[$prefix])) {
                throw new RuntimeException('Choisissez un nom valide et une plage de matricules proposée.');
            }
            if ($id) {
                $stmt = $pdo->prepare('UPDATE departements SET nom = :nom, matricule_prefix = :prefix WHERE id = :id');
                $stmt->execute(['nom' => $nom, 'prefix' => $prefix, 'id' => $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO departements (nom, matricule_prefix) VALUES (:nom, :prefix)');
                $stmt->execute(['nom' => $nom, 'prefix' => $prefix]);
            }
        } elseif ($type === 'parcours') {
            $nom = trim(is_string($_POST['nom'] ?? null) ? $_POST['nom'] : '');
            $code = trim(is_string($_POST['code'] ?? null) ? $_POST['code'] : '');
            $departementId = filter_var($_POST['departement_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$departementId || $nom === '' || $code === '' || strlen($nom) > 150 || strlen($code) > 50) {
                throw new RuntimeException('Saisissez un département, un code et un nom valides.');
            }
            $departementStmt = $pdo->prepare('SELECT matricule_prefix FROM departements WHERE id = :id');
            $departementStmt->execute(['id' => $departementId]);
            $prefix = $departementStmt->fetchColumn();
            $codesDisponibles = $catalogueParcours[$prefix] ?? [];
            $existingNames = $pdo->prepare('SELECT code FROM parcours WHERE departement_id = :departement_id AND nom = :nom');
            $existingNames->execute(['departement_id' => $departementId, 'nom' => $nom]);
            $codesDisponibles = array_merge(
                isset($codesDisponibles[$nom]) ? [$codesDisponibles[$nom]] : [],
                $existingNames->fetchAll(PDO::FETCH_COLUMN)
            );
            if (!$codesDisponibles || !in_array($code, $codesDisponibles, true)) {
                throw new RuntimeException('Choisissez le parcours et le code proposés pour le département sélectionné.');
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
                $target = $pdo->prepare('SELECT role FROM users WHERE id = :id FOR UPDATE');
                $target->execute(['id' => $id]);
                $oldRole = $target->fetchColumn();
                if ($oldRole === false) {
                    throw new RuntimeException('Cet utilisateur est introuvable.');
                }
                if ($oldRole === 'admin' && $role !== 'admin') {
                    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' FOR UPDATE")->fetchAll();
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

        header('Location: gestion.php?type=' . urlencode($type) . '&succes=enregistrement');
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
            ? 'Une valeur unique existe déjà ou cet élément est encore utilisé.'
            : 'Impossible d’enregistrer cette modification.';
    }
}

try {
    if ($type === 'departements') {
        $lignes = $pdo->query(
            'SELECT d.*, COUNT(p.id) AS nombre_parcours
             FROM departements d LEFT JOIN parcours p ON p.departement_id = d.id
             GROUP BY d.id ORDER BY d.nom'
        )->fetchAll();
    } elseif ($type === 'parcours') {
        $lignes = $pdo->query(
            'SELECT p.*, d.nom AS departement FROM parcours p
             JOIN departements d ON d.id = p.departement_id ORDER BY d.nom, p.nom'
        )->fetchAll();
    } else {
        $lignes = $pdo->query('SELECT id, email, role FROM users ORDER BY email')->fetchAll();
    }

    if (isset($_GET['id']) && is_string($_GET['id'])) {
        $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT);
        if ($editId) {
            $table = $type === 'utilisateurs' ? 'users' : $type;
            $columns = $type === 'utilisateurs' ? 'id, email, role' : '*';
            $stmt = $pdo->prepare("SELECT $columns FROM $table WHERE id = :id");
            $stmt->execute(['id' => $editId]);
            $edition = $stmt->fetch() ?: null;
        }
    }
    $departements = $type === 'parcours'
        ? $pdo->query('SELECT id, nom, matricule_prefix FROM departements ORDER BY nom')->fetchAll()
        : [];
    $parcoursOptions = [];
    foreach ($departements as $departement) {
        $parcoursOptions[(string)$departement['id']] = $catalogueParcours[(int)$departement['matricule_prefix']] ?? [];
    }
    if ($type === 'parcours') {
        $existingNames = $pdo->query('SELECT departement_id, nom, code FROM parcours ORDER BY nom, code')->fetchAll();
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

<?php if (isset($_GET['succes'])): ?>
    <div class="alert-success">Modification enregistrée avec succès.</div>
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
            <div class="form-group">
                <label for="matricule_prefix">Plage de matricules</label>
                <select id="matricule_prefix" name="matricule_prefix" required>
                    <option value="">Choisir une plage</option>
                    <?php foreach ($plagesMatricules as $prefix => $label): ?>
                        <option value="<?= (int)$prefix ?>"
                            <?= (string)($edition['matricule_prefix'] ?? '') === (string)$prefix ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php elseif ($type === 'parcours'): ?>
            <div class="form-group">
                <label for="departement_id">Département</label>
                <select id="departement_id" name="departement_id" required>
                    <option value="">Choisir un département</option>
                    <?php foreach ($departements as $departement): ?>
                        <option value="<?= (int)$departement['id'] ?>"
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
            <div class="form-group full-width">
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
                        <td><?= e($ligne['nom']) ?></td><td><?= e($ligne['matricule_prefix']) ?></td>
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

<?php if ($type === 'parcours'): ?>
    <script>
        const parcoursOptions = <?= json_encode($parcoursOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const departementSelect = document.getElementById('departement_id');
        const nomParcoursSelect = document.getElementById('nom');
        const codeInput = document.getElementById('code');

        function afficherCodeParcours() {
            const optionsParcours = parcoursOptions[departementSelect.value] || {};
            codeInput.value = optionsParcours[nomParcoursSelect.value] || '';
        }

        departementSelect.addEventListener('change', () => {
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
    </script>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>
