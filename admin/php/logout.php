<?php
// logout.php
session_start();
// Limpiar sesión
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();
// Redirigir a página de login (ajusta ruta si tu login está en otra ubicación)
header('Location: login.php');
exit;
