
<?php

require_once 'config/session.php';
require_once 'config/database.php';

$erreur = '';
$success = '';

$stmt = $pdo->query("SELECT COUNT(*) FROM users");
$nombreUtilisateurs = (int)$stmt->fetchColumn();

if ($nombreUtilisateurs > 0) {
    header('Location: index.html?inscription=fermee');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $postedToken = $_POST['csrf_token'] ?? null;
    if (!is_string($postedToken) || !is_string($sessionToken) || !hash_equals($sessionToken, $postedToken)) {
        http_response_code(419);
        exit('Votre session a expiré. Rechargez la page puis réessayez.');
    }

    $emailInput = $_POST['email'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $confirmationInput = $_POST['confirmation'] ?? '';
    $email = is_string($emailInput) ? trim($emailInput) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $confirmation = is_string($confirmationInput) ? $confirmationInput : '';

    if ($email === '' || $password === '' || $confirmation === '') {

        $erreur = "Veuillez remplir tous les champs.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erreur = "Adresse email invalide.";

    } elseif (strlen($password) < 8) {

        $erreur = "Le mot de passe doit contenir au moins 8 caractères.";

    } elseif ($password !== $confirmation) {

        $erreur = "Les mots de passe ne correspondent pas.";

    } else {

        try {

            $stmt = $pdo->query("SELECT COUNT(*) FROM users");

            if ((int)$stmt->fetchColumn() > 0) {

                header('Location: index.html?inscription=fermee');
                exit;

            }

            $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
            );

            $sql = "INSERT INTO users (email, password, role)
                    VALUES (:email, :password, 'admin')";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                    'email' => $email,
                    'password' => $passwordHash
            ]);

            $success = "Compte créé avec succès. Vous pouvez vous connecter.";

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $erreur = "Une erreur est survenue lors de la création du compte.";

        }

    }

}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription | Student</title>
    <link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
</head>

<body class="login-page">

<div class="login-container">

    <div class="login-header">
        <div class="logo">GE</div>
        <h1>Student</h1>
        <p>Création du compte administrateur</p>
    </div>

    <div class="login-content">

        <h2>Inscription</h2>
        <p>Créez votre premier compte administrateur.</p>

        <?php if ($erreur !== ''): ?>
            <div class="error">
                <?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="success">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($success === ''): ?>

            <form method="POST">
                <?php
                if (!isset($_SESSION['csrf_token'])) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }
                ?>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-group">
                    <label for="email">Adresse email</label>
                    <input
                            type="email"
                            id="email"
                            name="email"
                            autocomplete="email"
                            required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Mot de passe</label>
                    <input
                            type="password"
                            id="password"
                            name="password"
                            minlength="8"
                            required
                    >
                </div>

                <div class="form-group">
                    <label for="confirmation">Confirmer le mot de passe</label>
                    <input
                            type="password"
                            id="confirmation"
                            name="confirmation"
                            minlength="8"
                            required
                    >
                </div>

                <button type="submit" class="btn btn-primary login-button">
                    Créer mon compte
                </button>

            </form>

        <?php endif; ?>

        <p style="margin-top:20px;text-align:center;">
            <a href="index.html">Retour à la connexion</a>
        </p>

    </div>

    <div class="login-footer">
        © 2026 Student - Gestion des étudiants
    </div>

</div>

</body>
</html>
