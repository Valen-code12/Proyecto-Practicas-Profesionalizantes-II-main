<?php
require_once 'includes/config.php';

// --- Eliminar token de "Recordarme" si existe ---
if (isset($_COOKIE['remember_token'])) {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("DELETE FROM remember_tokens WHERE token = :token");
        $stmt->execute([':token' => $_COOKIE['remember_token']]);
    } catch (Exception $e) {
        // Silenciar error
    }
    
    // Borrar cookie
    setcookie('remember_token', '', time() - 3600, '/', '', false, true);
}

// --- Cerrar sesión correctamente ---
$_SESSION = [];

// Borrar cookie de sesión
$params = session_get_cookie_params();
setcookie(session_name(), '', time() - 42000,
    $params['path'], $params['domain'],
    $params['secure'], $params['httponly']
);

session_destroy();

header("Location: login.php");
exit();
?>