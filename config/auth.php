
<?php

require_once __DIR__ . '/session.php';

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    header('Location: ../index.html');
    exit;
}

require_once __DIR__ . '/database.php';
$currentUser = $pdo->prepare('SELECT email, role FROM users WHERE id = :id');
$currentUser->execute(['id' => (int)$_SESSION['user_id']]);
$authenticatedUser = $currentUser->fetch();
if (!$authenticatedUser) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../index.html');
    exit;
}
$_SESSION['admin'] = $authenticatedUser['email'];
$_SESSION['role'] = $authenticatedUser['role'];

function requireRole(array $roles): void
{
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token): void
{
    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        http_response_code(419);
        exit('Votre session a expiré. Rechargez la page puis réessayez.');
    }
}

