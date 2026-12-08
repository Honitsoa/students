<?php

require_once '../config/auth.php';

$titre = 'Mon profil';
require_once '../includes/header.php';

$roleLabel = ($_SESSION['role'] ?? '') === 'admin' ? 'Administrateur' : 'Secrétaire';
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">MON ESPACE</span>
        <h1>Mon profil</h1>
        <p>Consultez les informations de votre compte utilisateur.</p>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <h2>Informations utilisateur</h2>
    </div>
    <div class="details-grid">
        <div>
            <span>Adresse email</span>
            <strong><?= htmlspecialchars((string)($_SESSION['admin'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div>
            <span>Rôle</span>
            <strong><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
    </div>
    <a class="btn btn-light" href="dashboard.php">Retour au tableau de bord</a>
</section>

<?php require_once '../includes/footer.php'; ?>
