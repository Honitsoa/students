
<?php

require_once 'config/session.php';
require_once 'config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.html');
    exit;
}

$emailInput = $_POST['email'] ?? $_POST['username'] ?? '';
$email = is_string($emailInput) ? trim($emailInput) : '';
$passwordInput = $_POST['password'] ?? '';
$password = is_string($passwordInput) ? $passwordInput : '';

if ($email === '' || $password === '') {
    header('Location: index.html?erreur=1');
    exit;
}

try {

    $sql = "SELECT id, email, password, role
            FROM users
            WHERE email = :email
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'email' => $email
    ]);

    $utilisateur = $stmt->fetch();

    if (
        $utilisateur &&
        password_verify($password, $utilisateur['password'])
    ) {

        session_regenerate_id(true);

        $_SESSION['admin'] = $utilisateur['email'];
        $_SESSION['admin_id'] = $utilisateur['id'];
        $_SESSION['user_id'] = (int)$utilisateur['id'];
        $_SESSION['role'] = $utilisateur['role'];

        header('Location: views/dashboard.php');
        exit;

    }

    header('Location: index.html?erreur=1');
    exit;

} catch (PDOException $e) {

    error_log($e->getMessage());

    header('Location: index.html?erreur=2');
    exit;

}
