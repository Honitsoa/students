
<?php

if (!isset($titre)) {
    $titre = 'Gestion des étudiants';
}

$pageCourante = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$typeGestion = is_string($_GET['type'] ?? null) ? (string)$_GET['type'] : '';

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?> | Student</title>
    <link rel="stylesheet" href="../assets/style.css?v=<?= filemtime(__DIR__ . '/../assets/style.css') ?>">
</head>

<body>

<a class="skip-link" href="#main-content">Aller au contenu principal</a>

<div class="app-shell">
    <aside class="sidebar">
        <a href="dashboard.php" class="brand">
            <span class="brand-logo">GE</span>
            <span>Student</span>
        </a>
        <nav class="sidebar-nav" aria-label="Navigation principale">
            <a href="dashboard.php"<?= $pageCourante === 'dashboard.php' ? ' class="active" aria-current="page"' : '' ?>>Tableau de bord</a>
            <a href="liste.php"<?= $pageCourante === 'liste.php' ? ' class="active" aria-current="page"' : '' ?>>Liste des étudiants</a>
            <a href="corbeille.php"<?= $pageCourante === 'corbeille.php' ? ' class="active" aria-current="page"' : '' ?>>Corbeille</a>
            <a href="ajouter.php"<?= $pageCourante === 'ajouter.php' ? ' class="active" aria-current="page"' : '' ?>>Ajouter un étudiant</a>
            <a href="inscriptions.php"<?= $pageCourante === 'inscriptions.php' ? ' class="active" aria-current="page"' : '' ?>>Inscriptions annuelles</a>
            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                <span class="sidebar-label">ADMINISTRATION</span>
                <a href="gestion.php?type=departements"<?= $pageCourante === 'gestion.php' && $typeGestion === 'departements' ? ' class="active" aria-current="page"' : '' ?>>Ajouter un département</a>
                <a href="gestion.php?type=parcours"<?= $pageCourante === 'gestion.php' && $typeGestion === 'parcours' ? ' class="active" aria-current="page"' : '' ?>>Parcours</a>
                <a href="gestion.php?type=utilisateurs"<?= $pageCourante === 'gestion.php' && $typeGestion === 'utilisateurs' ? ' class="active" aria-current="page"' : '' ?>>Utilisateurs</a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-user">
            <strong><?= htmlspecialchars((string)($_SESSION['admin'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
            <span><?= ($_SESSION['role'] ?? '') === 'admin' ? 'Administrateur' : 'Secrétaire' ?></span>
        </div>
    </aside>
    <div class="app-main">
        <header class="topbar">
            <span><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?></span>
            <details class="account-menu">
                <summary aria-label="Menu utilisateur" title="Menu utilisateur">
                    <svg class="account-menu-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/>
                    </svg>
                </summary>
                <div class="account-menu-content">
                    <a class="account-profile-link" href="profil.php">Mon profil</a>
                    <a class="account-logout-link" href="../logout.php">Déconnexion</a>
                </div>
            </details>
        </header>
        <main class="container" id="main-content">
